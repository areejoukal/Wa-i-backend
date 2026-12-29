<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Password;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;  
use Illuminate\Support\Str;  
use Illuminate\Support\Facades\Mail;

use Illuminate\Support\Facades\DB;
use App\Services\RememberTokenService;



class AuthController extends Controller
{
    /**
     * Register a new user account
     * 
     * Validates input data, creates user account, uploads profile image if provided,
     * triggers email verification event, and returns authentication token
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
  public function register(Request $request)
{
    try {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'خطأ في التحقق من البيانات',
                'errors' => $validator->errors()
            ], 422);
        }

        $imagePath = null;
        if ($request->hasFile('profile_image')) {
            $image = $request->file('profile_image');
            $imageName = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            
            $path = Storage::disk('public')->put('profile_images/' . $imageName, file_get_contents($image));
            
            if ($path) {
                $imagePath = $imageName;
                Log::info('الصورة حفظت بنجاح: ' . $imageName);
            } else {
                Log::error('فشل حفظ الصورة: ' . $imageName);
            }
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'profile_image' => $imagePath,
            'is_active' => true,
        ]);

        $this->sendVerificationEmail($user);

        // لا يصدر أي توكن قبل تفعيل البريد؛ يبقى الحقل موجودا
        // بقيمة null حفاظا على شكل الاستجابة الذي يعرفه الفرونت.
        return response()->json([
            'success' => true,
            'message' => 'تم التسجيل بنجاح، يرجى تفعيل بريدك الإلكتروني',
            'token' => null,
            'user' => $user
        ], 201);

    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('خطأ في التسجيل: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ في التسجيل',
            'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}

    /**
     * Check if an email already exists in the system
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkEmail(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'exists' => false,
                    'message' => 'بريد إلكتروني غير صالح'
                ]);
            }

            $exists = User::where('email', $request->email)->exists();

            return response()->json([
                'exists' => $exists
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'exists' => false,
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Authenticate user with email and password
     * 
     * Validates credentials, checks email verification and account status,
     * handles remember me functionality, and returns authentication token
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'password' => 'required|string',
                'remember_me' => 'nullable|boolean'  
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::where('email', $request->email)->first();

            // رسالة موحدة للبريد غير المسجل وكلمة المرور الخاطئة
            // حتى لا يكشف المسار وجود الحساب.
            if (!$user || !Hash::check($request->password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'بيانات الدخول غير صحيحة'
                ], 401);
            }

            if (!$user->hasVerifiedEmail()) {
                return response()->json([
                    'success' => false,
                    'message' => 'يرجى تفعيل حسابك عبر البريد الإلكتروني',
                    'error_code' => 'EMAIL_NOT_VERIFIED'
                ], 403);
            }

            if (!$user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'الحساب غير نشط، يرجى التواصل مع الدعم'
                ], 403);
            }

            Auth::login($user);

            $token = $user->createToken('auth_token')->plainTextToken;

            if ($request->boolean('remember_me')) {
                // يحفظ hash التوكن فقط مع انتهاء 30 يوما،
                // ويرجع النص الصريح للعميل مرة واحدة.
                $rememberToken = app(RememberTokenService::class)->issue($user);
                
                return response()->json([
                    'success' => true,
                    'message' => 'تم تسجيل الدخول بنجاح مع تذكرني',
                    'token' => $token,
                    'remember_token' => $rememberToken,
                    'user' => $user
                ]);
            }

            app(RememberTokenService::class)->revoke($user);

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل الدخول بنجاح',
                'token' => $token,
                'user' => $user
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Login Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تسجيل الدخول',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Auto-login using remember_token for persistent sessions
     * 
     * Validates remember token, authenticates user automatically,
     * and issues a new access token
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function autoLogin(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'remember_token' => 'required|string'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            $rememberTokens = app(RememberTokenService::class);
            $consumed = $rememberTokens->consume($request->remember_token);

            if (!$consumed) {
                return response()->json([
                    'success' => false,
                    'message' => 'جلسة غير صالحة، يرجى تسجيل الدخول مرة أخرى'
                ], 401);
            }

            [$user, $newRememberToken] = $consumed;

            if (!$user->is_active) {
                $rememberTokens->revoke($user);
                return response()->json([
                    'success' => false,
                    'message' => 'الحساب غير نشط'
                ], 403);
            }

            Auth::login($user);

            $token = $user->createToken('auth_token')->plainTextToken;

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل الدخول التلقائي بنجاح',
                'token' => $token,
                'remember_token' => $newRememberToken,
                'user' => $user
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Auto Login Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تسجيل الدخول التلقائي',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Logout user by deleting current access token
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request)
    {
        try {
            $user = $request->user();
            $currentToken = $user->currentAccessToken();
            if ($currentToken && method_exists($currentToken, 'delete')) {
                $currentToken->delete();
            }
            app(RememberTokenService::class)->revoke($user);

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل الخروج بنجاح'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تسجيل الخروج',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get authenticated user data with profile image URL
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function user(Request $request)
    {
        try {
            /** @var \App\Models\User $user */
            $user = $request->user();
            
