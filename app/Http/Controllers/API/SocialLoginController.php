<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\Provider;


class SocialLoginController extends Controller
{
    /**
     * Redirect user to the social provider's login page
     * Returns a redirect URL for frontend to navigate
     * 
     * @param string $provider
     * @return \Illuminate\Http\JsonResponse
     */
    public function redirectToProvider(string $provider)
    {
        $validProviders = ['google', 'facebook', 'linkedin'];
        
        if (!in_array($provider, $validProviders)) {
            return response()->json([
                'success' => false,
                'message' => 'مزود الخدمة غير مدعوم'
            ], 400);
        }
        
        // ✅ استخدم الرابط مباشرة
        $clientId = '229790072746-qu1g4me9f62dgu4u7bcielibtpvrvbjd.apps.googleusercontent.com';
        $redirectUri = 'http://localhost:8000/api/auth/google/callback';
        $scope = 'openid profile email';
        
        $redirectUrl = "https://accounts.google.com/o/oauth2/auth?" . http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope,
            'access_type' => 'offline',
            'prompt' => 'consent',
        ]);

        return response()->json([
            'success' => true,
            'redirect_url' => $redirectUrl
        ]);
    }
    
    /**
     * Handle the provider callback after authentication
     * Creates or updates user, downloads avatar, returns HTML with token
     * 
     * @param string $provider
     * @return \Illuminate\Http\Response
     */
    public function handleProviderCallback(string $provider)
    {
        try {
            /** @var \Laravel\Socialite\Two\GoogleProvider|\Laravel\Socialite\Two\FacebookProvider|\Laravel\Socialite\Two\LinkedInProvider $socialite */
            $socialite = Socialite::driver($provider);
            
            // ✅ استخدم الرابط مباشرة هنا أيضاً
            $redirectUri = 'http://localhost:8000/api/auth/google/callback';
            
            /** @var \Laravel\Socialite\Contracts\User $socialUser */
            $socialUser = $socialite->stateless()
                ->with(['redirect_uri' => $redirectUri])
                ->user();

            $user = User::where('email', $socialUser->getEmail())
                        ->orWhere(function($query) use ($provider, $socialUser) {
                            $query->where('provider_name', $provider)
                                  ->where('provider_id', $socialUser->getId());
                        })
                        ->first();
            
            if ($user) {
                if (!$user->provider_id) {
                    $user->provider_id = $socialUser->getId();
                    $user->provider_name = $provider;
                }
                
                if ($socialUser->getAvatar() && !$user->avatar) {
                    $user->avatar = $socialUser->getAvatar();
                }
                
                if (!$user->email_verified_at) {
                    $user->email_verified_at = now();
                }
                
                $user->save();
                
            } else {
                $email = $socialUser->getEmail();
                $name = $socialUser->getName() ?? explode('@', $email)[0];
                
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make(Str::random(32)),
                    'provider_id' => $socialUser->getId(),
                    'provider_name' => $provider,
                    'avatar' => $socialUser->getAvatar(),
                    'email_verified_at' => now(),
                    'profile_image' => null,
                    'role' => 'user',
                    'is_active' => true
                ]);
            }

            $profileImageUrl = null;
            if ($socialUser->getAvatar()) {
                try {
                    $avatarContents = file_get_contents($socialUser->getAvatar());
                    $avatarName = 'avatars/' . $user->id . '_' . time() . '.jpg';
                    Storage::disk('public')->put($avatarName, $avatarContents);
                    $user->profile_image = $avatarName;
                    $user->save();
                    $profileImageUrl = Storage::url($avatarName);
                    Log::info('تم تحميل صورة المستخدم: ' . $profileImageUrl);
                } catch (\Exception $e) {
                    Log::error('فشل تحميل الصورة: ' . $e->getMessage());
                    $profileImageUrl = $socialUser->getAvatar();
                }
            }

            $user->tokens()->delete();

            $token = $user->createToken('auth_token')->plainTextToken;

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'profile_image_url' => $profileImageUrl ?? $user->profile_image ? Storage::url($user->profile_image) : ($user->avatar ?? null),
                'profile_image' => $profileImageUrl ?? $user->profile_image ? Storage::url($user->profile_image) : ($user->avatar ?? null),
                'avatar' => $user->avatar,
                'avatar_url' => $profileImageUrl ?? $user->profile_image ? Storage::url($user->profile_image) : ($user->avatar ?? null),
                'picture' => $profileImageUrl ?? $user->profile_image ? Storage::url($user->profile_image) : ($user->avatar ?? null),
                'email_verified_at' => $user->email_verified_at,
                'provider_name' => $user->provider_name,
                'provider_id' => $user->provider_id,
            ];
            
            Log::info('بيانات المستخدم المرسلة:', [
                'name' => $userData['name'],
                'profile_image_url' => $userData['profile_image_url'],
                'avatar' => $userData['avatar'],
            ]);
            
            echo "
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset='UTF-8'>
                <title>جاري التوجيه - وعي</title>
                <style>
                    body { font-family: 'Cairo', sans-serif; text-align: center; padding: 50px; background: #2C4A4A; color: white; }
                    .spinner { border: 4px solid rgba(255,255,255,0.3); border-top: 4px solid white; border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; margin: 20px auto; }
                    @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
                    .success { color: #2ecc71; }
                    .info { color: #3498db; font-size: 12px; margin-top: 10px; }
                </style>
            </head>
            <body>
                <div class='spinner'></div>
                <p class='success'>✓ تم تسجيل الدخول بنجاح!</p>
                <p>جاري إعادة التوجيه...</p>
                <p class='info'>جاري تحميل صورة الملف الشخصي...</p>
                <script>
                    const userData = " . json_encode($userData) . ";
                    const userToken = '{$token}';
                    
                    console.log('تم تسجيل الدخول عبر {$provider}');
                    console.log('صورة المستخدم:', userData.profile_image_url);
                    console.log('اسم المستخدم:', userData.name);
                    
                    if (window.opener) {
                        // ✅ إرسال البيانات إلى النافذة الأصلية
                        window.opener.postMessage({
                            type: 'social-login-success',
                            token: userToken,
                            user: userData
                        }, '*');
                        window.close();
                    } else {
                        // ✅ إذا لم تكن هناك نافذة أصلية، التوجيه مباشرة
                    window.location.href = '".env('APP_URL')."/Dashboard.html?token=' + userToken + '&user=' + encodeURIComponent(JSON.stringify(userData));
                    }
                </script>
            </body>
            </html>
            ";
            exit;
            
        } catch (\Exception $e) {
            Log::error('خطأ في تسجيل الدخول الاجتماعي: ' . $e->getMessage());
            Log::error('Stack trace: ' . $e->getTraceAsString());
            
            echo "
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset='UTF-8'>
                <title>خطأ - وعي</title>
                <style>
                    body { font-family: 'Cairo', sans-serif; text-align: center; padding: 50px; background: #2C4A4A; color: white; }
                    .error { color: #e74c3c; font-size: 24px; }
                    .detail { color: #ecf0f1; font-size: 14px; margin-top: 10px; }
                    button { background: #2C4A4A; border: 1px solid white; color: white; padding: 10px 20px; border-radius: 20px; margin-top: 20px; cursor: pointer; transition: 0.3s; }
                    button:hover { background: white; color: #2C4A4A; }
                </style>
            </head>
            <body>
                <h1 class='error'>حدث خطأ</h1>
                <p class='detail'>خطأ في تسجيل الدخول عبر {$provider}</p>
                <p class='detail' style='font-size: 12px; opacity: 0.7;'>" . htmlspecialchars($e->getMessage()) . "</p>
                <button onclick='window.close()'>إغلاق</button>
                <script>
                    if (window.opener) {
                        window.opener.postMessage({
                            type: 'social-login-error',
                            error: 'حدث خطأ في تسجيل الدخول عبر {$provider}'
                        }, '*');
                    }
                </script>
            </body>
            </html>
            ";
            exit;
        }
    }
}