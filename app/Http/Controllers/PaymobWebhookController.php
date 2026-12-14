<?php

namespace App\Http\Controllers;

use App\Helpers\Constants;
use App\Helpers\DriverAssignmentHelper;
use App\Models\CleaningContract;
use App\Models\Ordering\Order;
use App\Models\Project\Project;
use App\Models\Product\Tax;
use App\Models\Wallet\WalletTransaction;
use App\Notifications\OrderCreated;
use App\Services\ERPIntegrationService;
use App\Services\SMS;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymobWebhookController extends Controller
{
    public function handle(Request $request, ERPIntegrationService $erpService)
    {
        Log::info('Paymob Webhook Received: All Params', $request->all());
        $payload = $request->getContent();
        Log::info('Paymob Webhook RAW Payload', ['body' => $payload]);

        // 1. Resolve transaction identifier
        $transactionId = $request->input('special_reference')
            ?? data_get($request->all(), 'data.special_reference')
            ?? data_get($request->all(), 'obj.special_reference')
            ?? data_get($request->all(), 'obj.order.special_reference');

        $merchantOrderId = $request->input('merchant_order_id')
            ?? data_get($request->all(), 'obj.order.merchant_order_id')
            ?? data_get($request->all(), 'data.merchant_order_id');

        $orderId = $request->input('order_id') ?? $merchantOrderId;

        $walletTransaction = null;

        if ($transactionId && is_numeric($transactionId)) {
            $walletTransaction = WalletTransaction::find($transactionId);
        }

        if (!$walletTransaction && $merchantOrderId) {
            $walletTransaction = WalletTransaction::where('order_id', $merchantOrderId)
                ->orWhere('project_id', $merchantOrderId)
                ->orWhere('cleaning_contract_id', $merchantOrderId)
                ->orWhere('id', $merchantOrderId)
                ->latest()
                ->first();
        }

        if (!$walletTransaction && $orderId) {
            $walletTransaction = WalletTransaction::where('order_id', $orderId)
                ->orWhere('project_id', $orderId)
                ->orWhere('cleaning_contract_id', $orderId)
                ->orWhere('id', $orderId)
                ->latest()
                ->first();
        }

        if (!$walletTransaction) {
            Log::error('WalletTransaction not found in Paymob webhook', [
                'transactionId'   => $transactionId,
                'merchantOrderId' => $merchantOrderId,
                'orderId'         => $orderId,
            ]);

            if ($request->isMethod('post') && !session()->has('last_page')) {
                return response()->json(['error' => 'WalletTransaction not found'], 404);
            }

            $lastPage = session('last_page', '/');
            session()->forget('last_page');
            return redirect($lastPage)->with('error', 'لم يتم العثور على المعاملة المالية.');
        }

        // 2. Check if payment succeeded
        $successVal = $request->input('success');
        $isSuccess = ($successVal === 'true' || $successVal === true || $successVal === '1' || $successVal === 1)
            || data_get($request->all(), 'obj.success') === true
            || data_get($request->all(), 'data.success') === true
            || data_get($request->all(), 'obj.order.success') === true;

        if ($isSuccess) {
            $alreadyProcessed = DB::transaction(function () use ($walletTransaction) {
                $lockedTx = WalletTransaction::where('id', $walletTransaction->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedTx || (int) $lockedTx->status === Constants::PAID_STATUS) {
                    return true;
                }

                $lockedTx->status = Constants::PAID_STATUS; // 2
                $lockedTx->save();

                return false;
            });

            if ($alreadyProcessed) {
                Log::info('Paymob Webhook duplicate ignored: transaction already paid', [
                    'wallet_transaction_id' => $walletTransaction->id,
                    'method'                => $request->method(),
                ]);

                if ($walletTransaction->cleaning_contract_id) {
                    session()->flash('success', 'تم سداد عقد النظافة بنجاح عبر Paymob وإصدار فاتورة ERP.');
                } elseif ($walletTransaction->project_id) {
                    session()->flash('success', 'تم سداد فاتورة المشروع بنجاح عبر Paymob وإصدار فاتورة ERP.');
                } elseif ($walletTransaction->order_id) {
                    session()->flash('success', __('messages.order paid sucess'));
                }

                if ($request->isMethod('post') && !session()->has('last_page')) {
                    return response()->json(['status' => 'success', 'message' => 'Webhook already processed']);
                }

                $lastPage = session('last_page', '/');
                session()->forget('last_page');

                return redirect($lastPage);
            }

            // Case A: Cleaning Contract
            if ($walletTransaction->cleaning_contract_id) {
                $contract = CleaningContract::find($walletTransaction->cleaning_contract_id);
                if ($contract) {
                    $contractUpdates = [
                        'paid_status'    => 1,
                        'payment_method' => 'online',
                    ];
                    if ($contract->status === 'pending_client_approval') {
                        $contractUpdates['status']             = 'approved';
                        $contractUpdates['client_approved_at'] = now();
                    }
                    $contract->update($contractUpdates);

                    if (!empty($contract->erp_invoice_no)) {
                        try {
                            $erpResponse = $erpService->markInvoiceAsPaid($contract, 'online', now());
                            Log::info('Cleaning contract deferred ERP invoice marked as paid via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to mark ERP invoice as paid for cleaning contract: ' . $e->getMessage());
                        }
                    } elseif (empty($contract->erp_invoice)) {
                        try {
                            $erpResponse = $erpService->createCleaningContractInvoice($contract, 'paid');
                            Log::info('Cleaning contract ERP invoice generated via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to create ERP invoice for cleaning contract: ' . $e->getMessage());
                        }
                    }

                    session()->flash('success', 'تم سداد عقد النظافة بنجاح عبر Paymob وإصدار فاتورة ERP.');
                }
            }
            // Case B: Project
            elseif ($walletTransaction->project_id) {
                $project = Project::find($walletTransaction->project_id);
                if ($project) {
                    $project->update([
                        'payment_status' => Project::PAYMENT_PAID,
                        'payment_method' => 'paymob',
                        'paid_at'        => now(),
                    ]);

                    if (!empty($project->erp_invoice_no)) {
                        try {
                            $erpResponse = $erpService->markInvoiceAsPaid($project, 'online', $project->paid_at ?? now());
                            Log::info('Project deferred ERP invoice marked as paid via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to mark ERP invoice as paid for project: ' . $e->getMessage());
                        }
                    } elseif (empty($project->erp_invoice)) {
                        try {
                            $erpResponse = $erpService->createProjectInvoice($project, 'paid');
                            Log::info('Project ERP invoice generated via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to create ERP invoice for project: ' . $e->getMessage());
                        }
                    }

                    session()->flash('success', 'تم سداد فاتورة المشروع بنجاح عبر Paymob وإصدار فاتورة ERP.');
                }
            }
            // Case C: Regular Order
            elseif ($walletTransaction->order_id) {
                $order = Order::find($walletTransaction->order_id);
                if ($order) {
                    $order->paid_status = 1;
                    $order->save();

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
                    }

                    $address      = $order->address;
                    $neighborhood = optional($address)->neighborhoodRelation;
                    $city         = optional($neighborhood)->city;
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
                            $erpResponse = $erpService->markInvoiceAsPaid($order, 'online', $order->paid_at ?? now());
                            Log::info('Order deferred ERP invoice marked as paid via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to mark ERP invoice as paid for order: ' . $e->getMessage());
                        }
                    } elseif (empty($order->erp_invoice)) {
                        try {
                            $erpResponse = $erpService->createOrderInvoice($order, 'paid');
                            Log::info('Order ERP invoice generated via webhook', ['response' => $erpResponse]);
                        } catch (\Exception $e) {
                            Log::error('Failed to create ERP invoice for order: ' . $e->getMessage());
                        }
                    }

                    session()->flash('success', __('messages.order paid sucess'));
                }
            }
        } else {
            if ((int) $walletTransaction->status !== Constants::PAID_STATUS) {
                $walletTransaction->status = Constants::FAIL_STATUS; // 3
                $walletTransaction->save();
            }

            session()->flash('error', 'فشلت عملية الدفع عبر Paymob أو تم إلغاؤها.');
        }

        if ($request->isMethod('post') && !session()->has('last_page')) {
            return response()->json(['status' => 'success', 'message' => 'Webhook handled']);
        }

        $lastPage = session('last_page', '/');
        session()->forget('last_page');

        return redirect($lastPage);
    }
}
