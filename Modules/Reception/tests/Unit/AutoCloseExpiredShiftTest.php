<?php

namespace Modules\Reception\Tests\Unit;

use App\Enums\UserType;
use App\Http\Middleware\CheckExpiredShiftMiddleware;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Reception\Enums\ShiftStatusEnum;
use Modules\Reception\Models\Shift;
use Modules\Reception\Services\Shift\ShiftService;
use Modules\Setup\Models\Setting;
use Tests\TestCase;

class AutoCloseExpiredShiftTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::updateOrCreate(['key' => 'shift_1_start'], ['value' => '09:00']);
        Setting::updateOrCreate(['key' => 'shift_1_end'], ['value' => '16:00']);
        Setting::updateOrCreate(['key' => 'shift_2_start'], ['value' => '16:00']);
        Setting::updateOrCreate(['key' => 'shift_2_end'], ['value' => '00:00']);
        Setting::updateOrCreate(['key' => 'enable_gps_attendance'], ['value' => 'false']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_morning_shift_auto_closes_after_shift_1_end_and_middleware_logs_out(): void
    {
        $user = User::create([
            'name' => 'Reception Shift1 Test',
            'email' => 'rec_s1_' . uniqid() . '@example.com',
            'phone' => '01055' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::RECEPTIONIST->value,
            'is_active' => true,
        ]);

        // فتح شفت صباحي الساعة 10:00
        $shift = Shift::create([
            'user_id' => $user->id,
            'status' => ShiftStatusEnum::OPEN->value,
            'initial_balance' => 500,
            'start_time' => Carbon::parse('2026-06-15 10:00:00'),
        ]);

        $service = app(ShiftService::class);

        // قبل نهاية الشفت (15:59) -> يظل مفتوحاً
        Carbon::setTestNow(Carbon::parse('2026-06-15 15:59:00'));
        $this->assertEquals(0, $service->autoCloseExpiredShifts($user->id));
        $this->assertEquals(ShiftStatusEnum::OPEN, $shift->fresh()->status);

        // بعد نهاية الشفت الصباحي (16:01) -> الميدل وير يغلق الشفت ويرد 401 لتسجيل الخروج
        Carbon::setTestNow(Carbon::parse('2026-06-15 16:01:00'));
        $this->actingAs($user);
        $this->actingAs($user, 'api');

        $middleware = new CheckExpiredShiftMiddleware();
        $res = $middleware->handle(new Request(), fn () => response()->json(['ok' => true], 200));

        $this->assertEquals(401, $res->getStatusCode());

        $shift->refresh();
        $this->assertEquals(ShiftStatusEnum::CLOSED, $shift->status);
        $this->assertEquals('2026-06-15 16:00:00', $shift->end_time->format('Y-m-d H:i:s'));
        $this->assertNull($shift->final_balance);

        // الموظف يعيد تسجيل الدخول ثم يدخل الرصيد الختامي للشفت المغلق تلقائياً
        $this->actingAs($user);
        $settleRes = $service->closeShift($shift->id, new Request(['final_balance' => 500]));
        $this->assertEquals(200, $settleRes->getStatusCode());
        $this->assertEquals(500.0, (float) $shift->fresh()->final_balance);
    }

    public function test_evening_shift_auto_closes_at_midnight_and_allows_opening_new_shift(): void
    {
        $user = User::create([
            'name' => 'Reception Shift2 Test',
            'email' => 'rec_s2_' . uniqid() . '@example.com',
            'phone' => '01044' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::RECEPTIONIST->value,
            'is_active' => true,
        ]);

        // فتح شفت مسائي الساعة 18:00
        $shift = Shift::create([
            'user_id' => $user->id,
            'status' => ShiftStatusEnum::OPEN->value,
            'initial_balance' => 300,
            'start_time' => Carbon::parse('2026-06-15 18:00:00'),
        ]);

        $service = app(ShiftService::class);

        // الساعة 23:59 -> ما زال مفتوحاً
        Carbon::setTestNow(Carbon::parse('2026-06-15 23:59:00'));
        $this->assertEquals(0, $service->autoCloseExpiredShifts($user->id));

        // اليوم التالي الساعة 09:05 -> عند فتح شفت جديد يُغلق الشفت القديم تلقائياً ويُفتح الجديد بنجاح
        Carbon::setTestNow(Carbon::parse('2026-06-16 09:05:00'));
        $this->actingAs($user, 'api');

        $openRes = $service->openShift(new Request(['initial_balance' => 200]));
        $this->assertEquals(201, $openRes->getStatusCode());

        $shift->refresh();
        $this->assertEquals(ShiftStatusEnum::CLOSED, $shift->status);
        $this->assertEquals('2026-06-16 00:00:00', $shift->end_time->format('Y-m-d H:i:s'));
    }
}
