<?php

namespace Modules\Reception\Http\Requests\PatientPackage;

use Illuminate\Foundation\Http\FormRequest;

class ImportLegacyPackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'exists:patients,id'],
            'package_id' => ['required', 'exists:packages,id'],
            'total_price' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'consumed_quantity' => ['nullable', 'numeric', 'min:0'],
            'remaining_quantity' => ['nullable', 'numeric', 'min:0'],
            'balances' => ['nullable', 'array'],
            'balances.*.package_item_id' => ['nullable', 'integer'],
            'balances.*.service_id' => ['nullable', 'integer'],
            'balances.*.product_id' => ['nullable', 'integer'],
            'balances.*.consumed_quantity' => ['nullable', 'numeric', 'min:0'],
            'balances.*.remaining_quantity' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'patient_id.required' => 'بيانات المريض مطلوبة.',
            'package_id.required' => 'يجب اختيار الباقة / العرض.',
            'paid_amount.required' => 'المبلغ المدفوع مسبقاً مطلوب.',
        ];
    }
}
