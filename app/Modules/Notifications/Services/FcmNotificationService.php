<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\UserDeviceToken;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** خدمة إرسال إشعارات الدفع الفورية عبر Firebase Cloud Messaging (HTTP v1 API). */
class FcmNotificationService
{
    private const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    /**
     * إرسال إشعار Firebase إلى جميع أجهزة مستخدم/فني محدد.
     *
     * @param int $userId
     * @param string $title
     * @param string $body
     * @param array<string, scalar|null> $data
     * @return int عدد الأجهزة التي استلمت الإشعار بنجاح.
     */
    public function sendToUser(int $userId, string $title, string $body, array $data = []): int
    {
        $cachedFcmEnabled = Cache::get("user_fcm_enabled_{$userId}");
        if ($cachedFcmEnabled === false) {
            return 0;
        }
        if ($cachedFcmEnabled === null && Schema::hasColumn('users', 'fcm_enabled')) {
            $dbFcmEnabled = User::query()->whereKey($userId)->value('fcm_enabled');
            if ($dbFcmEnabled !== null && !(bool) $dbFcmEnabled) {
                return 0;
            }
        }

        if (!Schema::hasTable('user_device_tokens')) {
            return 0;
        }

        $tokens = UserDeviceToken::query()
            ->where('user_id', $userId)
            ->get();

        if ($tokens->isEmpty()) {
            return 0;
        }

        $credentials = $this->loadCredentials();
        if ($credentials === null) {
            return 0;
        }

        $projectId = (string) (config('services.firebase.project_id') ?: ($credentials['project_id'] ?? ''));
        if ($projectId === '') {
            Log::warning('FCM notification skipped: FIREBASE_PROJECT_ID is not configured.');
            return 0;
        }

        $accessToken = $this->resolveAccessToken($credentials, $projectId);
        if ($accessToken === null) {
            return 0;
        }

        $stringData = [];
        foreach ($data as $key => $value) {
            if ($value !== null) {
                $stringData[(string) $key] = (string) $value;
            }
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send";
        $sentCount = 0;

        foreach ($tokens as $tokenRecord) {
            try {
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->timeout(10)
                    ->post($endpoint, [
                        'message' => [
                            'token' => $tokenRecord->fcm_token,
                            'notification' => [
                                'title' => $title,
                                'body' => $body,
                            ],
                            'data' => $stringData,
                            'android' => [
                                'priority' => 'high',
                                'notification' => [
                                    'sound' => 'default',
                                    'channel_id' => 'emergency_alerts',
                                ],
                            ],
                            'apns' => [
                                'headers' => [
                                    'apns-priority' => '10',
                                ],
                                'payload' => [
                                    'aps' => [
                                        'sound' => 'default',
                                        'content-available' => 1,
                                    ],
                                ],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $sentCount++;
                    $tokenRecord->update(['last_used_at' => now()]);
                    continue;
                }

                $errorBody = $response->json();
                $errorMessage = (string) ($errorBody['error']['message'] ?? $response->body());
                $details = json_encode($errorBody['error']['details'] ?? []);

                if (str_contains($details, 'UNREGISTERED') || str_contains($errorMessage, 'Requested entity was not found')) {
                    $tokenRecord->delete();
                    Log::info('Removed unregistered FCM device token.', [
                        'user_id' => $userId,
                        'token_id' => $tokenRecord->id,
                    ]);
                } else {
                    Log::warning('FCM send failed.', [
                        'user_id' => $userId,
                        'status' => $response->status(),
                        'error' => $errorMessage,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('FCM send exception.', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sentCount;
    }

    /**
     * قراءة ملف اعتماد Firebase Service Account JSON.
     *
     * @return array<string, mixed>|null
     */
    private function loadCredentials(): ?array
    {
        $configuredPath = (string) config('services.firebase.credentials_path', '');
        if ($configuredPath === '') {
            Log::warning('FCM notification skipped: FIREBASE_CREDENTIALS_PATH is not configured.');
            return null;
        }

        $resolvedPath = str_starts_with($configuredPath, DIRECTORY_SEPARATOR)
            ? $configuredPath
            : base_path($configuredPath);

        if (!is_file($resolvedPath) || !is_readable($resolvedPath)) {
            Log::warning('FCM notification skipped: Firebase credentials file not found or unreadable.', [
                'path' => $resolvedPath,
            ]);
            return null;
        }

        $decoded = json_decode((string) file_get_contents($resolvedPath), true);
        if (!is_array($decoded) || empty($decoded['client_email']) || empty($decoded['private_key'])) {
            Log::warning('FCM notification skipped: invalid Firebase credentials JSON.');
            return null;
        }

        return $decoded;
    }

    /**
     * توليد وتخزين رمز وصول OAuth2 لـ Google FCM HTTP v1 API.
     *
     * @param array<string, mixed> $credentials
     */
    private function resolveAccessToken(array $credentials, string $projectId): ?string
    {
        $cacheKey = 'fcm_oauth_access_token_' . md5($projectId . '|' . $credentials['client_email']);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $now = time();
        $tokenUri = (string) ($credentials['token_uri'] ?? self::DEFAULT_TOKEN_URI);

        try {
            $assertion = JWT::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::FCM_SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ], (string) $credentials['private_key'], 'RS256');

            $response = Http::asForm()
                ->timeout(10)
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $assertion,
                ]);

            if (!$response->successful()) {
                Log::warning('Failed to obtain FCM OAuth2 access token.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);
                return null;
            }

            $payload = $response->json();
            $token = $payload['access_token'] ?? null;
            $expiresIn = (int) ($payload['expires_in'] ?? 3600);

            if (is_string($token) && $token !== '') {
                Cache::put($cacheKey, $token, now()->addSeconds(max(60, $expiresIn - 300)));
                return $token;
            }
        } catch (\Throwable $e) {
            Log::warning('Exception while obtaining FCM OAuth2 access token.', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
