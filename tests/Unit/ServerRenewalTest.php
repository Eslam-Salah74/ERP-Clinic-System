<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Auth\Http\Controllers\AuthController;
use Modules\Setup\Models\Setting;
use Tests\TestCase;

class ServerRenewalTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_login_is_blocked_on_renewal_day_until_renew_route_is_visited(): void
    {
        config()->set('server_renewal.enabled', true);
        config()->set('server_renewal.renewal_day', 5);
        config()->set('server_renewal.secret', null);

        Setting::whereIn('key', ['server_renewed_cycle', 'server_renewed_at'])->delete();

        $controller = app(AuthController::class);

        // 1. قبل يوم 5 (يوم 4) -> غير محظور بموعد التجديد
        Carbon::setTestNow(Carbon::parse('2026-12-04 10:00:00'));
        $resBefore = $controller->login(new Request([
            'phone' => '01000000000',
            'password' => 'wrong',
        ]));
        $this->assertEquals(401, $resBefore->getStatusCode());

        // 2. يوم 5 قبل التجديد -> محظور برسالة انتهاء التجديد (403)
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00'));
        $resOnDay5 = $controller->login(new Request([
            'phone' => '01000000000',
            'password' => 'wrong',
        ]));
        $this->assertEquals(403, $resOnDay5->getStatusCode());
        $this->assertEquals(config('server_renewal.expired_message'), $resOnDay5->getData(true)['error']);

        // 3. زيارة روت التجديد -> يتفعل التجديد للدورة الحالية (2026-12)
        $renewRes = $controller->renewServer(new Request());
        $this->assertEquals(200, $renewRes->getStatusCode());
        $this->assertEquals('2026-12', $renewRes->getData(true)['cycle']);

        // 4. بعد التجديد في نفس الشهر -> يعدي فحص التجديد
        $resAfterRenew = $controller->login(new Request([
            'phone' => '01000000000',
            'password' => 'wrong',
        ]));
        $this->assertEquals(401, $resAfterRenew->getStatusCode());

        // 5. يوم 5 من الشهر التالي (2027-01-05) -> يرجع يتحظر تاني لحين زيارة الروت
        Carbon::setTestNow(Carbon::parse('2027-01-05 09:00:00'));
        $resNextMonth = $controller->login(new Request([
            'phone' => '01000000000',
            'password' => 'wrong',
        ]));
        $this->assertEquals(403, $resNextMonth->getStatusCode());
    }
}
