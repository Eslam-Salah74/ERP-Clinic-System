<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Modules\Setup\Models\Setting;

class AuthController extends Controller
{
    // 1. تسجيل الدخول
    public function login(Request $request)
    {
        $request->validate([
            'phone' => 'required|string',
            'password' => 'required|string'
        ]);

        if ($renewalError = $this->checkServerRenewal()) {
            return response()->json(['error' => $renewalError], 403);
        }

        $credentials = $request->only('phone', 'password');

        if (!$token = auth('api')->attempt($credentials)) {
            return response()->json(['error' => 'رقم الهاتف أو كلمة المرور غير صحيحة'], 401);
        }

        // إغلاق أي شفت منتهي الصلاحية للمستخدم عند تسجيل الدخول
        try {
            app(\Modules\Reception\Services\Shift\ShiftService::class)->autoCloseExpiredShifts(auth('api')->id());
        } catch (\Throwable $e) {
            // Silently ignore
        }

        // فحص وتحديث الإشعارات تلقائياً عند تسجيل الدخول بدون كرون جوب
        try {
            app(\Modules\Setup\Services\Notification\NotificationService::class)->checkAndSendNotifications();
        } catch (\Throwable $e) {
            // Silently ignore
        }

        return $this->respondWithToken($token);
    }

    // 2. جلب بيانات المستخدم الحالي
    public function me()
    {
        $user = auth('api')->user()->load(['role.permissions', 'shift']);
        $unsettledShift = \Modules\Reception\Models\Shift::where('user_id', $user->id)
            ->where('status', \Modules\Reception\Enums\ShiftStatusEnum::CLOSED->value)
            ->whereNull('final_balance')
            ->latest('id')
            ->first();

        return response()->json([
            'data' => $user, // بنجيب اليوزر مع الرول بتاعته وصلاحياته
            'unsettled_shift' => $unsettledShift ? new \Modules\Reception\Http\Resources\Shift\ShiftResource($unsettledShift) : null,
        ]);
    }

    // 3. تسجيل الخروج
    public function logout()
    {
        auth('api')->logout();
        return response()->json(['message' => 'تم تسجيل الخروج بنجاح']);
    }

    // تفعيل تجديد السيرفر بمجرد زيارة الرابط
    public function renewServer(Request $request)
    {
        $secret = config('server_renewal.secret');
        if ($secret && $request->query('secret') !== $secret) {
            return response()->json(['error' => 'غير مصرح بتنفيذ هذه العملية'], 403);
        }

        $cycle = $this->getCurrentRenewalCycle(Carbon::now());
        $now = Carbon::now()->format('Y-m-d H:i:s');

        Setting::updateOrCreate(
            ['key' => 'server_renewed_cycle'],
            [
                'value' => $cycle,
                'display_name' => 'آخر دورة تجديد للسيرفر',
                'type' => 'text',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'server_renewed_at'],
            [
                'value' => $now,
                'display_name' => 'تاريخ آخر تجديد للسيرفر',
                'type' => 'text',
            ]
        );

        return response()->json([
            'status' => 200,
            'message' => "تم تفعيل تجديد السيرفر بنجاح للدورة الحالية ({$cycle}).",
            'cycle' => $cycle,
            'renewed_at' => $now,
        ]);
    }

    protected function checkServerRenewal(): ?string
    {
        if (!config('server_renewal.enabled', true)) {
            return null;
        }

        $now = Carbon::now();
        $renewalDay = max(1, min(28, (int) config('server_renewal.renewal_day', 5)));

        // قبل يوم التجديد في أول شهر (أو لو الدورة الحالية هي الشهر الماضي)، نتحقق من الدورة المستحقة
        $dueCycle = $this->getCurrentRenewalCycle($now);

        // إذا كنا قبل يوم التجديد من الشهر الحالي، فلا نمنع الدخول إلا إذا لم يتم تجديد دورة الشهر الماضي (اختياري)
        // لكن المطلوب: يوم 5 من كل شهر (وما بعده حتى الدفع) يظهر أن الموعد منتهي
        if ($now->day < $renewalDay) {
            return null;
        }

        $renewedCycle = Setting::where('key', 'server_renewed_cycle')->value('value');

        if ($renewedCycle !== $dueCycle) {
            return config(
                'server_renewal.expired_message',
                'موعد تجديد السيرفر منتهي، يرجى سداد قيمة التجديد لتتمكن من تسجيل الدخول.'
            );
        }

        return null;
    }

    protected function getCurrentRenewalCycle(Carbon $date): string
    {
        $renewalDay = max(1, min(28, (int) config('server_renewal.renewal_day', 5)));

        if ($date->day < $renewalDay) {
            return $date->copy()->subMonthNoOverflow()->format('Y-m');
        }

        return $date->format('Y-m');
    }

    // دالة مساعدة لتنسيق التوكن
    protected function respondWithToken($token)
    {
        $ttl = auth('api')->factory()->getTTL();
        $user = auth('api')->user()->load(['role.permissions', 'shift']);
        $unsettledShift = \Modules\Reception\Models\Shift::where('user_id', $user->id)
            ->where('status', \Modules\Reception\Enums\ShiftStatusEnum::CLOSED->value)
            ->whereNull('final_balance')
            ->latest('id')
            ->first();

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $ttl ? $ttl * 60 : null,
            'user' => $user,
            'unsettled_shift' => $unsettledShift ? new \Modules\Reception\Http\Resources\Shift\ShiftResource($unsettledShift) : null,
        ]);
    }
}
