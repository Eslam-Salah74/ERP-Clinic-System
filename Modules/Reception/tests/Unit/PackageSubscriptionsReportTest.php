<?php

namespace Modules\Reception\Tests\Unit;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Reception\Enums\PatientPackageStatusEnum;
use Modules\Reception\Models\Patient;
use Modules\Reception\Models\PatientPackage;
use Modules\Reception\Models\PatientPackageBalance;
use Modules\Reception\Services\Report\PackageSubscriptionsReportService;
use Modules\Setup\Enums\PackageItemTypeEnum;
use Modules\Setup\Enums\PackageTypeEnum;
use Modules\Setup\Models\Department;
use Modules\Setup\Models\Package;
use Tests\TestCase;

class PackageSubscriptionsReportTest extends TestCase
{
    use DatabaseTransactions;

    public function test_package_subscriptions_report_returns_summary_breakdown_and_subscribers(): void
    {
        $department = Department::create([
            'name'      => 'قسم الليزر Test ' . uniqid(),
            'is_active' => true,
        ]);

        $package = Package::create([
            'department_id'  => $department->id,
            'name'           => 'عرض ليزر 8 جلسات ' . uniqid(),
            'type'           => PackageTypeEnum::SESSIONS->value,
            'original_price' => 4000,
            'price'          => 2800,
            'start_date'     => '2026-12-01',
            'end_date'       => '2027-06-01',
            'is_active'      => true,
        ]);

        $patient1 = Patient::create([
            'name'  => 'أحمد محمد Test',
            'phone' => '010' . rand(10000000, 99999999),
        ]);

        $patient2 = Patient::create([
            'name'  => 'سارة علي Test',
            'phone' => '011' . rand(10000000, 99999999),
        ]);

        $sub1 = PatientPackage::create([
            'patient_id'       => $patient1->id,
            'package_id'       => $package->id,
            'total_price'      => 2800,
            'paid_amount'      => 2800,
            'remaining_amount' => 0,
            'status'           => PatientPackageStatusEnum::ACTIVE->value,
            'start_date'       => '2026-12-26',
            'expires_at'       => '2027-06-01',
        ]);

        PatientPackageBalance::create([
            'patient_package_id' => $sub1->id,
            'item_type'          => PackageItemTypeEnum::SERVICE->value,
            'total_quantity'     => 8,
            'consumed_quantity'  => 2,
            'remaining_quantity' => 6,
        ]);

        PatientPackage::create([
            'patient_id'       => $patient2->id,
            'package_id'       => $package->id,
            'total_price'      => 2800,
            'paid_amount'      => 1000,
            'remaining_amount' => 1800,
            'status'           => PatientPackageStatusEnum::ACTIVE->value,
            'start_date'       => '2026-12-26',
            'expires_at'       => '2027-06-01',
        ]);

        $service = app(PackageSubscriptionsReportService::class);

        $res = $service->getReport(new Request(['package_id' => $package->id]))->getData(true);
        $this->assertEquals(200, $res['status']);
        $this->assertEquals(2, $res['data']['summary']['total_subscriptions']);
        $this->assertEquals(2, $res['data']['summary']['unique_patients_count']);
        $this->assertEquals(5600.0, $res['data']['summary']['total_value']);
        $this->assertEquals(3800.0, $res['data']['summary']['total_paid']);
        $this->assertEquals(1800.0, $res['data']['summary']['total_remaining']);
        $this->assertCount(1, $res['data']['packages_breakdown']);
        $this->assertCount(2, $res['data']['subscriptions']);

        // فلتر غير المسدد بالكامل
        $unpaidRes = $service->getReport(new Request([
            'package_id'     => $package->id,
            'payment_status' => 'unpaid',
        ]))->getData(true);
        $this->assertEquals(1, $unpaidRes['data']['summary']['total_subscriptions']);
        $this->assertEquals('سارة علي Test', $unpaidRes['data']['subscriptions'][0]['patient_name']);
    }
}
