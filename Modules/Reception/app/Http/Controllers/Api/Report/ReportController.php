<?php

namespace Modules\Reception\Http\Controllers\Api\Report;

use App\Http\Controllers\Controller;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Modules\Reception\Http\Requests\Report\DateRangeReportRequest;
use Modules\Reception\Http\Requests\Report\PackageSubscriptionsReportRequest;
use Modules\Reception\Http\Requests\Report\ShiftSafeReportRequest;
use Modules\Reception\Http\Requests\Report\ShiftsReportRequest;
use Modules\Reception\Services\Report\DashboardHomeReportService;
use Modules\Reception\Services\Report\DepartmentReportService;
use Modules\Reception\Services\Report\DeviceReportService;
use Modules\Reception\Services\Report\DoctorReportService;
use Modules\Reception\Services\Report\ExpensePayrollReportService;
use Modules\Reception\Services\Report\FinancialReportService;
use Modules\Reception\Services\Report\PackageSubscriptionsReportService;
use Modules\Reception\Services\Report\ShiftSafeReportService;
use Modules\Reception\Services\Report\ShiftsReportService;

class ReportController extends Controller implements HasMiddleware
{
    public function __construct(
        protected ShiftSafeReportService $shiftSafeService,
        protected DepartmentReportService $departmentService,
        protected DoctorReportService $doctorService,
        protected DeviceReportService $deviceService,
        protected ExpensePayrollReportService $expensePayrollService,
        protected FinancialReportService $financialService,
        protected DashboardHomeReportService $dashboardHomeService,
        protected ShiftsReportService $shiftsReportService,
        protected PackageSubscriptionsReportService $packageSubscriptionsService,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:read reports|manage shifts', only: ['dailySafe', 'shiftSafe', 'shiftsReport']),
            new Middleware('permission:read reports', only: [
                'homeSummary',
                'financialSummary',
                'departments',
                'doctors',
                'devices',
                'singleDevice',
                'expensesAndSalaries',
                'transactionsLedger',
                'packageSubscriptions',
            ]),
        ];
    }

    /**
     * 0. تقرير لوحة تحكم الصفحة الرئيسية (Home Dashboard)
     * GET /api/v1/reports/home-summary
     */
    public function homeSummary(DateRangeReportRequest $request)
    {
        return $this->dashboardHomeService->getHomeSummary($request);
    }

    /**
     * 1. تقرير الخزنة اليومية للموظف / الشفت
     * GET /api/v1/reports/daily-safe
     */
    public function dailySafe(ShiftSafeReportRequest $request)
    {
        return $this->shiftSafeService->getDailySafeReport($request);
    }

    /**
     * تقرير الخزنة لشفت محدد بالمعرف
     * GET /api/v1/reports/shifts/{id}/safe
     */
    public function shiftSafe($id, ShiftSafeReportRequest $request)
    {
        $request->merge(['shift_id' => $id]);
        return $this->shiftSafeService->getDailySafeReport($request);
    }

    /**
     * تقرير الشفتات (نتائج كل شفت لوحده باليوم أو الشفتين معاً)
     * GET /api/v1/reports/shifts
     */
    public function shiftsReport(ShiftsReportRequest $request)
    {
        return $this->shiftsReportService->getShiftsReport($request);
    }

    /**
     * 2. التقرير المالي الشامل والأرباح والخسائر للمركز (P&L & Cash Flow)
     * GET /api/v1/reports/financial-summary
     */
    public function financialSummary(DateRangeReportRequest $request)
    {
        return $this->financialService->getFinancialSummary($request);
    }

    /**
     * 3. تقرير الأقسام الشامل وأعلى 3 أطباء في كل قسم
     * GET /api/v1/reports/departments
     */
    public function departments(DateRangeReportRequest $request)
    {
        return $this->departmentService->getDepartmentsReport($request);
    }

    /**
     * 4. تقرير الأطباء المفصل (كشوفات، خدمات، جلسات، دخل المركز، عمولات، وصافي المركز)
     * GET /api/v1/reports/doctors
     */
    public function doctors(DateRangeReportRequest $request)
    {
        return $this->doctorService->getDoctorsReport($request);
    }

    /**
     * 5. تقرير الأجهزة والمستهلكات والربحية (كميات المستهلكات، تكلفة المواد، دخل الجهاز، وصافي أرباحه)
     * GET /api/v1/reports/devices
     */
    public function devices(DateRangeReportRequest $request)
    {
        return $this->deviceService->getDevicesReport($request);
    }

    /**
     * تقرير تفصيلي لجهاز محدد بالمعرف
     * GET /api/v1/reports/devices/{id}
     */
    public function singleDevice($id, DateRangeReportRequest $request)
    {
        $request->merge(['device_id' => $id]);
        return $this->deviceService->getDevicesReport($request);
    }

    /**
     * 6. تقرير المصروفات والمرتبات التفصيلي (صرفنا كام ودفعنا مرتبات كام بكل تصنيفاتها)
     * GET /api/v1/reports/expenses-salaries
     */
    public function expensesAndSalaries(DateRangeReportRequest $request)
    {
        return $this->expensePayrollService->getExpensesAndSalariesReport($request);
    }

    /**
     * 7. سجل الحركات المالية التفصيلي (كل حركة مالية بالتفصيل)
     * GET /api/v1/reports/transactions-ledger
     */
    public function transactionsLedger(DateRangeReportRequest $request)
    {
        return $this->financialService->getTransactionsLedger($request);
    }

    /**
     * 8. تقرير المشتركين في العروض والباقات
     * GET /api/v1/reports/package-subscriptions
     */
    public function packageSubscriptions(PackageSubscriptionsReportRequest $request)
    {
        return $this->packageSubscriptionsService->getReport($request);
    }
}
