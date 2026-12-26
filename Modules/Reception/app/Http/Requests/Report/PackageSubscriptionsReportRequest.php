<?php

namespace Modules\Reception\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Modules\Reception\Enums\PatientPackageStatusEnum;

class PackageSubscriptionsReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date'           => ['nullable', 'date'],
            'start_date'     => ['nullable', 'date'],
            'end_date'       => ['nullable', 'date', 'after_or_equal:start_date'],
            'package_id'     => ['nullable', 'integer', 'exists:packages,id'],
            'department_id'  => ['nullable', 'integer', 'exists:departments,id'],
            'patient_id'     => ['nullable', 'integer', 'exists:patients,id'],
            'status'         => ['nullable', new Enum(PatientPackageStatusEnum::class)],
            'payment_status' => ['nullable', 'in:paid,unpaid'],
            'search'         => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.date'               => 'التاريخ غير صالح.',
            'start_date.date'         => 'تاريخ البداية غير صحيح.',
            'end_date.date'           => 'تاريخ النهاية غير صحيح.',
            'end_date.after_or_equal' => 'تاريخ النهاية يجب أن يكون مساوياً أو بعد تاريخ البداية.',
            'package_id.exists'       => 'العرض / الباقة المحددة غير موجودة.',
            'department_id.exists'    => 'القسم المحدد غير موجود.',
            'patient_id.exists'       => 'المريض المحدد غير موجود.',
            'payment_status.in'       => 'حالة السداد يجب أن تكون paid أو unpaid.',
        ];
    }
}
