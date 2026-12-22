<?php

namespace App\Modules\Access\Enums;

/** أقسام الداشبورد؛ لا تُقبل مسارات أو أكواد صلاحية عشوائية من العميل. */
enum DashboardSection: string
{
    case Dashboard = 'dashboard';
    case About = 'about';
    case Users = 'users';
    case Residents = 'residents';
    case Providers = 'providers';
    case Technicians = 'technicians';
    case TechniciansMap = 'technicians_map';
    case Realestate = 'realestate';
    case Regions = 'regions';
    case Cities = 'cities';
    case Services = 'services';
    case SubServices = 'sub_services';
    case ServiceCategories = 'service_categories';
    case Prices = 'prices';
    case Packages = 'packages';
    case Features = 'features';
    case Subscriptions = 'subscriptions';
    case Content = 'content';
    case Orders = 'orders';
    case Emergencies = 'emergencies';
    case Permissions = 'permissions';
    case Pages = 'pages';
    case CompanySettings = 'company_settings';
    case Faqs = 'faqs';
    case Sliders = 'sliders';
    case ProviderWallets = 'provider_wallets';
    case ProviderTransfers = 'provider_transfers';
    case PlatformCommissions = 'platform_commissions';

    public function label(): string
    {
        return match ($this) {
            self::Dashboard => __('Dashboard'),
            self::About => __('About Rounder'),
            self::Users => __('Administrators'),
            self::Residents => __('Residents and support tickets'),
            self::Providers => __('Providers and contracts'),
            self::Technicians => __('Technicians'),
            self::TechniciansMap => __('Technicians live map'),
            self::Realestate => __('Homes'),
            self::Regions => __('Regions'),
            self::Cities => __('Cities'),
            self::Services => __('Available services'),
            self::SubServices => __('Sub services'),
            self::ServiceCategories => __('Service categories'),
            self::Prices => __('Prices'),
            self::Packages => __('Customer packages'),
            self::Features => __('Package comparison features'),
            self::Subscriptions => __('Customer subscriptions'),
            self::Content => __('Resident operations'),
            self::Orders => __('Service orders'),
            self::Emergencies => __('Emergency requests'),
            self::Permissions => __('Permissions'),
            self::Pages => __('Pages and policies'),
            self::CompanySettings => __('Company settings'),
            self::Faqs => __('FAQs'),
            self::Sliders => __('Sliders'),
            self::ProviderWallets => __('Provider wallets'),
            self::ProviderTransfers => __('Provider transfers'),
            self::PlatformCommissions => __('Platform commissions'),
        };
    }

    /**
     * تجميع الأقسام تحت 6 موديولات رئيسية منظمة للعرض في شاشة الصلاحيات.
     *
     * @return array<int, array{key: string, label: string, icon: string, sections: array<int, self>}>
     */
    public static function grouped(): array
    {
        return [
            [
                'key' => 'admin_panel',
                'label' => __('Admin panel user permissions'),
                'icon' => 'fa-solid fa-user-shield',
                'sections' => [
                    self::Dashboard,
                    self::Users,
                    self::Permissions,
                    self::CompanySettings,
                    self::Pages,
                    self::Faqs,
                    self::Sliders,
                    self::About,
                ],
            ],
            [
                'key' => 'resident',
                'label' => __('Resident permissions'),
                'icon' => 'fa-solid fa-house-user',
                'sections' => [
                    self::Residents,
                    self::Realestate,
                    self::Regions,
                    self::Cities,
                    self::Content,
                    self::Orders,
                    self::Emergencies,
                    self::Subscriptions,
                ],
            ],
            [
                'key' => 'provider',
                'label' => __('Provider permissions'),
                'icon' => 'fa-solid fa-building-shield',
                'sections' => [
                    self::Providers,
                ],
            ],
            [
                'key' => 'technician',
                'label' => __('Technician permissions'),
                'icon' => 'fa-solid fa-user-gear',
                'sections' => [
                    self::Technicians,
                    self::TechniciansMap,
                ],
            ],
            [
                'key' => 'catalog',
                'label' => __('Services and pricing'),
                'icon' => 'fa-solid fa-screwdriver-wrench',
                'sections' => [
                    self::ServiceCategories,
                    self::Services,
                    self::SubServices,
                    self::Prices,
                    self::Packages,
                    self::Features,
                ],
            ],
            [
                'key' => 'finance',
                'label' => __('Wallets and finance'),
                'icon' => 'fa-solid fa-wallet',
                'sections' => [
                    self::ProviderWallets,
                    self::ProviderTransfers,
                    self::PlatformCommissions,
                ],
            ],
        ];
    }
}
