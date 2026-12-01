<?php
namespace App\Modules\Emergencies\Enums;
/** أسماء عمليات المجال المستخدمة في الأحداث. */
enum Operation: string
{
    case AdminEmergencyAdminUpdate = 'AdminEmergencyAdminService.update';
    case AdminEmergencyCreationStoreEmergency = 'AdminEmergencyCreationService.storeEmergency';
    case AdminEmergencyTypeStore = 'AdminEmergencyTypeService.store';
    case AdminEmergencyTypeUpdate = 'AdminEmergencyTypeService.update';
    case AdminEmergencyAssignmentRuleStore = 'AdminEmergencyAssignmentRuleService.store';
    case AdminEmergencyAssignmentRuleUpdate = 'AdminEmergencyAssignmentRuleService.update';
    case ApiEmergencyRequestStore = 'ApiEmergencyRequestService.store';
    case ApiEmergencyRequestCancel = 'ApiEmergencyRequestService.cancel';
    case ApiTechnicianEmergencyUpdate = 'ApiTechnicianEmergencyService.update';
    case ApiTechnicianEmergencySendOtp = 'ApiTechnicianEmergencyService.sendOtp';
    case ApiTechnicianEmergencyConfirm = 'ApiTechnicianEmergencyService.confirm';
    case ApiTechnicianEmergencyAccept = 'ApiTechnicianEmergencyService.accept';
    case ApiTechnicianEmergencyDecline = 'ApiTechnicianEmergencyService.decline';
    case ApiTechnicianEmergencyStart = 'ApiTechnicianEmergencyService.start';
}
