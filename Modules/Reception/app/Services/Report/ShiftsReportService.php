<?php

namespace Modules\Reception\Services\Report;

use App\Support\API;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\HR\Models\Expense;
use Modules\Reception\Enums\PaymentMethodEnum;
use Modules\Reception\Enums\ShiftStatusEnum;
use Modules\Reception\Enums\TransactionTypeEnum;
use Modules\Reception\Models\Invoice;
use Modules\Reception\Models\Shift;
use Modules\Reception\Models\Transaction;
use Modules\Reception\Services\Shift\ShiftService;
use Modules\Setup\Enums\ServiceTypeEnum;
use Modules\Setup\Models\Setting;

class ShiftsReportService
{
    /**
     * تقرير الشفتات: عرض نتائج كل شفت لوحده باليوم أو الشفتين معاً
     */
    public function getShiftsReport($request)
    {
        Cache::remember('shifts:auto_close_global', 60, fn () => app(ShiftService::class)->autoCloseExpiredShifts());

        $date        = $request->input('date');
        $startDate   = $request->input('start_date');
        $endDate     = $request->input('end_date');
        $shiftNumber = (string) ($request->input('shift_number') ?? 'all');
        $userId      = $request->input('user_id');

        $schedule = $this->getShiftScheduleSettings();

        $shiftsQuery = Shift::with(['user']);

        if ($userId) {
            $shiftsQuery->where('user_id', $userId);
        }

        if ($startDate && $endDate) {
            $shiftsQuery->whereBetween('start_time', [
                Carbon::parse($startDate)->startOfDay(),
                Carbon::parse($endDate)->endOfDay(),
            ]);
        } else {
            $targetDate = $date ? Carbon::parse($date) : Carbon::today();
            $shiftsQuery->whereDate('start_time', $targetDate);
        }

        $allShifts = $shiftsQuery->orderBy('start_time', 'asc')->get();

        // تصنيف الشفتات إلى شفت أول وشفت ثاني بناءً على إعدادات جدول settings
        $shift1Shifts = $allShifts->filter(fn($s) => $this->classifyShiftNumber($s, $schedule) === 1)->values();
        $shift2Shifts = $allShifts->filter(fn($s) => $this->classifyShiftNumber($s, $schedule) === 2)->values();

        $selectedShifts = match ($shiftNumber) {
            '1'     => $shift1Shifts,
            '2'     => $shift2Shifts,
            default => $allShifts,
        };

        $allShiftIds  = $selectedShifts->pluck('id')->toArray();
        $invoices     = $allShiftIds ? Invoice::with(['items.service'])->whereIn('shift_id', $allShiftIds)->get() : collect();
        $transactions = $allShiftIds ? Transaction::whereIn('shift_id', $allShiftIds)->get() : collect();
        $expenses     = $allShiftIds ? Expense::whereIn('shift_id', $allShiftIds)->get() : collect();

        $combinedSummary = $this->buildGroupSummary($selectedShifts, $invoices, $transactions, $expenses);

        $data = [
            'report_title'   => 'تقرير الشفتات (الأول والثاني)',
            'report_date'    => Carbon::now()->format('Y-m-d H:i:s'),
            'filters'        => [
                'date'         => (!$startDate && !$endDate) ? ($date ? Carbon::parse($date)->format('Y-m-d') : Carbon::today()->format('Y-m-d')) : null,
                'start_date'   => $startDate ? Carbon::parse($startDate)->format('Y-m-d') : null,
                'end_date'     => $endDate ? Carbon::parse($endDate)->format('Y-m-d') : null,
                'shift_number' => $shiftNumber,
                'user_id'      => $userId ? (int) $userId : null,
            ],
            'shift_schedule' => $schedule,
            'combined_summary' => $combinedSummary,
        ];

        if ($shiftNumber === 'all' || $shiftNumber === '1') {
            $s1Ids = $shift1Shifts->pluck('id')->toArray();
            $data['shift_1'] = array_merge(
                [
                    'label'    => 'الشفت الأول',
                    'schedule' => ['start' => $schedule['shift_1_start'], 'end' => $schedule['shift_1_end']],
                ],
                $this->buildGroupSummary(
                    $shift1Shifts,
                    $invoices->whereIn('shift_id', $s1Ids),
                    $transactions->whereIn('shift_id', $s1Ids),
                    $expenses->whereIn('shift_id', $s1Ids)
                ),
                ['shifts' => $this->formatShiftsList($shift1Shifts, $transactions, $expenses)]
            );
        }

        if ($shiftNumber === 'all' || $shiftNumber === '2') {
            $s2Ids = $shift2Shifts->pluck('id')->toArray();
            $data['shift_2'] = array_merge(
                [
                    'label'    => 'الشفت الثاني',
                    'schedule' => ['start' => $schedule['shift_2_start'], 'end' => $schedule['shift_2_end']],
                ],
                $this->buildGroupSummary(
                    $shift2Shifts,
                    $invoices->whereIn('shift_id', $s2Ids),
                    $transactions->whereIn('shift_id', $s2Ids),
                    $expenses->whereIn('shift_id', $s2Ids)
                ),
                ['shifts' => $this->formatShiftsList($shift2Shifts, $transactions, $expenses)]
            );
        }

        return API::newInstance()
            ->isOk('تم توليد تقرير الشفتات بنجاح')
            ->setData($data)
            ->build();
    }

