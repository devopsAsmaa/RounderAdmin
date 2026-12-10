<?php

namespace App\Modules\Identity\Services;

use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyRequest;
use Illuminate\Support\Facades\Cache;

/**
 * حساب حالة توفر المندوبين بشكل مجمّع technicianAvailability():
 */
class TechnicianAvailabilityResolver
{
    /**
     * @param array<int, int> $technicianIds
     * @return array<int, array{is_available: bool, availability_status: string}>
     */
    public function resolveMany(array $technicianIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $technicianIds)));
        if ($ids === []) {
            return [];
        }

        $busy = array_flip($this->busyTechnicianIds($ids));

        $manualKeys = array_map(static fn (int $id): string => "technician_manual_availability_{$id}", $ids);
        $manual = Cache::many($manualKeys);

        $result = [];
        foreach ($ids as $id) {
            $isBusy = isset($busy[$id]);
            $manualValue = $manual["technician_manual_availability_{$id}"] ?? null;

            if ($manualValue !== null) {
                $available = (bool) $manualValue;
                $status = $available ? 'online' : ($isBusy ? 'busy' : 'offline');
            } else {
                $available = !$isBusy;
                $status = $isBusy ? 'busy' : 'online';
            }

            $result[$id] = [
                'is_available' => $available,
                'availability_status' => $status,
            ];
        }

        return $result;
    }

    /**
     * @return array{is_available: bool, availability_status: string}
     */
    public function resolve(int $technicianId): array
    {
        return $this->resolveMany([$technicianId])[$technicianId];
    }

    /**
     * استعلامان فقط لكل الدفعة بدلاً من استعلامين لكل مندوب.
     *
     * @param array<int, int> $ids
     * @return array<int, int>
     */
    private function busyTechnicianIds(array $ids): array
    {
        $bookingBusy = Booking::query()
            ->whereIn('technician_id', $ids)
            ->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::InProgress->value))
            ->distinct()
            ->pluck('technician_id')
            ->all();

        $emergencyBusy = EmergencyRequest::query()
            ->whereIn('handled_by', $ids)
            ->whereHas('status', fn ($q) => $q->where('code', EmergencyStatusCode::OnTheWay->value))
            ->distinct()
            ->pluck('handled_by')
            ->all();

        return array_map('intval', array_unique(array_merge($bookingBusy, $emergencyBusy)));
    }
}
