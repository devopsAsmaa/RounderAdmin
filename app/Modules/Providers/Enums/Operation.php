<?php
namespace App\Modules\Providers\Enums;
/** أسماء عمليات المجال المستخدمة في الأحداث. */
enum Operation: string
{
    case AdminProviderStore = 'AdminProviderService.store';
    case AdminProviderUpdate = 'AdminProviderService.update';
    case AdminTechnicianStore = 'AdminTechnicianService.store';
    case AdminTechnicianUpdate = 'AdminTechnicianService.update';
    case AdminTechnicianDelete = 'AdminTechnicianService.destroy';
    case RecordCommission = 'commission.record';
}
