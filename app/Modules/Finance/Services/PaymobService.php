<?php

namespace App\Modules\Finance\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** التعامل مع Paymob فقط: إنشاء الـ intention والتحقق من التوقيع. */
class PaymobService
{
    private const HMAC_FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction',
        'id', 'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded',
        'is_standalone_payment', 'is_voided', 'order.id', 'owner', 'pending',
        'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    /** الطرق المفعلة (اللي ليها Integration ID). */
    public function methods(): array
    {
        return array_values(array_filter(config('paymob.methods'), fn ($m) => $m['id'] > 0));
    }

    /** @return array{order_id: string, payment_url: string} */
    public function createIntention(User $user, int $amountCents, ?int $methodId = null): array
    {
        $name = preg_split('/\s+/', trim((string) $user->name), 2);

        $response = Http::withToken(config('paymob.secret_key'), 'Token')
            ->acceptJson()
            ->timeout(20)
            ->post(config('paymob.api_url'), [
                'amount' => $amountCents,
                'currency' => config('paymob.currency'),
                'payment_methods' => $methodId ? [$methodId] : array_column($this->methods(), 'id'),
                'billing_data' => [
                    'first_name' => $name[0] ?: 'Customer',
                    'last_name' => $name[1] ?? ($name[0] ?: 'Customer'),
                    'email' => $user->email ?: 'no-email@example.com',
                    'phone_number' => '+966'.preg_replace('/^(\+?966|0)/', '', (string) $user->phone),
                ],
                'special_reference' => (string) Str::uuid(),
                'notification_url' => route('paymob.webhook'),
                'redirection_url' => route('paymob.return'),
            ]);

        $orderId = $response->json('intention_order_id');
        $secret = $response->json('client_secret');

        if ($response->failed() || ! $orderId || ! $secret) {
            report(new RuntimeException('Paymob intention failed: '.$response->status().' '.$response->body()));
            abort(502, 'تعذر الاتصال ببوابة الدفع، حاول مرة أخرى.');
        }

        $base = parse_url(config('paymob.api_url'));

        return [
            'order_id' => (string) $orderId,
            'payment_url' => "{$base['scheme']}://{$base['host']}/unifiedcheckout/?".http_build_query([
                'publicKey' => config('paymob.public_key'),
                'clientSecret' => $secret,
            ]),
        ];
    }

    /** $obj هو مفتاح obj القادم في الـ webhook. */
    public function hasValidSignature(array $obj, string $hmac): bool
    {
        $secret = (string) config('paymob.hmac');

        if ($secret === '' || $hmac === '') {
            return false;
        }

        $data = '';
        foreach (self::HMAC_FIELDS as $field) {
            $value = data_get($obj, $field);
            $data .= is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
        }

        return hash_equals(hash_hmac('sha512', $data, $secret), $hmac);
    }
}