    private function getShiftScheduleSettings(): array
    {
        $settings = Setting::whereIn('key', [
            'shift_1_start',
            'shift_1_end',
            'shift_2_start',
            'shift_2_end',
        ])->pluck('value', 'key');

        return [
            'shift_1_start' => $settings['shift_1_start'] ?? '09:00',
            'shift_1_end'   => $settings['shift_1_end'] ?? '16:00',
            'shift_2_start' => $settings['shift_2_start'] ?? '16:00',
            'shift_2_end'   => $settings['shift_2_end'] ?? '00:00',
        ];
    }

    private function classifyShiftNumber(Shift $shift, array $schedule): int
    {
        $startTime = Carbon::parse($shift->start_time);
        $shift2Start = $startTime->copy()->startOfDay()->setTimeFromTimeString($schedule['shift_2_start']);

        return $startTime->greaterThanOrEqualTo($shift2Start) ? 2 : 1;
    }

    private function buildGroupSummary(
        Collection $shifts,
        Collection $invoices,
        Collection $transactions,
        Collection $expenses
    ): array {
        $totalInitialBalance = (float) $shifts->sum('initial_balance');
        $totalFinalBalance   = (float) $shifts->sum('final_balance');

        $cashInflows      = (float) $transactions->where('payment_method', PaymentMethodEnum::CASH)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
        $visaInflows      = (float) $transactions->where('payment_method', PaymentMethodEnum::VISA)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
        $walletInflows    = (float) $transactions->where('payment_method', PaymentMethodEnum::WALLET)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
        $insuranceInflows = (float) $transactions->where('payment_method', PaymentMethodEnum::INSURANCE)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
        $totalRevenue     = $cashInflows + $visaInflows + $walletInflows + $insuranceInflows;

        $cashExpenses    = (float) $expenses->filter(fn($e) => $e->payment_method === PaymentMethodEnum::CASH || $e->payment_method === null)->sum('amount');
        $nonCashExpenses = (float) $expenses->filter(fn($e) => $e->payment_method !== null && $e->payment_method !== PaymentMethodEnum::CASH)->sum('amount');
        $cashRefunds     = (float) $transactions->where('payment_method', PaymentMethodEnum::CASH)->where('type', TransactionTypeEnum::REFUND)->sum('amount');
        $nonCashRefunds  = (float) $transactions->where('payment_method', '!=', PaymentMethodEnum::CASH)->where('type', TransactionTypeEnum::REFUND)->sum('amount');
        $totalCashOut    = $cashExpenses + $cashRefunds;

        $expectedCash   = ($totalInitialBalance + $cashInflows) - $totalCashOut;
        $hasClosed      = $shifts->contains(fn($s) => $s->status === ShiftStatusEnum::CLOSED && $s->final_balance !== null);
        $totalDiff      = $hasClosed ? round($totalFinalBalance - $expectedCash, 2) : 0.00;

        $consultationsCount = 0;
        $servicesCount      = 0;
        $devicesCount       = 0;
        $directSalesCount   = 0;

        foreach ($invoices as $inv) {
            if (in_array($inv->status->value ?? $inv->status, [\Modules\Reception\Enums\InvoiceStatusEnum::CANCELLED->value, \Modules\Reception\Enums\InvoiceStatusEnum::REFUNDED->value])) {
                continue;
            }
            foreach ($inv->items as $item) {
                $netQty = max(0, (int) $item->quantity - (int) ($item->returned_qty ?? 0));
                if ($netQty <= 0) {
                    continue;
                }
                if ($item->item_type === 'product') {
                    $directSalesCount += $netQty;
                } elseif ($item->service) {
                    if ($item->service->type === ServiceTypeEnum::CONSULTATION) {
                        $consultationsCount += $netQty;
                    } elseif ($item->service->type === ServiceTypeEnum::DEVICE) {
                        $devicesCount += $netQty;
                    } else {
                        $servicesCount += $netQty;
                    }
                }
            }
        }

        return [
            'shifts_count'     => $shifts->count(),
            'treasury_summary' => [
                'opening_balance'         => round($totalInitialBalance, 2),
                'cash_collected'          => round($cashInflows, 2),
                'visa_collected'          => round($visaInflows, 2),
                'wallet_collected'        => round($walletInflows, 2),
                'insurance_collected'     => round($insuranceInflows, 2),
                'total_collected_revenue' => round($totalRevenue, 2),
                'cash_expenses_paid'      => round($cashExpenses, 2),
                'non_cash_expenses'       => round($nonCashExpenses, 2),
                'cash_refunds_paid'       => round($cashRefunds, 2),
                'non_cash_refunds'        => round($nonCashRefunds, 2),
                'total_cash_outflows'     => round($totalCashOut, 2),
                'expected_drawer_balance' => round($expectedCash, 2),
                'actual_drawer_balance'   => round($totalFinalBalance, 2),
                'difference'              => round($totalDiff, 2),
                'difference_status'       => $totalDiff == 0 ? 'balanced' : ($totalDiff > 0 ? 'surplus' : 'shortage'),
            ],
            'operations_breakdown' => [
                'total_invoices_issued' => $invoices->count(),
                'consultations_count'   => $consultationsCount,
                'services_count'        => $servicesCount,
                'devices_count'         => $devicesCount,
                'direct_sales_count'    => $directSalesCount,
                'unique_patients_count' => $invoices->pluck('patient_id')->filter()->unique()->count(),
                'expenses_count'        => $expenses->count(),
                'refunds_count'         => $transactions->where('type', TransactionTypeEnum::REFUND)->count(),
            ],
            'attendance_summary' => [
                'late_shifts_count'      => $shifts->where('is_late', true)->count(),
                'total_late_minutes'     => (int) $shifts->sum('late_minutes'),
                'total_overtime_minutes' => (int) $shifts->sum('overtime_minutes'),
            ],
        ];
    }

