<?php
namespace App\Modules\Identity\Enums;
/** أسماء عمليات المجال المستخدمة في الأحداث. */
enum Operation: string
{
    case ApiAuthRegister = 'ApiAuthService.register';
    case ApiAuthLogin = 'ApiAuthService.login';
    case ApiAuthLogout = 'ApiAuthService.logout';
    case ApiAuthValidateMobile = 'ApiAuthService.validateMobile';
    case ApiAuthSendOtp = 'ApiAuthService.sendOtp';
    case ApiAuthVerifyOtp = 'ApiAuthService.verifyOtp';
    case ApiAuthDeleteAccount = 'ApiAuthService.deleteAccount';
    case ApiProfileUpdateProfile = 'ApiProfileService.updateProfile';
    case ApiProfileUpdateMobile = 'ApiProfileService.updateMobile';
    case ApiDeleteAccount = 'ApiProfileService.deleteAccount';
    case AdminUserDelete = 'AdminUserService.delete';
    case AdminUserStore = 'AdminUserService.store';
    case AdminUserUpdate = 'AdminUserService.update';
    case AdminUserResetPassword = 'AdminUserService.resetPassword';
    case CreateProviderAccount = 'provider-account.create';
    case ApiTechnicianLogin = 'ApiAuthService.technicianLogin';
    case ApiAuthForgotPassword = 'ApiAuthService.forgotPassword';
    case ApiAuthResetPassword = 'ApiAuthService.resetPassword';
    case ApiTechnicianForgotPassword = 'ApiAuthService.technicianForgotPassword';
    case ApiTechnicianResetPassword = 'ApiAuthService.technicianResetPassword';
}
