<?php
namespace App\Modules\Identity\Services;
use App\Modules\Identity\Enums\RoleCode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
/** سياسة مصادقة المدير؛ دورة جلسة HTTP تبقى في المتحكم. */
class AdminAuthService
{
    /**
     * يمنع إنشاء جلسة إدارة لحساب ساكن أو مزود.
     * @param array<string, mixed> $input
     * @return void
     * @throws ValidationException إذا لم تكن بيانات المدير صحيحة.
     */
    public function login(array $input): void
    {
        $login = trim((string) ($input['email'] ?? ''));
        $credentialKey = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        if ($credentialKey === 'phone') {
            $login = \App\Core\Support\SaudiPhone::normalize($login);
        }

        if (!Auth::attempt([$credentialKey => $login, 'password' => $input['password'], 'is_active'=>true],
            (bool) ($input['remember'] ?? false)) || !(Auth::user() instanceof \App\Modules\Identity\Models\Admin)) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
    }
    /**
     * إغلاق المصادقة قبل إبطال جلسة المتصفح.
     * @return void
     */
    public function logout(): void { Auth::logout(); }
    /** اختيار صفحة يستطيع الحساب فتحها بعد تسجيل الدخول. @return string */
    public function landingRoute(): string
    {
        $access=app(\App\Modules\Access\Services\AdminPermissionService::class);
        foreach ([
            'admin.dashboard',
            'admin.providers.index',
            'admin.technicians.index',
            'admin.technicians.map',
            'admin.providers.finance.index',
            'admin.providers.transfers.index',
            'admin.providers.commissions.index',
            'admin.residents.index',
            'admin.realestate.index',
            'admin.regions.index',
            'admin.cities.index',
            'admin.service-categories.index',
            'admin.services.index',
            'admin.sub-services.index',
            'admin.prices.index',
            'admin.packages.index',
            'admin.package-features.index',
            'admin.subscriptions.index',
            'admin.content.index',
            'admin.service-orders.index',
            'admin.emergencies.index',
            'admin.users.index',
            'admin.permissions.index',
            'admin.company-settings.edit',
            'admin.pages.index',
            'admin.faqs.index',
            'admin.sliders.index',
            'admin.about',
        ] as $route) {
            if ($access->allowsRoute(Auth::user(),$route,'GET')) return $route;
        }
        return 'admin.dashboard';
    }
}
