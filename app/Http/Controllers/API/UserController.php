<?php

namespace App\Http\Controllers\API;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller; 

class UserController extends Controller
{

     /**
     * Get the authenticated user's profile data
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request)
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            return response()->json([
                'success' => true,
                'data' => $user
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في جلب بيانات المستخدم: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Update the authenticated user's profile (name and email)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProfile(Request $request)
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            ]);
            
            $user->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم تحديث الملف الشخصي بنجاح',
                'data' => $user->fresh()
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات غير صحيحة',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('خطأ في تحديث الملف الشخصي: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Update the authenticated user's profile image
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProfileImage(Request $request)
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            $request->validate([
                'profile_image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            ]);
            
            if ($user->profile_image) {
                $oldPath = 'profile_images/' . $user->profile_image;
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                    Log::info('تم حذف الصورة القديمة: ' . $oldPath);
                }
            }

            $image = $request->file('profile_image');
            $filename = time() . '_' . $user->id . '.' . $image->getClientOriginalExtension();
            $path = $image->storeAs('profile_images', $filename, 'public');
            
            if (!$path) {
                throw new \Exception('فشل في حفظ الصورة');
            }

            $user->update([
                'profile_image' => $filename
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم تحديث الصورة الشخصية بنجاح',
                'data' => [
                    'user' => $user->fresh(),
                    'profile_image' => $filename,
                    'url' => Storage::url('profile_images/' . $filename)
                ]
            ]);
            
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'بيانات غير صحيحة',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            Log::error('خطأ في رفع الصورة: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Delete the authenticated user's profile image
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteProfileImage(Request $request)
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            if ($user->profile_image) {
                $path = 'profile_images/' . $user->profile_image;
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
                
                $user->update([
                    'profile_image' => null
                ]);
                
                return response()->json([
                    'success' => true,
                    'message' => 'تم حذف الصورة الشخصية بنجاح',
                    'data' => $user->fresh()
                ]);
            }
            
            return response()->json([
                'success' => false,
                'message' => 'لا توجد صورة شخصية للحذف'
            ], 404);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في حذف الصورة: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
}