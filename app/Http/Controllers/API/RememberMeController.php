<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\RememberTokenService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RememberMeController extends Controller
{
    //Auto-login user using remember_token (hashed at rest, rotated on every use)
    public function autoLogin(Request $request, RememberTokenService $rememberTokens)
    {
        $token = $request->remember_token ??
                $request->header('X-Remember-Token') ??
                $request->cookie('remember_token');

        $consumed = $rememberTokens->consume($token);

        if ($consumed) {
            [$user, $newRememberToken] = $consumed;

            if (!$user->is_active) {
                $rememberTokens->revoke($user);
                return response()->json([
                    'success' => false,
                    'message' => 'الحساب غير نشط'
                ], 403);
            }

            Auth::login($user);

            // لا تحذف جلسات Sanctum الأخرى؛ يصدر توكن جديد فقط
            $newToken = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل الدخول التلقائي',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'profile_image' => $user->profile_image ? Storage::url($user->profile_image) : null,
                ],
                'token' => $newToken,
                // التوكن المدوّر: على العميل حفظه بدل القديم الذي أبطل
                'remember_token' => $newRememberToken
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'لم يتم العثور على جلسة سابقة'
        ], 401);
    }
}
