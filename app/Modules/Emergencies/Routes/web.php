<?php

use Illuminate\Support\Facades\Route;

// مسارات Emergencies فقط؛ الأسماء والروابط العامة محفوظة للتوافق مع العملاء.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/emergencies/create', [\App\Modules\Emergencies\Controllers\Admin\EmergencyCreationController::class, 'emergencyForm'])->name('emergencies.create');
    Route::post('/emergencies', [\App\Modules\Emergencies\Controllers\Admin\EmergencyCreationController::class, 'storeEmergency'])->name('emergencies.store');
    Route::get('/emergencies', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAdminController::class, 'index'])->name('emergencies.index');
    Route::get('/emergencies/export', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAdminController::class, 'export'])->name('emergencies.export');
    Route::put('/emergencies/{requestId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAdminController::class, 'update'])->name('emergencies.update');

    Route::put('emergency-settings/batch', [\App\Modules\Emergencies\Controllers\Admin\EmergencySettingAdminController::class, 'bulkUpdate'])->name('emergency-settings.bulk-update');
    Route::resource('emergency-settings', \App\Modules\Emergencies\Controllers\Admin\EmergencySettingAdminController::class)->except(['create', 'show', 'edit']);
    Route::post('emergency-settings/{id}/toggle', [\App\Modules\Emergencies\Controllers\Admin\EmergencySettingAdminController::class, 'toggle'])->whereNumber('id')->name('emergency-settings.toggle');

    Route::get('/emergency-types', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'index'])->name('emergency-types.index');
    Route::get('/emergency-types/create', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'create'])->name('emergency-types.create');
    Route::post('/emergency-types', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'store'])->name('emergency-types.store');
    Route::get('/emergency-types/{typeId}/edit', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'edit'])->whereNumber('typeId')->name('emergency-types.edit');
    Route::put('/emergency-types/{typeId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'update'])->whereNumber('typeId')->name('emergency-types.update');
    Route::delete('/emergency-types/{typeId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyTypeAdminController::class, 'destroy'])->whereNumber('typeId')->name('emergency-types.destroy');

    Route::get('/emergency-assignment-rules', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'index'])->name('emergency-assignment-rules.index');
    Route::get('/emergency-assignment-rules/create', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'create'])->name('emergency-assignment-rules.create');
    Route::post('/emergency-assignment-rules', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'store'])->name('emergency-assignment-rules.store');
    Route::get('/emergency-assignment-rules/{ruleId}/edit', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'edit'])->whereNumber('ruleId')->name('emergency-assignment-rules.edit');
    Route::put('/emergency-assignment-rules/{ruleId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'update'])->whereNumber('ruleId')->name('emergency-assignment-rules.update');
    Route::put('/emergency-assignment-rules/{ruleId}/toggle', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'toggle'])->whereNumber('ruleId')->name('emergency-assignment-rules.toggle');
    Route::delete('/emergency-assignment-rules/{ruleId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'destroy'])->whereNumber('ruleId')->name('emergency-assignment-rules.destroy');
    Route::get('/emergency-assignment-rules/ajax/provider-technicians/{providerId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'getProviderTechnicians'])->whereNumber('providerId')->name('emergency-assignment-rules.ajax.provider-technicians');
    Route::get('/emergency-assignment-rules/ajax/region-cities/{regionId}', [\App\Modules\Emergencies\Controllers\Admin\EmergencyAssignmentRuleAdminController::class, 'getRegionCities'])->whereNumber('regionId')->name('emergency-assignment-rules.ajax.region-cities');
});

Route::prefix('admin')->name('admin.')->middleware(['auth','admin'])->group(function () {
    Route::delete('/emergencies/{id}', [\App\Modules\Emergencies\Controllers\Admin\DeletionController::class, 'emergency'])->whereNumber('id')->name('emergencies.destroy');
});
