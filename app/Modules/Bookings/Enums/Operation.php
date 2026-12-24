<?php
namespace App\Modules\Bookings\Enums;
/** أسماء عمليات المجال المستخدمة في الأحداث. */
enum Operation: string
{
    case ApiBookingStore = 'ApiBookingService.store';
    case ApiBookingCancel = 'ApiBookingService.cancel';
    case ApiBookingAdditionalWorkDecision = 'ApiBookingService.decideAdditionalWork';
    case AdminOrderAdminServiceUpdate = 'AdminServiceOrderAdminService.update';
    case ApiBookingRatingRateBooking = 'ApiBookingRatingService.rateBooking';
    case AdminOrderCreationStoreService = 'AdminOrderCreationService.storeService';
    case ApiTechnicianConfirmOrder = 'ApiTechnicianBookingService.confirmOrder';
    case ApiTechnicianUpdateStatus = 'ApiTechnicianBookingService.updateStatus';
    case ApiTechnicianAcceptOrder = 'ApiTechnicianBookingService.acceptOrder';
    case ApiTechnicianDeclineOrder = 'ApiTechnicianBookingService.declineOrder';
    case ApiTechnicianStartOrder = 'ApiTechnicianBookingService.startOrder';
}
