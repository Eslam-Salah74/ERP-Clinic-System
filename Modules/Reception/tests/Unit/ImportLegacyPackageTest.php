<?php

namespace Modules\Reception\Tests\Unit;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Reception\Enums\PaymentMethodEnum;
use Modules\Reception\Enums\ShiftStatusEnum;
use Modules\Reception\Models\Invoice;
use Modules\Reception\Models\Patient;
use Modules\Reception\Models\PatientPackage;
use Modules\Reception\Models\PatientPackageConsumption;
use Modules\Reception\Models\Shift;
use Modules\Reception\Models\Transaction;
use Modules\Reception\Services\PatientPackage\PatientPackageService;
use Modules\Setup\Enums\PackageTypeEnum;
use Modules\Setup\Enums\ServiceTypeEnum;
use Modules\Setup\Models\Department;
use Modules\Setup\Models\Package;
use Modules\Setup\Models\PackageItem;
use Modules\Setup\Models\Service;
use Tests\TestCase;

class ImportLegacyPackageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_import_legacy_package_creates_balances_without_invoice_transaction_or_doctor_commission(): void
    {
        $user = User::create([
            'name' => 'Admin Legacy Pkg',
            'email' => 'admin_legacy_' . uniqid() . '@example.com',
            'phone' => '01033' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::ADMIN->value,
            'is_active' => true,
        ]);
        $this->actingAs($user);

        $doctor = User::create([
            'name' => 'Dr Legacy Pkg',
            'email' => 'dr_legacy_' . uniqid() . '@example.com',
            'phone' => '01022' . rand(100000, 999999),
            'password' => bcrypt('password'),
            'type' => UserType::DOCTOR->value,
            'is_active' => true,
        ]);

        $dept = Department::firstOrCreate(['name' => 'Legacy Test Dept'], ['is_active' => true]);
        $service = Service::create([
            'department_id' => $dept->id,
            'name' => 'Legacy Laser 8 Sessions',
            'type' => ServiceTypeEnum::DEVICE->value,
            'price' => 500,
            'is_active' => true,
        ]);

        $package = Package::create([
            'name' => 'عرض 8 جلسات قديم',
            'department_id' => $dept->id,
            'type' => PackageTypeEnum::SESSIONS->value,
            'price' => 4000,
            'validity_days' => 180,
            'is_active' => true,
        ]);

        PackageItem::create([
            'package_id' => $package->id,
            'item_type' => 'service',
            'service_id' => $service->id,
            'quantity' => 8,
            'unit' => 'session',
        ]);

        $patient = Patient::create([
            'name' => 'مريض عرض قديم',
            'phone' => '01011' . rand(100000, 999999),
        ]);

        $invoicesBefore = Invoice::count();
        $transactionsBefore = Transaction::count();
        $consumptionsBefore = PatientPackageConsumption::count();

        $pkgService = app(PatientPackageService::class);
        $res = $pkgService->importLegacy(new Request([
            'patient_id' => $patient->id,
            'package_id' => $package->id,
            'total_price' => 4000,
            'paid_amount' => 2000,
            'consumed_quantity' => 5,
            'remaining_quantity' => 3,
            'start_date' => '2026-11-01',
        ]));

        $this->assertEquals(201, $res->getStatusCode());
        $data = $res->getData(true)['data'];
        $this->assertEquals(8.0, $data['total_quantity']);
        $this->assertEquals(5.0, $data['consumed_quantity']);
        $this->assertEquals(3.0, $data['remaining_quantity']);

        // لا توجد فواتير أو حركات خزنة أو استهلاكات قديمة
        $this->assertEquals($invoicesBefore, Invoice::count());
        $this->assertEquals($transactionsBefore, Transaction::count());
        $this->assertEquals($consumptionsBefore, PatientPackageConsumption::count());

        $patientPkg = PatientPackage::with('balances')->find($data['id']);
        $this->assertNull($patientPkg->invoice_id);
        $this->assertEquals(4000.0, (float) $patientPkg->total_price);
        $this->assertEquals(2000.0, (float) $patientPkg->paid_amount);
        $this->assertEquals(2000.0, (float) $patientPkg->remaining_amount);

        $balance = $patientPkg->balances->first();
        $this->assertEquals(8.0, (float) $balance->total_quantity);
        $this->assertEquals(5.0, (float) $balance->consumed_quantity);
        $this->assertEquals(3.0, (float) $balance->remaining_quantity);

        // سداد المتبقي (2000) في شفت اليوم ثم استهلاك جلسة واحدة جديدة للدكتور
        Shift::create([
            'user_id' => $user->id,
            'status' => ShiftStatusEnum::OPEN->value,
            'initial_balance' => 0,
            'start_time' => now(),
        ]);

        $payRes = $pkgService->payDebt($patientPkg->id, new Request([
            'amount' => 2000,
            'payment_method' => PaymentMethodEnum::CASH->value,
        ]));
        $this->assertEquals(200, $payRes->getStatusCode());
        $this->assertEquals(0.0, (float) $patientPkg->fresh()->remaining_amount);

        $consumeRes = $pkgService->consume(new Request([
            'patient_package_balance_id' => $balance->id,
            'doctor_id' => $doctor->id,
            'quantity' => 1,
        ]));
        $this->assertEquals(200, $consumeRes->getStatusCode());
        $this->assertEquals(2.0, (float) $balance->fresh()->remaining_quantity);
    }
}
