<?php

namespace App\Modules\Emergencies\Services;

use App\Core\Enums\SupportedLocale;
use App\Modules\Emergencies\Enums\Operation;
use App\Modules\Emergencies\Events\EmergenciesChanged;
use App\Modules\Emergencies\Events\RecordDeleted;
use App\Modules\Emergencies\Models\EmergencyType;
use App\Modules\Emergencies\Models\EmergencyTypeTranslation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** قواعد عمل إدارة أنواع الطوارئ في لوحة الإدارة. */
class AdminEmergencyTypeService
{
    /**
     * عرض قائمة أنواع الطوارئ مع عدد البلاغات المرتبطة وفلاتر البحث والحالة.
     *
     * @param array<string, mixed> $input
     * @param mixed $actor
     * @return array<string, mixed>
     */
    public function index(array $input, mixed $actor = null): array
    {
        $locale = app()->getLocale();

        $emergencyTypes = EmergencyType::query()
            ->with(['translations'])
            ->withCount('emergencyRequests')
            ->when($input['search'] ?? null, function ($query, string $search) {
                $term = trim($search);
                $query->where(function ($w) use ($term) {
                    $w->where('code', 'like', "%{$term}%")
                        ->orWhereHas('translations', fn ($t) => $t->where('name', 'like', "%{$term}%"));
                });
            })
            ->when(($input['status'] ?? null) === 'active', fn ($query) => $query->where('is_active', true))
            ->when(($input['status'] ?? null) === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return [
            'emergencyTypes' => $emergencyTypes,
            'locale' => $locale,
            'filters' => $input,
        ];
    }

    /**
     * بيانات نموذج إضافة نوع طوارئ جديد.
     *
     * @return array<string, mixed>
     */
    public function form(): array
    {
        return ['emergencyType' => null];
    }

    /**
     * بيانات نموذج تعديل نوع طوارئ محدد.
     *
     * @param int $typeId
     * @return array<string, mixed>
     */
    public function edit(int $typeId): array
    {
        $emergencyType = EmergencyType::query()
            ->with('translations')
            ->withCount('emergencyRequests')
            ->findOrFail($typeId);

        return [
            'emergencyType' => $emergencyType,
            'names' => $emergencyType->translations->pluck('name', 'locale'),
        ];
    }

    /**
     * إنشاء نوع طوارئ جديد مع ترجماته.
     *
     * @param array<string, mixed> $data
     * @param mixed $actor
     * @return string
     * @throws \Throwable
     */
    public function store(array $data, mixed $actor = null): string
    {
        DB::transaction(function () use ($data, $actor) {
            $code = $this->resolveUniqueCode($data['code'] ?? null, $data['name_en'] ?? null);

            $emergencyType = EmergencyType::query()->create([
                'code' => $code,
                'estimated_time_minutes' => (int) ($data['estimated_time_minutes'] ?? 30),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $this->syncTranslations($emergencyType, $data);

            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyTypeStore, $actor?->id)));
        });

        return __('Emergency type created successfully.');
    }

    /**
     * تحديث بيانات نوع الطوارئ وترجماته.
     *
     * @param array<string, mixed> $data
     * @param mixed $actor
     * @param int $typeId
     * @return string
     * @throws \Throwable
     */
    public function update(array $data, mixed $actor, int $typeId): string
    {
        DB::transaction(function () use ($data, $actor, $typeId) {
            $emergencyType = EmergencyType::query()->lockForUpdate()->findOrFail($typeId);

            $updateData = [
                'estimated_time_minutes' => (int) ($data['estimated_time_minutes'] ?? $emergencyType->estimated_time_minutes ?? 30),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $emergencyType->is_active,
            ];

            if (!empty($data['code'])) {
                $updateData['code'] = Str::lower(trim((string) $data['code']));
            }

            $emergencyType->update($updateData);
            $this->syncTranslations($emergencyType, $data);

            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyTypeUpdate, $actor?->id)));
        });

        return __('Emergency type updated successfully.');
    }

    /**
     * حذف نوع الطوارئ بعد التحقق من عدم ارتباطه بأي طلبات طوارئ.
     *
     * @param int $typeId
     * @param mixed $actor
     * @return string
     * @throws \Throwable
     */
    public function destroy(int $typeId, mixed $actor = null): string
    {
        DB::transaction(function () use ($typeId, $actor) {
            $emergencyType = EmergencyType::query()->lockForUpdate()->findOrFail($typeId);

            if ($emergencyType->emergencyRequests()->exists()) {
                throw ValidationException::withMessages([
                    'delete' => __('Cannot delete emergency type because it is linked to emergency requests.'),
                ]);
            }

            $emergencyType->translations()->delete();

            try {
                $emergencyType->delete();
            } catch (QueryException $error) {
                if (($error->errorInfo[1] ?? null) !== 1451) {
                    throw $error;
                }

                throw ValidationException::withMessages([
                    'delete' => __('Cannot delete emergency type because it is linked to emergency requests.'),
                ]);
            }

            DB::afterCommit(fn () => event(new RecordDeleted($emergencyType::class, $typeId, (int) ($actor?->id ?? 0))));
        });

        return __('Emergency type deleted successfully.');
    }

    /**
     * توليد كود فريد أو تنسيق الكود المدخل.
     */
    private function resolveUniqueCode(?string $rawCode, ?string $englishName): string
    {
        if ($rawCode !== null && trim($rawCode) !== '') {
            return Str::lower(trim($rawCode));
        }

        $base = $englishName !== null && trim($englishName) !== ''
            ? Str::slug($englishName, '_')
            : '';

        if ($base === '') {
            $base = 'emergency_' . Str::lower(Str::random(6));
        }

        $base = Str::limit($base, 50, '');
        $code = $base;
        $counter = 1;

        while (EmergencyType::query()->where('code', $code)->exists()) {
            $code = $base . '_' . $counter;
            $counter++;
        }

        return $code;
    }

    /**
     * مزامنة ترجمات نوع الطوارئ للغات المدعومة.
     *
     * @param EmergencyType $emergencyType
     * @param array<string, mixed> $data
     */
    private function syncTranslations(EmergencyType $emergencyType, array $data): void
    {
        foreach (array_column(SupportedLocale::cases(), 'value') as $locale) {
            $rawName = $data["name_{$locale}"] ?? null;
            $name = is_string($rawName) ? trim($rawName) : '';

            if ($name === '') {
                EmergencyTypeTranslation::query()
                    ->where('emergency_type_id', $emergencyType->id)
                    ->where('locale', $locale)
                    ->delete();
                continue;
            }

            EmergencyTypeTranslation::query()->updateOrCreate(
                [
                    'emergency_type_id' => $emergencyType->id,
                    'locale' => $locale,
                ],
                ['name' => $name]
            );
        }
    }
}
