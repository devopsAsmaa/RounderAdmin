<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymobService;
use Illuminate\Http\Request;
use App\Models\Ordering\Order;
use App\Models\Project\Project;
use App\Models\CleaningContract;
use App\Models\Wallet\Wallet;
use App\Models\Wallet\WalletTransaction;
use App\Notifications\OrderCreated;
use App\Notifications\EmptyOrderServiceProvider;
use App\Services\ERPIntegrationService;
use App\Models\User;
use App\Helpers\CompanyAccounting;
use App\Helpers\Constants;
use App\Helpers\DriverAssignmentHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Product\Tax;
use App\Models\Setting\Setting;
use Illuminate\Validation\Rule;
use App\Services\SMS;

class PaymobController extends Controller
{
    protected $paymobService;

    public function __construct(PaymobService $paymobService)
    {
        $this->paymobService = $paymobService;
    }

    public function createPaymentIntent(Request $request)
    {
        // Allowed payment method IDs for Paymob
        $payment_methods = [18774, 18773, 18760, 18761, 21961, 22022];

        $rules = [
            'order_id'             => 'nullable|numeric|min:1|exists:orders,id',
            'project_id'           => 'nullable|numeric|min:1|exists:projects,id',
            'cleaning_contract_id' => 'nullable|numeric|min:1|exists:cleaning_contracts,id',
            'payment_method_id'    => [
                'nullable',
                'integer',
                Rule::in($payment_methods),
            ],
        ];
        $request->validate($rules);

        if (!$request->order_id && !$request->project_id && !$request->cleaning_contract_id) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Please provide order_id, project_id, or cleaning_contract_id',
            ], 422);
        }

        $user = auth()->user();
        $setting = Setting::find(1);
        $payment_method_id = $request->input('payment_method_id') ? (int) $request->payment_method_id : null;

        // ===================== 1. PROJECTS =====================
        if ($request->project_id) {
            $project = Project::find($request->project_id);
            if (!$project) {
                return response()->json(['status' => 'error', 'message' => 'Project not found'], 404);
            }
            if ($project->payment_status === Project::PAYMENT_PAID) {
                return response()->json(['status' => 'error', 'message' => 'Project is already paid'], 400);
            }

            $finalAmount = (int) round($project->total_price);
            if ($payment_method_id == 22022) {
                $finalAmount += ($setting->tabby_fee ?? 0);
            }
            if ($payment_method_id == 21961) {
                $finalAmount += ($setting->tamara_fee ?? 0);
            }

            $walletTransaction = WalletTransaction::where('project_id', $project->id)
                ->where('user_id', $user->id)
                ->where('status', 1)
                ->first();

            if ($walletTransaction) {
                $walletTransaction->update([
                    'amount'               => $finalAmount,
                    'status'               => 1,
                    'payment_method'       => 0,
                    'transaction_number'   => time(),
                    'type'                 => 'deposit',
                    'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_PROJECT,
                ]);
            } else {
                $walletTransaction = WalletTransaction::create([
                    'amount'               => $finalAmount,
                    'status'               => 1,
                    'payment_method'       => 0,
                    'transaction_number'   => time(),
                    'project_id'           => $project->id,
                    'type'                 => 'deposit',
                    'user_id'              => $user->id,
                    'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_PROJECT,
                ]);
            }

            $response = $this->paymobService->createIntention($user, $finalAmount, $walletTransaction->id, $payment_method_id);
            if (isset($response['error']) || !is_string($response) || !str_starts_with($response, 'http')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => is_array($response) && isset($response['error']) ? $response['error'] : 'Failed to connect to Paymob',
                ], 400);
            }

            return response()->json([
                'status'      => 'success',
                'payment_url' => $response,
            ], 200);
        }

        // ===================== 2. CLEANING CONTRACTS =====================
        if ($request->cleaning_contract_id) {
            $contract = CleaningContract::find($request->cleaning_contract_id);
            if (!$contract) {
                return response()->json(['status' => 'error', 'message' => 'Cleaning contract not found'], 404);
            }
            if ((int)$contract->paid_status === 1) {
                return response()->json(['status' => 'error', 'message' => 'Cleaning contract is already paid'], 400);
            }

            $finalAmount = (int) round($contract->total_amount);
            if ($payment_method_id == 22022) {
                $finalAmount += ($setting->tabby_fee ?? 0);
            }
            if ($payment_method_id == 21961) {
                $finalAmount += ($setting->tamara_fee ?? 0);
            }

            $walletTransaction = WalletTransaction::where('cleaning_contract_id', $contract->id)
                ->where('user_id', $user->id)
                ->where('status', 1)
                ->first();

            if ($walletTransaction) {
                $walletTransaction->update([
                    'amount'               => $finalAmount,
                    'status'               => 1,
                    'payment_method'       => 0,
                    'transaction_number'   => time(),
                    'type'                 => 'deposit',
                    'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_CLEANING_CONTRACT,
                ]);
            } else {
                $walletTransaction = WalletTransaction::create([
                    'amount'               => $finalAmount,
                    'status'               => 1,
                    'payment_method'       => 0,
                    'transaction_number'   => time(),
                    'cleaning_contract_id' => $contract->id,
                    'type'                 => 'deposit',
                    'user_id'              => $user->id,
                    'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_CLEANING_CONTRACT,
                ]);
            }

            $response = $this->paymobService->createIntention($user, $finalAmount, $walletTransaction->id, $payment_method_id);
            if (isset($response['error']) || !is_string($response) || !str_starts_with($response, 'http')) {
                return response()->json([
                    'status'  => 'error',
                    'message' => is_array($response) && isset($response['error']) ? $response['error'] : 'Failed to connect to Paymob',
                ], 400);
            }

            return response()->json([
                'status'      => 'success',
                'payment_url' => $response,
            ], 200);
        }

        // ===================== 3. ORDERS =====================
        $order_id = $request->order_id;
        $order = Order::find($order_id);

        if (!$order) {
            return response()->json([
                'status'  => 'error',
                'message' => __('messages.OrderNotFound'),
            ], 400);
        }

        if ($order->paid_status == 1) {
            return response()->json([
                'status'  => 'error',
                'message' => __('messages.OrderIsAlreadyPaid'),
            ], 400);
        }

        $discount_value = $order->discount_value ?? 0;
        $amount = (int) round($order->total_price - $discount_value);
        $finalAmount = $amount;

        if ($payment_method_id == 22022) {
            $finalAmount += $setting->tabby_fee;
        }

        if ($payment_method_id == 21961) {
            $finalAmount += $setting->tamara_fee;
        }

        if (in_array($payment_method_id, [22022, 21961])) {
            $order->update([
                'is_installment'       => true,
                'installments_count'   => 4,
                'installment_fee'      => $payment_method_id == 22022 ? $setting->tabby_fee : $setting->tamara_fee,
                'installment_provider' => $payment_method_id == 22022 ? 'tabby' : 'tamara',
            ]);
        }

        $walletTransaction = WalletTransaction::where('order_id', $order->id)
            ->where('user_id', $user->id)->where('status', 2)
            ->first();

        if ($walletTransaction) {
            $walletTransaction->update([
                'amount'               => $finalAmount,
                'status'               => 1, // Pending
                'payment_method'       => 0,
                'transaction_number'   => time(),
                'type'                 => 'deposit',
                'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_ORDER,
            ]);
        } else {
            $walletTransaction = WalletTransaction::create([
                'amount'               => $finalAmount,
                'status'               => 1, // Pending
                'payment_method'       => 0,
                'transaction_number'   => time(),
                'order_id'             => $order->id,
                'type'                 => 'deposit',
                'user_id'              => $user->id,
                'transaction_title_id' => Constants::TRANSACTION_TYPE_ONLINE_ORDER,
            ]);
        }

        $transactionID = $walletTransaction->id;
        $response = $this->paymobService->createIntention($user, $finalAmount, $transactionID, $payment_method_id);

        if (isset($response['error'])) {
            return response()->json([
                'status'  => 'error',
                'message' => $response['error'],
            ], 400);
        }

        return response()->json([
            'status'      => 'success',
            'payment_url' => $response,
        ], 200);
    }

    public function confirmedPaymentIntent(Request $request, ERPIntegrationService $erpService)
    {
        Log::info('CONFIRM PAYMENT FUNCTION', $request->all());

        $rules = [
            'order_id'             => 'nullable|numeric|min:1|exists:orders,id',
            'project_id'           => 'nullable|numeric|min:1|exists:projects,id',
            'cleaning_contract_id' => 'nullable|numeric|min:1|exists:cleaning_contracts,id',
            'success'              => 'required',
        ];
        $request->validate($rules);

        $isSuccess = in_array(strtolower((string)$request->success), ['true', '1']) || $request->success === true || $request->success === 1;

        // ===================== 1. CONFIRM PROJECT =====================
        if ($request->project_id) {
            $project = Project::find($request->project_id);
            if (!$project) {
                return response()->json(['status' => 'error', 'message' => 'Project not found'], 404);
            }

            if ($isSuccess) {
                $alreadyPaid = DB::transaction(function () use ($project) {
                    $lockedProject = Project::where('id', $project->id)->lockForUpdate()->first();
                    if (!$lockedProject || $lockedProject->payment_status === Project::PAYMENT_PAID) {
                        return true;
                    }

                    $walletTransaction = WalletTransaction::where('project_id', $lockedProject->id)
                        ->latest()
                        ->lockForUpdate()
                        ->first();

                    if ($walletTransaction && (int) $walletTransaction->status === 1) {
                        $walletTransaction->status = 2;
                        $walletTransaction->save();
                    }

                    $lockedProject->update([
                        'payment_status' => Project::PAYMENT_PAID,
                        'payment_method' => 'paymob',
                        'paid_at'        => now(),
                    ]);

                    return false;
                });

                if ($alreadyPaid) {
                    return response()->json(['status' => 'error', 'message' => 'Project is already paid'], 400);
                }

                $project->refresh();
                if (!empty($project->erp_invoice_no)) {
                    try {
                        $erpService->markInvoiceAsPaid($project, 'online', $project->paid_at ?? now());
                        $project->refresh();
                    } catch (\Exception $e) {
                        Log::error('ERP project invoice pay failed: ' . $e->getMessage());
                    }
                } elseif (empty($project->erp_invoice)) {
                    try {
                        $erpService->createProjectInvoice($project, 'paid');
                        $project->refresh();
                    } catch (\Exception $e) {
                        Log::error('ERP project invoice creation failed: ' . $e->getMessage());
                    }
                }

                return response()->json([
                    'status'  => 'success',
                    'message' => 'تم سداد المشروع وإصدار فاتورة ERP بنجاح',
                    'data'    => [
                        'erp_invoice'    => $project->erp_invoice,
                        'erp_invoice_no' => $project->erp_invoice_no,
                    ],
                ], 200);
            } else {
                if ($project->payment_status === Project::PAYMENT_PAID) {
                    return response()->json(['status' => 'error', 'message' => 'Project is already paid'], 400);
                }
                $walletTransaction = WalletTransaction::where('project_id', $project->id)->latest()->first();
                if ($walletTransaction && (int) $walletTransaction->status !== 2) {
                    $walletTransaction->status = 3;
                    $walletTransaction->save();
                }
                return response()->json(['status' => 'error', 'message' => 'Payment failed or cancelled'], 400);
            }
        }

        // ===================== 2. CONFIRM CLEANING CONTRACT =====================
        if ($request->cleaning_contract_id) {
            $contract = CleaningContract::find($request->cleaning_contract_id);
            if (!$contract) {
                return response()->json(['status' => 'error', 'message' => 'Cleaning contract not found'], 404);
            }

            if ($isSuccess) {
                $alreadyPaid = DB::transaction(function () use ($contract) {
                    $lockedContract = CleaningContract::where('id', $contract->id)->lockForUpdate()->first();
                    if (!$lockedContract || (int) $lockedContract->paid_status === 1) {
                        return true;
                    }

                    $walletTransaction = WalletTransaction::where('cleaning_contract_id', $lockedContract->id)
                        ->latest()
                        ->lockForUpdate()
                        ->first();

                    if ($walletTransaction && (int) $walletTransaction->status === 1) {
                        $walletTransaction->status = 2;
                        $walletTransaction->save();
                    }

                    $contractUpdates = [
                        'paid_status'    => 1,
                        'payment_method' => 'online',
                    ];
                    if ($lockedContract->status === 'pending_client_approval') {
                        $contractUpdates['status']             = 'approved';
                        $contractUpdates['client_approved_at'] = now();
                    }
                    $lockedContract->update($contractUpdates);

                    return false;
                });

                if ($alreadyPaid) {
                    return response()->json(['status' => 'error', 'message' => 'Cleaning contract is already paid'], 400);
                }

                $contract->refresh();
                if (!empty($contract->erp_invoice_no)) {
                    try {
                        $erpService->markInvoiceAsPaid($contract, 'online', now());
                        $contract->refresh();
                    } catch (\Exception $e) {
                        Log::error('ERP cleaning contract invoice pay failed: ' . $e->getMessage());
                    }
                } elseif (empty($contract->erp_invoice)) {
                    try {
                        $erpService->createCleaningContractInvoice($contract, 'paid');
                        $contract->refresh();
                    } catch (\Exception $e) {
                        Log::error('ERP cleaning contract invoice creation failed: ' . $e->getMessage());
                    }
                }

                return response()->json([
                    'status'  => 'success',
                    'message' => 'تم سداد عقد النظافة وإصدار فاتورة ERP بنجاح',
                    'data'    => [
                        'erp_invoice'    => $contract->erp_invoice,
                        'erp_invoice_no' => $contract->erp_invoice_no,
                    ],
                ], 200);
            } else {
                if ((int) $contract->paid_status === 1) {
                    return response()->json(['status' => 'error', 'message' => 'Cleaning contract is already paid'], 400);
                }
                $walletTransaction = WalletTransaction::where('cleaning_contract_id', $contract->id)->latest()->first();
                if ($walletTransaction && (int) $walletTransaction->status !== 2) {
                    $walletTransaction->status = 3;
                    $walletTransaction->save();
                }
                return response()->json(['status' => 'error', 'message' => 'Payment failed or cancelled'], 400);
            }
        }

        // ===================== 3. CONFIRM ORDER =====================
        $order_id = $request->order_id;
        $order = Order::find($order_id);

        if (!$order) {
            return response()->json([
                'status'  => 'error',
                'message' => __('messages.OrderNotFound'),
            ], 400);
        }

        if ($order->paid_status == 1) {
            return response()->json([
                'status'  => 'error',
                'message' => __('messages.OrderIsAlreadyPaid'),
            ], 400);
        }

        Log::info('Paymob Webhook :now', $request->all());

        if ($isSuccess) {
            $processedOrder = DB::transaction(function () use ($order_id) {
                $lockedOrder = Order::where('id', $order_id)->lockForUpdate()->first();
                if (!$lockedOrder || (int) $lockedOrder->paid_status === 1) {
                    return null;
                }

                $walletTx = WalletTransaction::where('order_id', $order_id)
                    ->latest()
                    ->lockForUpdate()
                    ->first();

                if (!$walletTx || (int) $walletTx->status !== 1) {
                    return null;
                }

                $walletTx->status = 2;
                $walletTx->save();

                $lockedOrder->paid_status = 1;
                $lockedOrder->save();

                return $lockedOrder;
            });

            if ($processedOrder) {
                $order = $processedOrder;

                try {
                    $smsResponse1 = SMS::send("0560498238", 'new order is paid  ' . $order->id);
                    $smsResponse2 = SMS::send("0560797648", 'new order is paid  ' . $order->id);

                    Log::info("SMS sent", [
                        'number'   => "0560498238",
                        'response' => $smsResponse1,
                    ]);
                    Log::info("SMS sent", [
                        'number'   => "0560797648",
                        'response' => $smsResponse2,
                    ]);
                } catch (\Exception $e) {
                    Log::error("SMS sending failed: " . $e->getMessage());
                    return ApiController::respondWithError(trans('messages.Failed to send paid order.'), null, 500);
                }

                $address = $order->address;
                $neighborhood = optional($address)->neighborhoodRelation;
                $city = optional($neighborhood)->city;
                $service_provider = $order->service_provider;
                if (!$order->driver_id && $service_provider && $service_provider->auto_assign_driver) {
                    DriverAssignmentHelper::autoAssignDriver($order, $service_provider, $neighborhood, $city);
                }
                if ($order->service_provider && $order->service_provider->user) {
                    OrderCreated::addNotification($order, $order->service_provider->user->id);
                }

                createContract($order);

                if (!empty($order->erp_invoice_no)) {
                    try {
                        $erpService->markInvoiceAsPaid($order, 'online', $order->paid_at ?? now());
                        Log::info('Order deferred ERP invoice marked as paid: ' . ($order->fresh()->erp_invoice ?? ''));
                    } catch (\Exception $e) {
                        Log::error('Order ERP invoice pay failed: ' . $e->getMessage());
                    }
                } elseif (empty($order->erp_invoice)) {
                    try {
                        $erpResponse = $erpService->createOrderInvoice($order, 'paid');
                        Log::info('ERP Link saved: ' . ($order->fresh()->erp_invoice ?? ''));
                    } catch (\Exception $e) {
                        Log::error('Order ERP invoice creation failed: ' . $e->getMessage());
                    }
                }
            }
        } else {
            $WalletTransaction = WalletTransaction::where('order_id', $request['order_id'])->latest()->first();
            if ($WalletTransaction && (int) $WalletTransaction->status !== 2) {
                $WalletTransaction->active = 3;
                $WalletTransaction->save();
            }
        }

        return response()->json([
            'status'  => 'success',
            'message' => __('messages.order paid sucess'),
        ], 200);
    }
    public function createERPinvoice(ERPIntegrationService $erpService, $item, $final_total, $total_before_tax)
    {
        $item_tax = floatval($final_total) - floatval($total_before_tax);
        $user = $item->user ?? null;

        if (!$user) {
            throw new \Exception('User not found for ERP invoice');
        }

        if (empty($user->contact_id)) {

            $erpResponse = $this->createClientInErp($erpService, $user)->getData(true);
        }
        $data = [
            'contact_id' => $item->user->contact_id,
            'status' => 'final',
            'payment_status' => 'paid',
            'paid_on' => \Carbon\Carbon::parse($item->paid_at ?? now())->format('Y-m-d H:i:s'),
            'paid_amount' => (float) ($item->paid_amount ?? $final_total),
            'product_id' => 20,
            'final_total' => $final_total,
            'unit_price' => $total_before_tax,
            'item_tax' => $item_tax,
            'total_before_tax' => $total_before_tax,
            'address' => $erpService->formatOrderAddress($item),
            'source_type' => 'order',
        ];

        $response = $erpService->sendInvoiceData($data);

        return $response;
    }

    // public function createERPinvoice(
    //     ERPIntegrationService $erpService,
    //     $item,
    //     $final_total,
    //     $total_before_tax
    // ) {
    //     $item_tax = floatval($final_total) - floatval($total_before_tax);

    //     $user = $item->user ?? null;

    //     if (!$user) {
    //         throw new \Exception('User not found for ERP invoice');
    //     }

    //     // 🟥 CHECK contact_id
    //     if (empty($user->contact_id)) {

    //         $erpResponse = $this->createClientInErp($erpService, $user)->getData(true);

    //         if (!empty($erpResponse['contact_id'])) {
    //             $user->contact_id = $erpResponse['contact_id'];
    //             $user->save();
    //         } else {
    //             throw new \Exception('Failed to create ERP contact for user');
    //         }
    //     }

    //     // 🟢 NOW SAFE TO USE
    //     $data = [
    //         'contact_id' => $user->contact_id,
    //         'status' => 'final',
    //         'payment_status' => 'paid',
    //         'product_id' => 20,
    //         'final_total' => $final_total,
    //         'unit_price' => $total_before_tax,
    //         'item_tax' => $item_tax,
    //         'total_before_tax' => $total_before_tax,
    //     ];

    //     return $erpService->sendInvoiceData($data);
    // }


    public function createClientInErp(ERPIntegrationService $erpService, $user)
    {
        Log::info('🟢 Starting createClientInErp', ['user_id' => $user->id]);

        try {
            $data = [
                'first_name' => $user->name,
                'supplier_business_name' => $user->name,
                'name' => $user->name,
                'mobile' => $user->mobile,
                'tax_number' => $user->user_company->tax_record ?? null,
                'email' => $user->email ?? null,
                'city' => $user->city->title ?? null,
                'address_line_1' => $user->user_company->address ?? null,
            ];

            Log::info('📦 ERP Payload Prepared', $data);

            $response = $erpService->createClient($data);
            Log::info('📩 ERP Response Received', ['response' => $response]);

            if (isset($response['data']['contact_id'])) {
                Log::info('✅ ERP contact_id found', ['contact_id' => $response['data']['contact_id']]);

                $user->update(['contact_id' => $response['data']['contact_id']]);
                Log::info('💾 contact_id saved to user record', ['user_id' => $user->id]);
            } else {
                Log::warning('⚠️ ERP response did not contain contact_id', ['response' => $response]);
            }

            return response()->json([
                'success' => true,
                'message' => 'ERP client created successfully',
                'response' => $response,
            ]);
        } catch (\Exception $e) {
            Log::error('❌ Error in createClientInErp', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error creating client in ERP',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    public function paymobMethods()
    {
        $setting = Setting::find(1);
        $paymentMethods = [
            [
                'id' => 22022,
                'name' => 'Tabby',

                'fees' => $setting->tabby_fee,
            ],
            [
                'id' => 21961,
                'name' => 'Tamara',

                'fees' => $setting->tamara_fee,

            ],
            [
                'id' => 18774,
                'name' => 'MIGS-online',
                'fees' => 0,

            ],
            [
                'id' => 18773,
                'name' => 'MIGS-online (Apple Pay)',
                'fees' => 0,


            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $paymentMethods
        ]);
    }
}
