<?php
namespace App\Modules\Properties\Services;
use App\Modules\Properties\Models\{City, Home};
use App\Modules\Identity\Models\{Admin, User};
use App\Modules\Properties\Events\PropertiesChanged;
use App\Modules\Properties\Enums\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
/** حفظ المبنى والشقق في معاملة واحدة مع حماية الشقق المرتبطة بالسكان. */
class AdminHomeService
{
    /** @param array<string,mixed> $input @param Admin|null $actor @return array<string,mixed> */
    public function index(array $input, ?Admin $actor): array
    {
        $query = Home::with('city.translations')->withCount(['residents', 'units']);

        if (!empty($input['q'])) {
            $term = trim((string) $input['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('homes.name', 'like', "%{$term}%")
                    ->orWhere('homes.property_code', 'like', "%{$term}%")
                    ->orWhere('homes.district', 'like', "%{$term}%")
                    ->orWhere('homes.address', 'like', "%{$term}%")
                    ->orWhereHas('residents', function (Builder $rq) use ($term) {
                        $rq->where('users.name', 'like', "%{$term}%")
                            ->orWhere('users.phone', 'like', "%{$term}%");
                    });
            });
        }

        if (!empty($input['city_id'])) {
            $query->where('homes.city_id', (int) $input['city_id']);
        }

        if (!empty($input['resident_id'])) {
            $residentId = (int) $input['resident_id'];
            $query->whereHas('residents', fn (Builder $rq) => $rq->where('users.id', $residentId));
        }

        if (($input['residents_filter'] ?? '') === 'with') {
            $query->whereHas('residents');
        } elseif (($input['residents_filter'] ?? '') === 'without') {
            $query->whereDoesntHave('residents');
        }

        $perPage = (int) ($input['per_page'] ?? 15);
        $homes = $query->latest()->paginate($perPage)->withQueryString();

        $locale = app()->getLocale();
        $cities = City::available()
            ->leftJoin('city_translations', function ($join) use ($locale) {
                $join->on('cities.id', '=', 'city_translations.city_id')
                    ->where('city_translations.locale', '=', $locale);
            })
            ->select([
                'cities.id',
                DB::raw('COALESCE(city_translations.name, cities.code) as name'),
            ])
            ->orderBy('name')
            ->toBase()
            ->get();

        $residents = User::query()
            ->whereIn('users.id', DB::table('resident_homes')->select('user_id')->distinct())
            ->orderBy('users.name')
            ->get(['users.id', 'users.name', 'users.phone']);

        return compact('homes', 'cities', 'residents', 'input');
    }

    /**
     * جلب قائمة السكان المرتبطين بمبنى معين 
     * @param int $homeId
     * @return array<string, mixed>
     */
    public function residents(int $homeId): array
    {
        $home = Home::query()->findOrFail($homeId);

        $residents = $home->residents()
            ->select(['users.id', 'users.name', 'users.phone', 'users.email'])
            ->orderByDesc('resident_homes.is_primary')
            ->orderBy('users.name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name ?: '—',
                'phone' => $u->phone ?: '—',
                'email' => $u->email ?: '—',
                'unit_label' => $u->pivot?->unit_label ?: '—',
                'is_primary' => (bool) ($u->pivot?->is_primary ?? false),
            ])
            ->values()
            ->all();

        return [
            'home' => [
                'id' => $home->id,
                'name' => $home->name,
                'property_code' => $home->property_code,
            ],
            'residents' => $residents,
        ];
    }
    /** @param int|null $id @return array<string,mixed> @throws \Throwable */
    public function form(?int $id = null): array
    {
        return ['home'=>$id ? Home::with('units')->findOrFail($id) : new Home,
            'cities'=>City::available()->with('translations')->get()->sortBy(fn ($c) =>
                $c->translations->firstWhere('locale',app()->getLocale())?->name ?? $c->code)];
    }
    /** @param array<string,mixed> $input @param Admin $actor @return string @throws \Throwable */
    public function store(array $input, Admin $actor): string
    {
        $this->save($input,$actor);
        return __('Home created successfully.');
    }
    /** @param int $id @param array<string,mixed> $input @param Admin $actor @return void @throws \Throwable */
    public function update(int $id, array $input, Admin $actor): void { $this->save($input,$actor,$id); }
    /** @param array<string,mixed> $input @param Admin $actor @param int|null $id @return void @throws \Throwable */
    private function save(array $input, Admin $actor, ?int $id = null): void
    {
        DB::transaction(function () use ($input,$actor,$id) {
            $home = $id ? Home::lockForUpdate()->findOrFail($id) : new Home;
            $units = $input['units']; unset($input['units']);
            $home->fill($input)->save();
            $kept = [];
            foreach ($units as $row) {
                $unit = !empty($row['id']) ? $home->units()->lockForUpdate()->findOrFail($row['id']) : $home->units()->make();
                unset($row['id']);
                if ($unit->exists && $unit->unit_number !== $row['unit_number'] &&
                    $home->residentHomes()->where('unit_label',$unit->unit_number)->exists()) {
                    throw ValidationException::withMessages(['units'=>__('An occupied unit number cannot be changed.')]);
                }
                $unit->fill($row)->save(); $kept[] = $unit->id;
                // ربط العضويات القديمة المطابقة يحول التعريف النصي إلى مفتاح فعلي دون تخمين.
                $home->residentHomes()->whereNull('home_unit_id')->where('unit_label',$unit->unit_number)->update(['home_unit_id'=>$unit->id]);
            }
            foreach ($home->units()->whereNotIn('id',$kept)->lockForUpdate()->get() as $removed) {
                if ($removed->memberships()->exists() || $home->residentHomes()->where('unit_label',$removed->unit_number)->exists()) {
                    throw ValidationException::withMessages(['units'=>__('This record is in use and cannot be deleted.')]);
                }
                $removed->delete();
            }
            DB::afterCommit(fn () => event(new PropertiesChanged($id ? Operation::AdminHomeUpdate : Operation::AdminHomeStore,$actor->id)));
        });
    }
    /** @param int $id @return void @throws \Throwable */
    public function delete(int $id, int $adminId): void
    {
        DB::transaction(function () use ($id,$adminId) {
            $home = Home::lockForUpdate()->findOrFail($id);
            foreach (['residentHomes','bookings','associationAccounts','facilityReports','announcements','communityPosts','initiatives','emergencyRequests'] as $relation) {
                if ($home->$relation()->exists()) throw ValidationException::withMessages(['delete'=>__('This record is in use and cannot be deleted.')]);
            }
            $home->delete();
            DB::afterCommit(fn () => event(new PropertiesChanged(Operation::AdminHomeDelete,$adminId)));
        });
    }
}
