<?php

namespace Modules\Reception\Tests\Unit;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Modules\Reception\Services\Report\FinancialReportService;
use Tests\TestCase;

class FinancialReportServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_financial_summary_single_day_has_exact_days_count_refunds_and_categories(): void
    {
        $service = app(FinancialReportService::class);
        $request = new Request([
            'start_date' => '2027-01-01',
            'end_date'   => '2027-01-01',
        ]);

        $response = $service->getFinancialSummary($request)->getData(true);

        $this->assertEquals(200, $response['status']);
        $data = $response['data'];

        // 1. days_count must be integer 1 for same start_date and end_date
        $this->assertSame(1, $data['period']['days_count']);

        // 2. refunds_deducted must reflect refunded_amount on period invoices (1650)
        $revenues = $data['income_statement']['revenues'];
        $this->assertEquals(29475.0, $revenues['net_invoiced']);
        $this->assertEquals(1650.0, $revenues['refunds_deducted']);
        $this->assertEquals(27825.0, $revenues['net_realized_revenue']);

        // 3. by_category sum must equal net_realized_revenue (27825)
        $byCat = $revenues['by_category'];
        $catSum = $byCat['consultations']['revenue']
            + $byCat['services']['revenue']
            + $byCat['devices']['revenue']
            + $byCat['direct_sales']['revenue']
            + $byCat['packages']['revenue']
            + $byCat['package_debt_payments']['revenue'];

        $this->assertEquals(27825.0, round($catSum, 2));
        $this->assertEquals(27825.0, $data['operational_kpis']['average_revenue_per_day']);
    }
}
