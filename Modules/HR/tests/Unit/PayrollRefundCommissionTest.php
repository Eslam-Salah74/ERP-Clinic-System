<?php

namespace Modules\HR\Tests\Unit;

use App\Enums\UserType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\HR\Enums\CommissionTypeEnum;
use Modules\HR\Enums\ContractTypeEnum;
use Modules\HR\Models\StaffContract;
use Modules\HR\Services\Payroll\PayrollService;
use Modules\Inventory\Models\Item;
use Modules\Reception\Enums\InvoiceStatusEnum;
use Modules\Reception\Models\Invoice;
use Modules\Reception\Models\InvoiceItem;
use Modules\Reception\Models\Patient;
use Modules\Setup\Enums\ServiceTypeEnum;
use Modules\Setup\Models\Department;
use Modules\Setup\Models\Service;
use Tests\TestCase;

class PayrollRefundCommissionTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_and_partial_refunds_exclude_or_reduce_commissions(): void
    {
        $month = '2026-06';
        $invoiceDate = Carbon::parse('2026-06-15 12:00:00');
        Carbon::setTestNow($invoiceDate);

        $department = Department::firstOrCreate(
            ['name' => 'Refund Test Dept'],
            ['is_active' => true]
        );

        $service = Service::create([
            'department_id' => $department->id,
            'name' => 'Laser Session Test',
            'type' => ServiceTypeEnum::DEVICE->value,
            'price' => 1000,
            'is_active' => true,
        ]);

        $product = Item::create([
            'name' => 'Cream Test',
            'sku' => 'SKU-REF-' . uniqid(),
            'unit' => 'piece',
            'purchase_price' => 50,
            'sale_price' => 200,
            'current_stock' => 20,
            'min_stock_alert' => 2,
            'is_active' => true,
        ]);

        $patient = Patient::create([
            'name' => 'Refund Test Patient',
            'phone' => '01099' . rand(100000, 999999),
        ]);

        $doctor = User::create([
            'name' => 'Dr Refund Test',
            'email' => 'dr_refund_' . uniqid() . '@example.com',
            'phone' => '01088' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::DOCTOR->value,
            'is_active' => true,
        ]);

        StaffContract::create([
            'user_id' => $doctor->id,
            'contract_type' => ContractTypeEnum::DOCTOR->value,
            'start_date' => '2026-06-01',
            'other_service_commission_percentage' => 10,
            'is_active' => true,
        ]);

        $nurse = User::create([
            'name' => 'Nurse Refund Test',
            'email' => 'nurse_refund_' . uniqid() . '@example.com',
            'phone' => '01077' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::NURSE->value,
            'is_active' => true,
        ]);

        StaffContract::create([
            'user_id' => $nurse->id,
            'contract_type' => ContractTypeEnum::NURSE->value,
            'start_date' => '2026-06-01',
            'device_session_commission' => 50,
            'medication_commission_type' => CommissionTypeEnum::PERCENTAGE->value,
            'medication_commission_value' => 5,
            'is_active' => true,
        ]);

        $reception = User::create([
            'name' => 'Reception Refund Test',
            'email' => 'rec_refund_' . uniqid() . '@example.com',
            'phone' => '01066' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::RECEPTIONIST->value,
            'is_active' => true,
        ]);

        StaffContract::create([
            'user_id' => $reception->id,
            'contract_type' => ContractTypeEnum::RECEPTIONIST->value,
            'start_date' => '2026-06-01',
            'applies_department_commission' => true,
            'department_commissions' => [
                ['department_id' => $department->id, 'percentage' => 2],
            ],
            'is_active' => true,
        ]);

        // 1. فاتورة مستردة بالكامل (يجب ألا تحسب لها أي عمولة)
        $fullRefundInv = Invoice::create([
            'invoice_number' => 'INV-TEST-FULL-' . uniqid(),
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'nurse_id' => $nurse->id,
            'type' => 'session',
            'status' => InvoiceStatusEnum::REFUNDED->value,
            'payment_method' => 'cash',
            'sub_total' => 1000,
            'discount' => 0,
            'grand_total' => 1000,
            'paid_amount' => 1000,
            'remaining_amount' => 0,
            'refunded_amount' => 1000,
            'created_by' => $reception->id,
            'created_at' => $invoiceDate,
        ]);

        InvoiceItem::create([
            'invoice_id' => $fullRefundInv->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'item_name' => $service->name,
            'unit_price' => 1000,
            'quantity' => 1,
            'total_price' => 1000,
            'returned_qty' => 1,
        ]);

        // 2. فاتورة مستردة جزئياً (كمية 2، مرتجع 1 => الصافي 1 خدمة + 1 منتج)
        $partialRefundInv = Invoice::create([
            'invoice_number' => 'INV-TEST-PART-' . uniqid(),
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'nurse_id' => $nurse->id,
            'type' => 'session',
            'status' => InvoiceStatusEnum::PAID->value,
            'payment_method' => 'cash',
            'sub_total' => 2400,
            'discount' => 0,
            'grand_total' => 2400,
            'paid_amount' => 2400,
            'remaining_amount' => 0,
            'refunded_amount' => 1200,
            'created_by' => $reception->id,
            'created_at' => $invoiceDate,
        ]);

        InvoiceItem::create([
            'invoice_id' => $partialRefundInv->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'item_name' => $service->name,
            'unit_price' => 1000,
            'quantity' => 2,
            'total_price' => 2000,
            'returned_qty' => 1,
        ]);

        InvoiceItem::create([
            'invoice_id' => $partialRefundInv->id,
            'item_type' => 'product',
            'product_id' => $product->id,
            'item_name' => $product->name,
            'unit_price' => 200,
            'quantity' => 2,
            'total_price' => 400,
            'returned_qty' => 1,
        ]);

        $payrollService = app(PayrollService::class);

        // الطبيب: فقط 10% من 1000 (الصافي بعد الاسترداد الجزئي) = 100 ج
        $doctorPayroll = $payrollService->calculateAndSavePayroll($doctor->id, $month);
        $this->assertEquals(1, (float) $doctorPayroll->services_count);
        $this->assertEquals(100.0, (float) $doctorPayroll->service_commissions_amount);

        // الممرضة: فقط 1 جلسة جهاز (50 ج) + عمولة منتجات (5% من 200 = 10 ج + أي منتجات أخرى بالفترة)
        $nursePayroll = $payrollService->calculateAndSavePayroll($nurse->id, $month);
        $this->assertEquals(1, (int) $nursePayroll->device_sessions_count);
        $this->assertEquals(50.0, (float) $nursePayroll->device_commissions_amount);
        $this->assertEquals(10.0, (float) $nursePayroll->product_commissions_amount);

        // الاستقبال: 2% من صافي إيراد القسم (1000 فقط) = 20 ج
        $receptionPayroll = $payrollService->calculateAndSavePayroll($reception->id, $month);
        $this->assertEquals(20.0, (float) $receptionPayroll->department_commissions_amount);
    }
}
