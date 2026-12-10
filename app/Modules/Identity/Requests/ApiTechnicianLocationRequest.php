<?php

namespace App\Modules\Identity\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** يتحقق من إحداثيات موقع الفني المرسلة من التطبيق. */
class ApiTechnicianLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $lat = $this->input('latitude', $this->input('lat'));
        $lng = $this->input('longitude', $this->input('lng', $this->input('long')));

        $this->merge([
            'latitude' => $lat,
            'longitude' => $lng,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }
}