            $userData = $user->toArray();
            
            if ($user->profile_image) {
                $userData['profile_image_url'] = Storage::url('profile_images/' . $user->profile_image);
            } else {
                $userData['profile_image_url'] = null;
            }

            return response()->json([
                'success' => true,
                'data' => $userData
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب بيانات المستخدم',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Update user profile (name, email, profile image)
     * 
     * Validates input, handles image upload and deletion of old image
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProfile(Request $request)
{
    try {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
            'profile_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'خطأ في التحقق من البيانات',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $request->only(['name', 'email']);

        if ($request->hasFile('profile_image')) {
            // حذف الصورة القديمة إذا وجدت
            if ($user->profile_image) {
                Storage::disk('public')->delete('profile_images/' . $user->profile_image);
            }

            $image = $request->file('profile_image');
            $imageName = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
            
            // ✅ استخدام disk('public')
            $path = Storage::disk('public')->put('profile_images/' . $imageName, file_get_contents($image));
            
            if ($path) {
                $data['profile_image'] = $imageName;
                Log::info('تم حفظ الصورة: ' . $imageName);
            } else {
                Log::error('فشل حفظ الصورة: ' . $imageName);
                return response()->json([
                    'success' => false,
                    'message' => 'فشل حفظ الصورة'
                ], 500);
            }
        }

        $user->update($data);

        $userData = $user->fresh()->toArray();
        $userData['profile_image_url'] = $user->profile_image ? asset('storage/profile_images/' . $user->profile_image) : null;

        return response()->json([
            'success' => true,
            'message' => 'تم تحديث الملف الشخصي بنجاح',
            'data' => $userData
        ]);

    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('Update Profile Error: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ في تحديث الملف الشخصي',
            'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}

public function uploadProfileImage(Request $request)
{
    try {
        $user = Auth::user();

        $validator = Validator::make($request->all(), [
            'profile_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'خطأ في التحقق من البيانات',
                'errors' => $validator->errors()
            ], 422);
        }

        if ($user->profile_image) {
            Storage::disk('public')->delete('profile_images/' . $user->profile_image);
        }

        $image = $request->file('profile_image');
        $imageName = time() . '_' . uniqid() . '.' . $image->getClientOriginalExtension();
        
        Storage::disk('public')->put('profile_images/' . $imageName, file_get_contents($image));

        $user->profile_image = $imageName;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'تم رفع الصورة بنجاح',
            'data' => [
                'profile_image' => $imageName,
                'url' => asset('storage/profile_images/' . $imageName)
            ]
        ]);

    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('Upload Profile Image Error: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ في رفع الصورة',
            'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}

    
    /**
     * Change user password after verifying current password
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function changePassword(Request $request)
    {
        try {
            $user = Auth::user();

            $validator = Validator::make($request->all(), [
                'current_password' => 'required|string',
                'new_password' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            if (!Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'success' => false,
                    'message' => 'كلمة المرور الحالية غير صحيحة'
                ], 400);
            }

            $user->update([
                'password' => Hash::make($request->new_password)
            ]);

            // إلغاء جلسات Sanctum الأخرى وتوكن "تذكرني"،
            // مع بقاء جلسة الجهاز الحالي.
            $currentToken = $user->currentAccessToken();
            $currentTokenId = $currentToken instanceof \Laravel\Sanctum\PersonalAccessToken
                ? $currentToken->id
                : null;
            $user->tokens()
                ->when($currentTokenId, fn ($query) => $query->where('id', '!=', $currentTokenId))
                ->delete();
            app(RememberTokenService::class)->revoke($user);

            return response()->json([
                'success' => true,
                'message' => 'تم تغيير كلمة المرور بنجاح'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تغيير كلمة المرور',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

     /**
     * Send password reset link via email
     * 
     * Generates reset token, stores it in database, and sends email
     * with reset link to the user
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgotPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            // استجابة موحدة سواء وجد البريد أم لا وسواء نجح الإرسال أم فشل
            $uniformResponse = response()->json([
                'success' => true,
                'message' => 'إذا كان البريد مسجلا لدينا، فسيصلك رابط إعادة تعيين كلمة المرور'
            ]);

            $user = User::where('email', $request->email)->first();

            if (!$user) {
                return $uniformResponse;
            }

            $token = Str::random(60);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $request->email],
                [
                    'token' => hash('sha256', $token),
                    'created_at' => now()
                ]
            );

            $resetLink = env('APP_URL') . '/reset-password.html?token=' . $token . '&email=' . urlencode($user->email);
            Mail::send([], [], function ($message) use ($user, $resetLink) {
                $message->to($user->email)
                        ->subject('إعادة تعيين كلمة المرور - وعي')
                        ->html("
                            <!DOCTYPE html>
                            <html dir='rtl'>
                            <head>
                                <meta charset='UTF-8'>
                                <title>إعادة تعيين كلمة المرور</title>
                                <style>
                                    body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 20px; }
                                    .container { max-width: 500px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                                    .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block; }
                                    .footer { margin-top: 20px; color: #999; font-size: 12px; }
                                    .link-box { 
                                        background: #f5f5f5; 
                                        padding: 10px; 
                                        border-radius: 5px; 
                                        word-break: break-all; 
                                        font-size: 12px; 
                                        color: #666;
                                        margin: 10px 0;
                                    }
                                    .highlight {
                                        color: #2C4A4A;
                                        font-weight: bold;
                                    }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h2>مرحباً <span class='highlight'>{$user->name}</span>!</h2>
                                    <p>لقد تلقينا طلباً لإعادة تعيين كلمة المرور الخاصة بك.</p>
                                    <p style='text-align: center;'>
                                        <a href='{$resetLink}' class='btn'>إعادة تعيين كلمة المرور</a>
                                    </p>
                                    <p>إذا لم تقم بطلب إعادة تعيين كلمة المرور، يرجى تجاهل هذه الرسالة.</p>
                                    <p>ينتهي صلاحية هذا الرابط خلال 60 دقيقة.</p>
                                    <hr>
                                    <p style='font-size: 14px; color: #888;'>إذا كان الزر لا يعمل، انسخ الرابط التالي في المتصفح:</p>
                                    <div class='link-box'>{$resetLink}</div>
                                    <div class='footer'>
                                        <p>مع تحيات فريق وعي </p>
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
            Log::error('Forgot Password Error: ' . $e->getMessage());
            return $uniformResponse ?? response()->json([
                'success' => true,
                'message' => 'إذا كان البريد مسجلا لدينا، فسيصلك رابط إعادة تعيين كلمة المرور'
            ]);
        }
    }

    /**
     * Reset user password using valid token
     * 
     * Validates token, checks expiration (60 minutes), updates password,
     * and deletes used token from database
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resetPassword(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
                'token' => 'required|string',
                'password' => 'required|string|min:8|confirmed',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            $resetRecord = DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->first();

            if (!$resetRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'الرابط غير صالح أو منتهي الصلاحية'
                ], 400);
            }

            if (!hash_equals($resetRecord->token, hash('sha256', $request->token))) {
                return response()->json([
                    'success' => false,
                    'message' => 'الرابط غير صالح أو منتهي الصلاحية'
                ], 400);
            }

            $createdAt = \Carbon\Carbon::parse($resetRecord->created_at);
            if ($createdAt->diffInMinutes(now()) > 60) {
                return response()->json([
                    'success' => false,
                    'message' => 'انتهت صلاحية الرابط، يرجى طلب رابط جديد'
                ], 400);
            }

            $user = User::where('email', $request->email)->first();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'الرابط غير صالح أو منتهي الصلاحية'
                ], 400);
            }

            $user->password = Hash::make($request->password);
            $user->save();

            DB::table('password_reset_tokens')
                ->where('email', $request->email)
                ->delete();

            // إلغاء كل الجلسات بعد إعادة التعيين
            $user->tokens()->delete();
            app(RememberTokenService::class)->revoke($user);

            return response()->json([
                'success' => true,
                'message' => 'تم إعادة تعيين كلمة المرور بنجاح'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Reset Password Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إعادة تعيين كلمة المرور',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    private function sendVerificationEmail($user)
    {
        try {
            $verificationToken = hash_hmac('sha256', $user->id . $user->email, config('app.key'));

            $verificationUrl = env('APP_URL') . '/api/email/verify?token=' . $verificationToken . '&email=' . urlencode($user->email);

            Mail::send([], [], function ($message) use ($user, $verificationUrl) {
                $message->to($user->email)
                        ->subject('تفعيل حسابك - واعي')
                        ->html("
                            <!DOCTYPE html>
                            <html dir='rtl'>
                            <head>
                                <meta charset='UTF-8'>
                                <title>تفعيل الحساب</title>
                                <style>
                                    body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 20px; }
                                    .container { max-width: 500px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                                    .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; display: inline-block; }
                                    .footer { margin-top: 20px; color: #999; font-size: 12px; }
                                    .link-box { background: #f5f5f5; padding: 10px; border-radius: 5px; word-break: break-all; font-size: 12px; color: #666; margin: 10px 0; }
                                    .highlight { color: #2C4A4A; font-weight: bold; }
                                </style>
                            </head>
                            <body>
                                <div class='container'>
                                    <h2>مرحباً <span class='highlight'>{$user->name}</span>!</h2>
                                    <p>شكراً لتسجيلك في تطبيق <strong>واعي</strong>. يرجى تفعيل حسابك بالضغط على الزر أدناه:</p>
                                    <p style='text-align: center;'>
                                        <a href='{$verificationUrl}' class='btn'>تفعيل الحساب</a>
                                    </p>
                                    <p>إذا لم تقم بإنشاء حساب، يرجى تجاهل هذه الرسالة.</p>
                                    <hr>
                                    <p style='font-size: 14px; color: #888;'>إذا كان الزر لا يعمل، انسخ الرابط التالي في المتصفح:</p>
                                    <div class='link-box'>{$verificationUrl}</div>
                                    <div class='footer'>
                                        <p>مع تحيات فريق واعي</p>
                                        <p>© 2026 وعي - جميع الحقوق محفوظة</p>
                                    </div>
                                </div>
                            </body>
                            </html>
                        ");
            });
            
            Log::info('تم إرسال بريد التفعيل إلى: ' . $user->email);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('فشل إرسال بريد التفعيل: ' . $e->getMessage());
            throw $e;
        }
    }

    public function verifyEmail(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'token' => 'required|string',
                'email' => 'required|email|exists:users,email',
            ]);

            if ($validator->fails()) {
                return $this->verificationResponse('خطأ', 'بيانات غير صحيحة', false);
            }

            $user = User::where('email', $request->email)->first();

            if ($user->email_verified_at) {
                return $this->verificationResponse('مفعل مسبقاً', 'حسابك مفعل بالفعل، يمكنك تسجيل الدخول', true);
            }

            $expectedToken = hash_hmac('sha256', $user->id . $user->email, config('app.key'));
            
            if ($request->token !== $expectedToken) {
                return $this->verificationResponse('رابط غير صالح', 'رابط التفعيل غير صحيح، يرجى طلب رابط جديد', false);
            }

            $user->email_verified_at = now();
            $user->save();

            return $this->verificationResponse('تم التفعيل بنجاح!','', true);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Verify Email Error: ' . $e->getMessage());
            return $this->verificationResponse('حدث خطأ', 'حدث خطأ في تفعيل الحساب، حاول مرة أخرى', false);
        }
    }

    private function verificationResponse($title, $message, $success)
    {
        $buttonStyle = $success 
            ? 'background: #2C4A4A; color: white;' 
            : 'background: white; color: #2C4A4A;';
        
        $icon = $success ? '' : '';
        
        return response()->make("
            <!DOCTYPE html>
            <html dir='rtl' lang='ar'>
            <head>
                <meta charset='UTF-8'>
                <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                <title>تفعيل الحساب - واعي</title>
                <link href='https://fonts.googleapis.com/css2?family=Cairo:wght@400;700&display=swap' rel='stylesheet'>
                <style>
                    * { margin: 0; padding: 0; box-sizing: border-box; }
                    body {
                        background: linear-gradient(135deg, #1a3a3a 0%, #2C4A4A 100%);
                        font-family: 'Cairo', sans-serif;
                        color: white;
                        min-height: 100vh;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        margin: 0;
                        padding: 20px;
                    }
                    .glass-box {
                        background: rgba(255, 255, 255, 0.08);
                        backdrop-filter: blur(20px);
                        border: 1px solid rgba(255, 255, 255, 0.1);
                        border-radius: 40px;
                        padding: 50px 40px 40px;
                        width: 90%;
                        max-width: 420px;
                        text-align: center;
                        box-shadow: 0 25px 50px rgba(0,0,0,0.3);
                    }
                    .logo {
                        width: 90px;
                        height: 90px;
                        margin: 0 auto 20px;
                        display: block;
                        border-radius: 20px;
                        background: rgba(255,255,255,0.05);
                        padding: 10px;
                    }
                    .icon {
                        font-size: 80px;
                        margin-bottom: 15px;
                        animation: bounceIn 0.6s ease;
                    }
                    h2 {
                        font-size: 26px;
                        margin-bottom: 10px;
                        font-weight: 700;
                    }
                    .message-box {
                        padding: 18px;
                        border-radius: 16px;
                        background: rgba(255,255,255,0.05);
                        margin: 20px 0 25px;
                        font-size: 16px;
                        line-height: 1.6;
                    }
                    .btn-main {
                        background: {$buttonStyle};
                        color: " . ($success ? 'white' : '#2C4A4A') . ";
                        padding: 14px 40px;
                        border-radius: 50px;
                        font-weight: bold;
                        cursor: pointer;
                        border: none;
                        transition: all 0.3s ease;
                        font-size: 16px;
                        text-decoration: none;
                        display: inline-block;
                        box-shadow: 0 4px 15px rgba(0,0,0,0.2);
                    }
                    .btn-main:hover {
                        transform: translateY(-3px);
                        box-shadow: 0 8px 25px rgba(0,0,0,0.3);
                        opacity: 0.9;
                    }
                    .footer-text {
                        margin-top: 20px;
                        font-size: 12px;
                        opacity: 0.5;
                    }
                    @keyframes bounceIn {
                        0% { transform: scale(0); opacity: 0; }
                        50% { transform: scale(1.2); }
                        100% { transform: scale(1); opacity: 1; }
                    }
                </style>
            </head>
            <body>
                <div class='glass-box'>
                    <img class='logo' src='https://lh3.googleusercontent.com/aida-public/AB6AXuB-iDpmjqfe3LbI-olNI4EcC7H1W0KIPc0625R_tVAVp80WyzDGa-dliP0EK7gbi9ES1BuBR0JtO7XgGtxfnKmj4KokoeJXFKB6hr9YMtztvWvpb_NPjcy_7U2M1Pa4cFCyWM6PkK3tM2GZ9fRgkM4bgJvS5rPU4okjUYs41Rq8YSZ9uuRE9BmtkDjfepLZIVWZzmC0-hx9l5o_Y2UCNPYO0O8UNlzJvxcLBKGIuYQOdr-l9NKVd1NcIHcapZiviqSnoD7FYqqz14ob' alt='واعي'>
                    <div class='icon'>{$icon}</div>
                    <h2>{$title}</h2>
                    <div class='message-box'>{$message}</div>
                    <div>
                        <a href='".env('APP_URL')."/Login.html' class='btn-main'>تسجيل الدخول</a>
                    </div>
                    <p class='footer-text'>© 2026 واعي - جميع الحقوق محفوظة</p>
                </div>
                <script>
                    if (window.opener) {
                        setTimeout(function() {
                            window.close();
                        }, 5000);
                    }
                </script>
            </body>
            </html>
        ");
    }

    public function resendVerification(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'email' => 'required|email',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'خطأ في التحقق من البيانات',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::where('email', $request->email)->first();

            // يرسل فقط إن وجد حساب غير مفعل، وتبقى الاستجابة موحدة
            if ($user && !$user->email_verified_at) {
                $this->sendVerificationEmail($user);
            }

            return response()->json([
                'success' => true,
                'message' => 'إذا كان البريد مسجلا وغير مفعل، فسيصلك رابط التفعيل'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Resend Verification Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إعادة إرسال رابط التفعيل',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

}