    private function formatShiftsList(Collection $shifts, Collection $transactions, Collection $expenses): array
    {
        return $shifts->map(function ($s) use ($transactions, $expenses) {
            $sTrx = $transactions->where('shift_id', $s->id);
            $sExp = $expenses->where('shift_id', $s->id);

            $sCashIn  = (float) $sTrx->where('payment_method', PaymentMethodEnum::CASH)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
            $sVisaIn  = (float) $sTrx->where('payment_method', PaymentMethodEnum::VISA)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
            $sWallet  = (float) $sTrx->where('payment_method', PaymentMethodEnum::WALLET)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
            $sInsur   = (float) $sTrx->where('payment_method', PaymentMethodEnum::INSURANCE)->where('type', TransactionTypeEnum::INCOME)->sum('amount');
            $sCashExp = (float) $sExp->filter(fn($e) => $e->payment_method === PaymentMethodEnum::CASH || $e->payment_method === null)->sum('amount');
            $sCashRef = (float) $sTrx->where('payment_method', PaymentMethodEnum::CASH)->where('type', TransactionTypeEnum::REFUND)->sum('amount');

            $sExpected = ((float) $s->initial_balance + $sCashIn) - ($sCashExp + $sCashRef);
            $sActual   = (float) $s->final_balance;
            $sDiff     = ($s->status === ShiftStatusEnum::CLOSED) ? round($sActual - $sExpected, 2) : 0.00;

            return [
                'shift_id'           => $s->id,
                'employee_id'        => $s->user_id,
                'employee_name'      => $s->user?->name ?? 'غير معروف',
                'status'             => $s->status?->value ?? 'closed',
                'start_time'         => $s->start_time?->format('Y-m-d H:i:s'),
                'end_time'           => $s->end_time?->format('Y-m-d H:i:s'),
                'is_late'            => (bool) $s->is_late,
                'late_minutes'       => (int) $s->late_minutes,
                'overtime_minutes'   => (int) $s->overtime_minutes,
                'initial_balance'    => (float) $s->initial_balance,
                'cash_collected'     => $sCashIn,
                'visa_collected'     => $sVisaIn,
                'wallet_collected'   => $sWallet,
                'insurance_collected'=> $sInsur,
                'total_revenue'      => $sCashIn + $sVisaIn + $sWallet + $sInsur,
                'cash_expenses_paid' => $sCashExp,
                'cash_refunds_paid'  => $sCashRef,
                'expected_cash'      => round($sExpected, 2),
                'actual_cash'        => $sActual,
                'difference'         => $sDiff,
            ];
        })->values()->all();
    }
}
