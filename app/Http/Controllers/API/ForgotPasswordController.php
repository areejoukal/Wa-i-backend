<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class ForgotPasswordController extends Controller
{

    // Send password reset link via email , Generates a secure token, stores it in database, and sends HTML email
    public function sendResetLink(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $email = $request->email;

        // استجابة موحدة دائما حتى لا يكشف المسار وجود البريد من عدمه،
        // ولا يرجع رابط إعادة التعيين في الاستجابة في أي حالة.
        $uniformResponse = response()->json([
            'success' => true,
            'message' => 'إذا كان البريد مسجلا لدينا، فسيصلك رابط إعادة تعيين كلمة المرور'
        ]);

        $user = User::where('email', $email)->first();

        if (!$user) {
            return $uniformResponse;
        }

        $token = Str::random(60);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => hash('sha256', $token),
                'created_at' => Carbon::now()
            ]
        );

        $resetLink = env('APP_URL') . "/reset-password.html?token={$token}&email={$email}";

        try {
            Mail::send([], [], function ($message) use ($email, $resetLink) {
                $message->to($email)
                        ->subject('إعادة تعيين كلمة المرور - وعي')
                        ->html("
                            <html>
                            <head>
                                <style>
                                    body { font-family: Arial, sans-serif; line-height: 1.6; }
                                    .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                                    .btn { 
                                        background-color: #2C4A4A; 
                                        color: white; 
                                        padding: 12px 24px; 
                                        text-decoration: none; 
                                        border-radius: 5px; 
                                        display: inline-block; 
                                        margin: 20px 0;
                                    }
                                    .footer { font-size: 12px; color: #888; margin-top: 30px; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h2 style='color: #2C4A4A;'>وعي</h2>
                                    <h3>إعادة تعيين كلمة المرور</h3>
                                    <p>مرحباً بك،</p>
                                    <p>لقد تلقينا طلباً لإعادة تعيين كلمة المرور لحسابك في تطبيق <strong>وعي</strong>.</p>
                                    <p>انقر على الزر أدناه لإعادة تعيين كلمة المرور:</p>
                                    <a href='{$resetLink}' class='btn'>إعادة تعيين كلمة المرور</a>
                                    <p>إذا لم تطلب هذا، يرجى تجاهل هذا البريد الإلكتروني.</p>
                                    <p><strong>ملاحظة:</strong> هذا الرابط صالح لمدة 60 دقيقة فقط.</p>
                                    <p>أو انسخ هذا الرابط: <br>{$resetLink}</p>
                                    <div class='footer'>
                                        <p>© 2026 وعي - جميع الحقوق محفوظة</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                        ");
            });
            
            return $uniformResponse;

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            // يسجل فشل البريد داخليا فقط، وتبقى الاستجابة موحدة
            // دون أي رابط أو تفاصيل.
            \Illuminate\Support\Facades\Log::error('Password reset mail error: ' . $e->getMessage());

            return $uniformResponse;
        }
    }

    // Reset user password using valid token, Validates token, checks expiration (60 minutes), updates password
    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'token' => 'required|string'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (!$resetRecord || !hash_equals($resetRecord->token, hash('sha256', $request->token))) {
            return response()->json([
                'success' => false,
                'message' => 'الرابط غير صالح'
            ], 400);
        }

        $createdAt = Carbon::parse($resetRecord->created_at);
        if ($createdAt->diffInMinutes(now()) > 60) {
            return response()->json([
                'success' => false,
                'message' => 'الرابط منتهي الصلاحية. يرجى طلب رابط جديد'
            ], 400);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'الرابط غير صالح'
            ], 400);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        // إلغاء كل الجلسات بعد إعادة التعيين
        $user->tokens()->delete();
        app(\App\Services\RememberTokenService::class)->revoke($user);

        return response()->json([
            'success' => true,
            'message' => 'تم إعادة تعيين كلمة المرور بنجاح. يمكنك الآن تسجيل الدخول'
        ]);
    }
}