<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * يدير توكن "تذكرني": النص الصريح يرجع للعميل مرة واحدة،
 * ولا يحفظ في قاعدة البيانات إلا hashه مع تاريخ انتهاء.
 */
class RememberTokenService
{
    public const LIFETIME_DAYS = 30;

    /** يصدر توكنا جديدا ويرجع النص الصريح (يحفظ الـ hash فقط). */
    public function issue(User $user): string
    {
        $plainToken = Str::random(60);

        $user->forceFill([
            'remember_token' => hash('sha256', $plainToken),
            'remember_token_expires_at' => now()->addDays(self::LIFETIME_DAYS),
        ])->save();

        return $plainToken;
    }

    /**
     * يتحقق من توكن قادم من العميل ويدوّره عند النجاح:
     * يبطل التوكن المستخدم فورا ويرجع [المستخدم، التوكن الجديد الصريح]
     * أو null عند الفشل أو الانتهاء.
     */
    public function consume(?string $plainToken): ?array
    {
        if (!$plainToken) {
            return null;
        }

        $user = User::where('remember_token', hash('sha256', $plainToken))->first();

        if (!$user) {
            return null;
        }

        if (!$user->remember_token_expires_at || $user->remember_token_expires_at->isPast()) {
            $this->revoke($user);
            return null;
        }

        return [$user, $this->issue($user)];
    }

    /** يلغي توكن "تذكرني" الحالي للمستخدم. */
    public function revoke(User $user): void
    {
        if ($user->remember_token !== null || $user->remember_token_expires_at !== null) {
            $user->forceFill([
                'remember_token' => null,
                'remember_token_expires_at' => null,
            ])->save();
        }
    }
}
