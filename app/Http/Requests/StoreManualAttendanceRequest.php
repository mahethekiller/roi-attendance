<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreManualAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('super-admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'punch_date' => ['required', 'date_format:Y-m-d'],
            'show_status' => ['required', 'string', 'in:present,absent'],
            'check_in_time' => ['nullable', 'required_if:show_status,present', 'date_format:H:i'],
            'check_out_time' => ['nullable', 'date_format:H:i'],
            'overwrite_existing' => ['nullable', 'boolean'],
            'push_to_biometric' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('show_status') !== 'present') {
                return;
            }

            $in = $this->input('check_in_time');
            $out = $this->input('check_out_time');

            if (!empty($in) && !empty($out) && $out <= $in) {
                $validator->errors()->add('check_out_time', 'Check-out time must be later than check-in time.');
            }
        });
    }
}
