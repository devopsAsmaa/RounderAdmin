<?php

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TechnicianAvailabilityResolver;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** بث التحديث اللحظي لموقع الفني إلى لوحة الإدارة عبر Pusher. */
class TechnicianLocationUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public readonly User $technician)
    {
    }

    /** @return array<int, PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.technicians-tracking'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'technician.location.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        $availability = app(TechnicianAvailabilityResolver::class)->resolve((int) $this->technician->id);
        $overstay = app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
            ->activeOverstayForTechnician((int) $this->technician->id);

        return [
            'id' => $this->technician->id,
            'name' => $this->technician->name,
            'phone' => $this->technician->phone,
            'latitude' => $this->technician->latitude !== null ? (float) $this->technician->latitude : null,
            'longitude' => $this->technician->longitude !== null ? (float) $this->technician->longitude : null,
            'is_available' => $availability['is_available'],
            'availability_status' => $availability['availability_status'],
            'provider_name' => $this->technician->providerProfile?->company_name,
            'location_updated_at' => $this->technician->location_updated_at?->toIso8601String(),
            'overstay' => $overstay,
        ];
    }
}
