<?php

namespace Modules\Reception\Tests\Unit;

use App\Enums\UserType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Reception\Enums\PaymentMethodEnum;
use Modules\Reception\Enums\ShiftStatusEnum;
use Modules\Reception\Enums\TransactionTypeEnum;
use Modules\Reception\Models\Shift;
use Modules\Reception\Models\Transaction;
use Modules\Reception\Services\Report\ShiftsReportService;
use Modules\Setup\Models\Setting;
use Tests\TestCase;

class ShiftsReportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_shifts_report_separates_and_combines_shift_1_and_shift_2_by_day(): void
    {
        Setting::updateOrCreate(['key' => 'shift_1_start'], ['value' => '09:00', 'type' => 'text']);
        Setting::updateOrCreate(['key' => 'shift_1_end'], ['value' => '16:00', 'type' => 'text']);
        Setting::updateOrCreate(['key' => 'shift_2_start'], ['value' => '16:00', 'type' => 'text']);
        Setting::updateOrCreate(['key' => 'shift_2_end'], ['value' => '00:00', 'type' => 'text']);

        $user = User::create([
            'name'      => 'Receptionist Test',
            'email'     => 'rec_shift_test_' . uniqid() . '@clinic.com',
            'phone'     => '010' . rand(10000000, 99999999),
            'password'  => '123456',
            'type'      => UserType::RECEPTIONIST,
            'is_active' => true,
        ]);

        $targetDate = Carbon::parse('2026-12-20');

        // شفت 1: من 09:15 إلى 16:00
        $shift1 = Shift::create([
            'user_id'         => $user->id,
            'status'          => ShiftStatusEnum::CLOSED->value,
            'initial_balance' => 500,
            'final_balance'   => 1500,
            'start_time'      => $targetDate->copy()->setTime(9, 15),
            'end_time'        => $targetDate->copy()->setTime(16, 0),
            'is_late'         => true,
            'late_minutes'    => 15,
            'overtime_minutes'=> 0,
        ]);

        Transaction::create([
            'transaction_number' => 'TRX-TEST-' . uniqid(),
            'shift_id'           => $shift1->id,
            'type'           => TransactionTypeEnum::INCOME->value,
            'payment_method' => PaymentMethodEnum::CASH->value,
            'amount'         => 1000,
            'created_by'     => $user->id,
        ]);

        // شفت 2: من 16:10 إلى 00:00
        $shift2 = Shift::create([
            'user_id'         => $user->id,
            'status'          => ShiftStatusEnum::CLOSED->value,
            'initial_balance' => 300,
            'final_balance'   => 2300,
            'start_time'      => $targetDate->copy()->setTime(16, 10),
            'end_time'        => $targetDate->copy()->addDay()->setTime(0, 0),
            'is_late'         => true,
            'late_minutes'    => 10,
            'overtime_minutes'=> 0,
        ]);

        Transaction::create([
            'transaction_number' => 'TRX-TEST-' . uniqid(),
            'shift_id'           => $shift2->id,
            'type'           => TransactionTypeEnum::INCOME->value,
            'payment_method' => PaymentMethodEnum::VISA->value,
            'amount'         => 2000,
            'created_by'     => $user->id,
        ]);

        $service = app(ShiftsReportService::class);

        // 1. جلب الشفتين معاً
        $allRes = $service->getShiftsReport(new Request(['date' => '2026-12-20', 'shift_number' => 'all']))->getData(true);
        $this->assertEquals(200, $allRes['status']);
        $this->assertEquals(2, $allRes['data']['combined_summary']['shifts_count']);
        $this->assertEquals(3000.0, $allRes['data']['combined_summary']['treasury_summary']['total_collected_revenue']);
        $this->assertEquals(1, $allRes['data']['shift_1']['shifts_count']);
        $this->assertEquals(1000.0, $allRes['data']['shift_1']['treasury_summary']['cash_collected']);
        $this->assertEquals(1, $allRes['data']['shift_2']['shifts_count']);
        $this->assertEquals(2000.0, $allRes['data']['shift_2']['treasury_summary']['visa_collected']);

        // 2. جلب الشفت الأول فقط
        $s1Res = $service->getShiftsReport(new Request(['date' => '2026-12-20', 'shift_number' => '1']))->getData(true);
        $this->assertEquals(1, $s1Res['data']['combined_summary']['shifts_count']);
        $this->assertEquals(1000.0, $s1Res['data']['combined_summary']['treasury_summary']['total_collected_revenue']);
        $this->assertArrayHasKey('shift_1', $s1Res['data']);
        $this->assertArrayNotHasKey('shift_2', $s1Res['data']);

        // 3. جلب الشفت الثاني فقط
        $s2Res = $service->getShiftsReport(new Request(['date' => '2026-12-20', 'shift_number' => '2']))->getData(true);
        $this->assertEquals(1, $s2Res['data']['combined_summary']['shifts_count']);
        $this->assertEquals(2000.0, $s2Res['data']['combined_summary']['treasury_summary']['total_collected_revenue']);
        $this->assertArrayHasKey('shift_2', $s2Res['data']);
        $this->assertArrayNotHasKey('shift_1', $s2Res['data']);
    }
}
