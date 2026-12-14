<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PaymobService
{
    private $apiUrl;

    private $apiToken;

    private $publicKey;

    public function __construct()
    {
        $this->apiUrl = config('paymob.api_url');
        $this->apiToken = config('paymob.api_token');
        $this->publicKey = config('paymob.public_key');

        // 'payment_methods' => [18774,18761,18773,18760],

    }

    public function createIntention($user, $amount, $transactionID,$payment_method_id=null)
    {
        $amountCent = $amount * 100;
        $firstName = trim($user->name ?? '');
        $lastName  = trim($user->name ?? '');

        if ($firstName === '') {
            $firstName = 'Customer';
        }

        if ($lastName === '') {
            $lastName = 'Paymob';
        }
     $payment_methods = $payment_method_id
    ? [$payment_method_id]
    : [18774,18773,18760,18761,21961,22022];

        $phone = $this->formatSaudiNumber($user->phone);
        
        $response = Http::withHeaders([
            'Authorization' => 'Token ' . $this->apiToken,
            'Content-Type' => 'application/json',
        ])->post($this->apiUrl, [
            'amount' => $amountCent, // يمكنك تمرير القيمة كوسيط
            'currency' => config(key: 'paymob.currency'),
            'payment_methods' => $payment_methods, // [18774,18773,18760,18761] for live



            'items' => [
                [
                    'name' => 'Wallet charging',
                    'amount' => $amountCent,
                    'description' => 'Wallet charging',
                    'quantity' => 1,
                ],
            ],
            'billing_data' => [
                'apartment' => $user->id,
                'first_name' => $firstName,
                'last_name'  => $lastName,
                // 'street' => '938, Al-Jadeed Bldg',
                // 'building' => '939',
                'phone_number' => $phone,
                'country' => 'KSA',
                'email' => "hawia_Plus@gmail.com",
                // 'floor' => '1',
                // 'state' => 'Alkhuwair',
            ],
            'customer' => [
                'first_name' => $firstName,
                'last_name'  => $lastName,
                // 'last_name' => 'Sadek',
                'email' => "hawia_Plus@gmail.com",
                'extras' => [
                    're' => '22',
                ],
            ],
            'extras' => [
                'ee' => 22,
            ],
            'special_reference' => $transactionID,
        ]);

        if ($response->successful()) {
            $responseArray = $response->json();

            $clientSecret = $responseArray['client_secret'] ?? null;

            // بناء الرابط باستخدام clientSecret
            $paymentUrl = "https://ksa.paymob.com/unifiedcheckout/?publicKey={$this->publicKey}&clientSecret={$clientSecret}";

            // إعادة التوجيه إلى رابط Paymob Unified Checkout
            return $paymentUrl;
        } else {
            \Log::error('Paymob API Error Response: ' . $response->body());
            return $response->body(); // أو التعامل مع الأخطاء
        }
    }

    public function formatSaudiNumber($phoneNumber)
    {
        // إزالة أي مسافات بيضاء من الرقم
        $phoneNumber = trim($phoneNumber);

        // التحقق إذا كان الرقم يحتوي على كود السعودية مسبقًا
        if (strpos($phoneNumber, '+966') === 0) {
            return $phoneNumber; // الرقم يحتوي على الكود بالفعل
        }

        // إذا كان الرقم يبدأ بـ "0"، قم بإزالته وأضف "+966"
        if (strpos($phoneNumber, '0') === 0) {
            $phoneNumber = substr($phoneNumber, 1);
        }

        // إضافة كود السعودية
        return '+966' . $phoneNumber;
    }
}
