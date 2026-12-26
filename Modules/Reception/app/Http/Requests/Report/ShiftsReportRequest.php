<?php

namespace Modules\Reception\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;

class ShiftsReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date'         => ['nullable', 'date'],
            'start_date'   => ['nullable', 'date'],
            'end_date'     => ['nullable', 'date', 'after_or_equal:start_date'],
            'shift_number' => ['nullable', 'in:1,2,all'],
            'user_id'      => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date'               => 'تاريخ التقرير يجب أن يكون تاريخاً صالحاً.',
            'start_date.date'         => 'تاريخ البداية غير صحيح.',
            'end_date.date'           => 'تاريخ النهاية غير صحيح.',
            'end_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون مساوياً أو بعد تاريخ البداية.',
            'shift_number.in'         => 'رقم الشفت يجب أن يكون 1 أو 2 أو all.',
            'user_id.exists'          => 'المستخدم / الموظف المحدد غير موجود.',
        ];
    }
}
