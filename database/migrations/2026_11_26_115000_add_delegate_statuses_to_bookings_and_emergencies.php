<?php

use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Models\BookingStatusTranslation;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyRequestStatusTranslation;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * تشغيل الهجرة لإضافة حالتي قبول ورفض المندوب.
     */
    public function up(): void
    {
        // 1. حالات الحجوزات والطلبات
        $bookingStatuses = [
            'delegate_accepted' => [
                'ar' => 'تم القبول من قبل المندوب',
                'en' => 'Accepted by delegate',
                'ur' => 'نمائندے کی طرف سے قبول',
            ],
            'delegate_rejected' => [
                'ar' => 'تم الرفض من قبل المندوب',
                'en' => 'Rejected by delegate',
                'ur' => 'نمائندے کی طرف سے مسترد',
            ],
        ];

        foreach ($bookingStatuses as $code => $names) {
            $status = BookingStatus::query()->firstOrCreate(['code' => $code]);
            foreach ($names as $locale => $name) {
                BookingStatusTranslation::query()->updateOrCreate(
                    ['booking_status_id' => $status->id, 'locale' => $locale],
                    ['name' => $name]
                );
            }
        }

        // 2. حالات بلاغات الطوارئ
        $emergencyStatuses = [
            'delegate_accepted' => [
                'ar' => 'تم القبول من قبل المندوب',
                'en' => 'Accepted by delegate',
                'ur' => 'نمائندے کی طرف سے قبول',
            ],
            'delegate_rejected' => [
                'ar' => 'تم الرفض من قبل المندوب',
                'en' => 'Rejected by delegate',
                'ur' => 'نمائندے کی طرف سے مسترد',
            ],
        ];

        foreach ($emergencyStatuses as $code => $names) {
            $status = EmergencyRequestStatus::query()->where('code', $code)->first();
            $statusId = $status?->id ?? EmergencyRequestStatus::query()->create([
                'code' => $code,
                'created_at' => now(),
                'updated_at' => now(),
            ])->getKey();

            foreach ($names as $locale => $name) {
                EmergencyRequestStatusTranslation::query()->updateOrCreate(
                    ['emergency_request_status_id' => $statusId, 'locale' => $locale],
                    ['name' => $name, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }

    /**
     * التراجع عن الهجرة.
     */
    public function down(): void
    {
        $codes = ['delegate_accepted', 'delegate_rejected'];

        $bookingStatusIds = BookingStatus::query()->whereIn('code', $codes)->pluck('id');
        BookingStatusTranslation::query()->whereIn('booking_status_id', $bookingStatusIds)->delete();
        BookingStatus::query()->whereIn('code', $codes)->delete();

        $emergencyStatusIds = EmergencyRequestStatus::query()->whereIn('code', $codes)->pluck('id');
        EmergencyRequestStatusTranslation::query()->whereIn('emergency_request_status_id', $emergencyStatusIds)->delete();
        EmergencyRequestStatus::query()->whereIn('code', $codes)->delete();
    }
};
