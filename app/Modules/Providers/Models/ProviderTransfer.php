<?php

namespace App\Modules\Providers\Models;

use App\Modules\Identity\Models\Admin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * سجل التحويلات المالية والحوالات البنكية المنفذة لمزود الخدمة.
 */
class ProviderTransfer extends Model
{
    use HasFactory;

    protected $table = 'provider_transfers';

    protected $fillable = [
        'provider_profile_id',
        'admin_id',
        'amount',
        'reference_number',
        'receipt_photo_path',
        'transfer_date',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transfer_date' => 'date',
    ];

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_profile_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * الحصول على الرابط المباشر لصورة إيصال التحويل.
     */
    public function getReceiptUrlAttribute(): ?string
    {
        if (empty($this->receipt_photo_path)) {
            return null;
        }

        return Storage::disk('public')->url($this->receipt_photo_path);
    }
}
