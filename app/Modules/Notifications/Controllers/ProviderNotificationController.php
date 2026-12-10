<?php

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\ProviderNotification;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** جرس إشعارات بوابة مزود الخدمة — مخصص للمستخدم الرئيسي للشركة فقط. */
class ProviderNotificationController extends Controller
{
    private function mainProviderProfile(Request $request): ?ProviderProfile
    {
        $user = $request->user('provider');
        if (!$user) {
            return null;
        }

        return ProviderProfile::query()->where('user_id', $user->id)->first();
    }

    public function index(Request $request): JsonResponse
    {
        $profile = $this->mainProviderProfile($request);
        if (!$profile) {
            return response()->json(['unread' => 0, 'items' => []]);
        }

        $userId = (int) $profile->user_id;
        $unread = ProviderNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();

        $items = ProviderNotification::query()
            ->where('user_id', $userId)
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(static fn (ProviderNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'read' => $n->read_at !== null,
                'time' => $n->created_at?->toIso8601String(),
                'data' => $n->data,
            ])
            ->values();

        return response()->json(['unread' => $unread, 'items' => $items]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $profile = $this->mainProviderProfile($request);
        abort_unless($profile !== null, 403);

        ProviderNotification::query()
            ->where('user_id', $profile->user_id)
            ->whereKey($id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $profile = $this->mainProviderProfile($request);
        abort_unless($profile !== null, 403);

        ProviderNotification::query()
            ->where('user_id', $profile->user_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
