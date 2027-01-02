<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Reception\Services\Shift\ShiftService;
use Symfony\Component\HttpFoundation\Response;

class CheckExpiredShiftMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $shiftService = app(ShiftService::class);

        if (auth('api')->check()) {
            $userId = auth('api')->id();
            $closedCount = $shiftService->autoCloseExpiredShifts($userId);

            if ($closedCount > 0) {
                try {
                    auth('api')->logout();
                } catch (\Throwable $e) {
                    // Ignore if token cannot be invalidated (e.g. stateless test actingAs)
                }

                return response()->json([
                    'status' => 401,
                    'message' => 'انتهى وقت الشفت الرسمي وتم إغلاقه تلقائياً، يرجى تسجيل الدخول وفتح شفت جديد.',
                    'errors' => null,
                    'data' => null,
                ], 401);
            }
        }

        // إغلاق الشفتات المنتهية لباقي الموظفين بدون كرون جوب (بحد أقصى مرة كل دقيقة)
        Cache::remember('shifts:auto_close_global', 60, fn () => $shiftService->autoCloseExpiredShifts());

        return $next($request);
    }
}
