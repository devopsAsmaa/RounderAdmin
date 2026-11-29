<?php

namespace App\Modules\Providers\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminStoreProviderTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider_profile_id' => ['required', 'integer', 'exists:provider_profiles,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
            'transfer_date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'receipt_photo' => ['nullable', 'file', 'mimes:jpeg,png,jpg,webp,pdf', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'provider_profile_id' => __('Provider'),
            'amount' => __('Transfer amount'),
            'transfer_date' => __('Transfer date'),
            'reference_number' => __('Reference number'),
            'receipt_photo' => __('Receipt photo'),
            'notes' => __('Notes'),
        ];
    }
}
