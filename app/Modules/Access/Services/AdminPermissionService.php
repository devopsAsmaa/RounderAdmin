<?php
namespace App\Modules\Access\Services;
use App\Modules\Identity\Models\Admin;
use App\Modules\Access\Enums\{DashboardSection, PermissionAction};

/** المصدر الوحيد لربط المسارات بمصفوفة صلاحيات الإدارة. */
final class AdminPermissionService
{
    /** @return array<string> */
    public function keys(): array
    {
        $keys = [];
        foreach (DashboardSection::cases() as $section) {
            foreach (PermissionAction::cases() as $action) $keys[] = $section->value.'.'.$action->value;
        }
        return $keys;
    }

    /** @param mixed $actor @param string $key @return bool */
    public function allows(mixed $actor, string $key): bool
    {
        if (!$actor instanceof Admin || !$actor->is_active) return false;
        return $actor->is_super_admin || in_array($key, $actor->permissionSet?->permissions ?? [], true);
    }

    /**
     * المسارات غير المسجلة مرفوضة افتراضياً؛ تسجيل الخروج متاح لكل مدير نشط.
     * @param mixed $actor @param string $route @param string $method @return bool
     */
    public function allowsRoute(mixed $actor, string $route, string $method): bool
    {
        if (!$actor instanceof Admin || !$actor->is_active) return false;
        if (in_array($route, ['admin.logout','admin.notifications.index','admin.notifications.read','admin.notifications.read-all'], true)) return true;
        if ($route === 'admin.technicians.overstays.resolve') {
            return $this->allows($actor, DashboardSection::TechniciansMap->value.'.'.PermissionAction::Update->value)
                || $this->allows($actor, DashboardSection::Technicians->value.'.'.PermissionAction::Update->value)
                || $this->allows($actor, DashboardSection::Orders->value.'.'.PermissionAction::Update->value)
                || $this->allows($actor, DashboardSection::Emergencies->value.'.'.PermissionAction::Update->value);
        }
        if (str_starts_with($route, 'admin.technicians.ajax.')) {
            return $this->allows($actor, DashboardSection::Technicians->value.'.'.PermissionAction::View->value)
                || $this->allows($actor, DashboardSection::Technicians->value.'.'.PermissionAction::Create->value)
                || $this->allows($actor, DashboardSection::Technicians->value.'.'.PermissionAction::Update->value);
        }
        $section = match (true) {
            $route === 'admin.dashboard' => DashboardSection::Dashboard,
            $route === 'admin.about' => DashboardSection::About,
            str_starts_with($route, 'admin.users.') => DashboardSection::Users,
            str_starts_with($route, 'admin.residents.'), str_starts_with($route, 'admin.support-tickets.') => DashboardSection::Residents,
            str_starts_with($route, 'admin.providers.finance.') => DashboardSection::ProviderWallets,
            str_starts_with($route, 'admin.providers.transfers.') => DashboardSection::ProviderTransfers,
            str_starts_with($route, 'admin.providers.commissions.'), str_starts_with($route, 'admin.finance.') => DashboardSection::PlatformCommissions,
            str_starts_with($route, 'admin.providers.') => DashboardSection::Providers,
            $route === 'admin.technicians.map', str_starts_with($route, 'admin.technicians.map.') => DashboardSection::TechniciansMap,
            str_starts_with($route, 'admin.technicians.') => DashboardSection::Technicians,
            str_starts_with($route, 'admin.realestate.') => DashboardSection::Realestate,
            str_starts_with($route, 'admin.regions.') => DashboardSection::Regions,
            str_starts_with($route, 'admin.cities.') => DashboardSection::Cities,
            str_starts_with($route, 'admin.packages.services.'), str_starts_with($route, 'admin.services.') => DashboardSection::Services,
            str_starts_with($route, 'admin.packages.') => DashboardSection::Packages,
            str_starts_with($route, 'admin.sub-services.'), str_starts_with($route, 'admin.sub_services.') => DashboardSection::SubServices,
            str_starts_with($route, 'admin.service-categories.') => DashboardSection::ServiceCategories, // جديد
            str_starts_with($route, 'admin.prices.') => DashboardSection::Prices,

            str_starts_with($route, 'admin.package-features.') => DashboardSection::Features,
            str_starts_with($route, 'admin.subscriptions.') => DashboardSection::Subscriptions,
            str_starts_with($route, 'admin.content.') => DashboardSection::Content,
            str_starts_with($route, 'admin.service-orders.'), str_starts_with($route, 'admin.bookings.'), str_starts_with($route, 'admin.order-statuses.') => DashboardSection::Orders,
            str_starts_with($route, 'admin.emergencies.'), str_starts_with($route, 'admin.emergency-types.'), str_starts_with($route, 'admin.emergency-assignment-rules.') => DashboardSection::Emergencies,
            str_starts_with($route, 'admin.permissions.') => DashboardSection::Permissions,
            str_starts_with($route, 'admin.company-settings.') => DashboardSection::CompanySettings,
            str_starts_with($route, 'admin.faqs.') => DashboardSection::Faqs,
            str_starts_with($route, 'admin.sliders.') => DashboardSection::Sliders,
            str_starts_with($route, 'admin.pages.'), str_starts_with($route, 'admin.emergency-settings.') => DashboardSection::Pages,
            default => null,
        };
        if (!$section) return false;
        $action = match (true) {
            $method === 'DELETE' => PermissionAction::Delete,
            in_array($method, ['PUT','PATCH'], true), str_ends_with($route, '.edit') => PermissionAction::Update,
            $method === 'POST', str_ends_with($route, '.create') => PermissionAction::Create,
            default => PermissionAction::View,
        };
        return $this->allows($actor, $section->value.'.'.$action->value);
    }
}
