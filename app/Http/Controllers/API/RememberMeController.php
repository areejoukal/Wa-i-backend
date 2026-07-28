<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class RememberMeController extends Controller
{
    //Auto-login user using remember_token
    public function autoLogin(Request $request)
    {
        $token = $request->remember_token ??           
                $request->header('X-Remember-Token') ??  
                $request->cookie('remember_token');      
        
        if ($token) {
            $user = User::where('remember_token', $token)->first();
            
            if ($user) {
                Auth::login($user);
                
                $user->tokens()->delete();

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
                    'token' => $newToken
                ]);
            }
        }
        
        return response()->json([
            'success' => false,
            'message' => 'لم يتم العثور على جلسة سابقة'
        ], 401);
    }
}