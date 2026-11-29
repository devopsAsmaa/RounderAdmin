<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\TechnicianRequest;
use Illuminate\Validation\Rule;

/** التحقق من فلاتر قائمة طلبات الفني. */
class ApiTechnicianOrderIndexRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'status_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:50'],
            'status_code' => ['nullable', 'string', 'max:50'],
            'completed' => ['nullable'],
            'is_completed' => ['nullable'],
            'include_emergencies' => ['nullable'],
            'with_emergencies' => ['nullable'],
            'type' => ['nullable', 'string', 'max:50'],
            'tab' => ['nullable', 'string', Rule::in([
                'active', 'completed', 'all', 'today', 'home',
                'tasks', 'my_tasks', 'ongoing', 'accepted_and_started',
                'in_progress', 'accepted', 'started',
                'pending', 'available', 'new',
                'delegate_accepted', 'accepted_by_delegate',
            ])],
            'today' => ['nullable'],
            'is_today' => ['nullable'],
            'scope' => ['nullable', 'string', Rule::in([
                'today', 'home', 'active', 'completed', 'all',
                'tasks', 'my_tasks', 'ongoing', 'accepted_and_started', 'in_progress',
                'pending', 'available', 'new',
                'delegate_accepted', 'accepted_by_delegate',
            ])],
            'pending' => ['nullable'],
            'available' => ['nullable'],
            'delegate_accepted' => ['nullable'],
            'is_delegate_accepted' => ['nullable'],
            'accepted_by_delegate' => ['nullable'],
            'accepted_and_started' => ['nullable'],
            'ongoing' => ['nullable'],
            'tasks' => ['nullable'],
            'my_tasks' => ['nullable'],
            'started' => ['nullable'],
            'only_started' => ['nullable'],
            'accepted' => ['nullable'],
            'only_accepted' => ['nullable'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'long' => ['nullable', 'numeric', 'between:-180,180'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'numeric', 'min:0'],
            'max_distance' => ['nullable', 'numeric', 'min:0'],
            'nearest' => ['nullable'],
            'sort_by' => ['nullable', 'string', 'max:50'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
