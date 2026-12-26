<?php

namespace Modules\Reception\Services\Report;

use App\Support\API;
use Carbon\Carbon;
use Modules\Reception\Enums\PatientPackageStatusEnum;
use Modules\Reception\Models\PatientPackage;

class PackageSubscriptionsReportService
{
    /**
     * تقرير المشتركين في العروض والباقات
     */
    public function getReport($request)
    {
        $date          = $request->input('date');
        $startDate     = $request->input('start_date');
        $endDate       = $request->input('end_date');
        $packageId     = $request->input('package_id');
        $departmentId  = $request->input('department_id');
        $patientId     = $request->input('patient_id');
        $status        = $request->input('status');
        $paymentStatus = $request->input('payment_status');
        $search        = $request->input('search');

        $query = PatientPackage::with([
            'patient',
            'package.department',
            'invoice',
            'balances.service',
            'balances.product',
            'creator',
        ]);

        if ($startDate && $endDate) {
            $query->whereBetween('start_date', [
                Carbon::parse($startDate)->toDateString(),
                Carbon::parse($endDate)->toDateString(),
            ]);
        } elseif ($date) {
            $query->whereDate('start_date', Carbon::parse($date)->toDateString());
        }

        if ($packageId) {
            $query->where('package_id', $packageId);
        }

        if ($departmentId) {
            $query->whereHas('package', fn($q) => $q->where('department_id', $departmentId));
        }

        if ($patientId) {
            $query->where('patient_id', $patientId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        if ($paymentStatus === 'paid') {
            $query->where('remaining_amount', '<=', 0);
        } elseif ($paymentStatus === 'unpaid') {
            $query->where('remaining_amount', '>', 0);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('patient', function ($pq) use ($search) {
                    $pq->where('name', 'like', "%{$search}%")
                       ->orWhere('phone', 'like', "%{$search}%");
                })->orWhereHas('package', function ($pkgQ) use ($search) {
                    $pkgQ->where('name', 'like', "%{$search}%");
                });
            });
        }

        $subscriptions = $query->orderBy('id', 'desc')->get();

        $totalValue     = (float) $subscriptions->sum('total_price');
        $totalPaid      = (float) $subscriptions->sum('paid_amount');
        $totalRemaining = (float) $subscriptions->sum('remaining_amount');

        $summary = [
            'total_subscriptions'   => $subscriptions->count(),
            'unique_patients_count' => $subscriptions->pluck('patient_id')->filter()->unique()->count(),
            'active_count'          => $subscriptions->where('status', PatientPackageStatusEnum::ACTIVE)->count(),
            'completed_count'       => $subscriptions->where('status', PatientPackageStatusEnum::COMPLETED)->count(),
            'expired_count'         => $subscriptions->where('status', PatientPackageStatusEnum::EXPIRED)->count(),
            'cancelled_count'       => $subscriptions->where('status', PatientPackageStatusEnum::CANCELLED)->count(),
            'fully_paid_count'      => $subscriptions->filter(fn($s) => (float) $s->remaining_amount <= 0)->count(),
            'with_remaining_count'  => $subscriptions->filter(fn($s) => (float) $s->remaining_amount > 0)->count(),
            'total_value'           => round($totalValue, 2),
            'total_paid'            => round($totalPaid, 2),
            'total_remaining'       => round($totalRemaining, 2),
            'collection_rate'       => $totalValue > 0 ? round(($totalPaid / $totalValue) * 100, 2) : 0.00,
        ];

        $packagesBreakdown = $subscriptions->groupBy('package_id')->map(function ($group) {
            $firstPkg = $group->first()->package;
            return [
                'package_id'        => $firstPkg?->id,
                'package_name'      => $firstPkg?->name ?? 'غير محدد',
                'department_name'   => $firstPkg?->department?->name,
                'subscribers_count' => $group->count(),
                'total_value'       => round((float) $group->sum('total_price'), 2),
                'total_paid'        => round((float) $group->sum('paid_amount'), 2),
                'total_remaining'   => round((float) $group->sum('remaining_amount'), 2),
            ];
        })->sortByDesc('subscribers_count')->values()->all();

        $formattedList = $subscriptions->map(function ($sub) {
            $totalQty     = (float) $sub->balances->sum('total_quantity');
            $consumedQty  = (float) $sub->balances->sum('consumed_quantity');
            $remainingQty = (float) $sub->balances->sum('remaining_quantity');

            return [
                'id'               => $sub->id,
                'patient_id'       => $sub->patient_id,
                'patient_name'     => $sub->patient?->name,
                'patient_phone'    => $sub->patient?->phone,
                'package_id'       => $sub->package_id,
                'package_name'     => $sub->package?->name,
                'department_name'  => $sub->package?->department?->name,
                'invoice_id'       => $sub->invoice_id,
                'invoice_number'   => $sub->invoice?->invoice_number,
                'total_price'      => (float) $sub->total_price,
                'paid_amount'      => (float) $sub->paid_amount,
                'remaining_amount' => (float) $sub->remaining_amount,
                'is_fully_paid'    => (float) $sub->remaining_amount <= 0,
                'status'           => $sub->status?->value ?? $sub->status,
                'status_label'     => $sub->status?->label() ?? null,
                'start_date'       => $sub->start_date?->format('Y-m-d'),
                'expires_at'       => $sub->expires_at?->format('Y-m-d'),
                'is_expired'       => $sub->expires_at ? $sub->expires_at->isPast() : false,
                'balances_summary' => [
                    'total_quantity'     => $totalQty,
                    'consumed_quantity'  => $consumedQty,
                    'remaining_quantity' => $remainingQty,
                ],
                'created_by'       => $sub->creator?->name,
                'created_at'       => $sub->created_at?->format('Y-m-d H:i'),
            ];
        })->values()->all();

        return API::newInstance()
            ->isOk('تم توليد تقرير المشتركين في العروض بنجاح')
            ->setData([
                'report_title'       => 'تقرير المشتركين في العروض والباقات',
                'report_date'        => Carbon::now()->format('Y-m-d H:i:s'),
                'summary'            => $summary,
                'packages_breakdown' => $packagesBreakdown,
                'subscriptions'      => $formattedList,
            ])
            ->build();
    }
}
