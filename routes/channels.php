<?php

use App\Modules\Access\Enums\DashboardSection;
use App\Modules\Access\Enums\PermissionAction;
use App\Modules\Access\Services\AdminPermissionService;
use App\Modules\Identity\Models\Admin;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('admin.technicians-tracking', function ($user): bool {
    if (!$user instanceof Admin || !$user->is_active) {
        return false;
    }

    $perms = app(AdminPermissionService::class);

    return $perms->allows($user, DashboardSection::TechniciansMap->value.'.'.PermissionAction::View->value);
});
