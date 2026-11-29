<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\TechnicianRequest;
use Illuminate\Validation\Rule;

/** التحقق من فلاتر قائمة طلبات الطوارئ للفني. */
class ApiTechnicianEmergencyIndexRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'status_id' => ['nullable', 'integer'],
            'status_code' => ['nullable', 'string', 'max:50'],
            'tab' => ['nullable', 'string', Rule::in([
                'all', 'active', 'in_progress', 'completed', 'resolved', 'today', 'home',
                'tasks', 'my_tasks', 'ongoing', 'accepted_and_started',
                'pending', 'available', 'new',
                'delegate_accepted', 'accepted_by_delegate', 'accepted',
            ])],
            'today' => ['nullable'],
            'is_today' => ['nullable'],
            'scope' => ['nullable', 'string', Rule::in([
                'today', 'home', 'active', 'completed', 'all',
                'tasks', 'my_tasks', 'ongoing', 'accepted_and_started',
                'pending', 'available', 'new',
                'delegate_accepted', 'accepted_by_delegate', 'accepted',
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
            'accepted' => ['nullable'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
