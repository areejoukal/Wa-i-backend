<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class ReminderController extends Controller
{
    /**
     * جلب جميع التذكيرات للمستخدم الحالي
     */
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            
            $reminders = Reminder::where('user_id', $user->id)
                ->orderBy('reminder_time', 'asc')
                ->get();
            
            return response()->json([
                'success' => true,
                'data' => $reminders
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error fetching reminders: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب التذكيرات'
            ], 500);
        }
    }
    
    /**
     * جلب التذكيرات غير المرسلة
     */
    public function getPending(Request $request)
    {
        try {
            $user = Auth::user();
            
            $reminders = Reminder::where('user_id', $user->id)
                ->where('is_sent', 0)
                ->where('reminder_time', '>=', now())
                ->orderBy('reminder_time', 'asc')
                ->get();
            
            return response()->json([
                'success' => true,
                'data' => $reminders
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error fetching pending reminders: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب التذكيرات'
            ], 500);
        }
    }
    
    /**
     * تحديث is_sent إلى 1
     */
    public function markAsSent($id)
    {
        try {
            $user = Auth::user();
            
            $reminder = Reminder::where('id', $id)
                ->where('user_id', $user->id)
                ->first();
            
            if (!$reminder) {
                return response()->json([
                    'success' => false,
                    'message' => 'التذكير غير موجود'
                ], 404);
            }
            
            $reminder->is_sent = 1;
            $reminder->sent_at = now();
            $reminder->save();
            
            return response()->json([
                'success' => true,
                'message' => 'تم تحديث التذكير',
                'data' => $reminder
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error marking reminder as sent: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث التذكير'
            ], 500);
        }
    }
    
    /**
     * تحديث is_read إلى 1
     */
    public function markAsRead($id)
    {
        try {
            $user = Auth::user();
            
            $reminder = Reminder::where('id', $id)
                ->where('user_id', $user->id)
                ->first();
            
            if (!$reminder) {
                return response()->json([
                    'success' => false,
                    'message' => 'التذكير غير موجود'
                ], 404);
            }
            
            $reminder->is_read = 1;
            $reminder->save();
            
            return response()->json([
                'success' => true,
                'message' => 'تم تحديد التذكير كمقروء'
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error marking reminder as read: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث التذكير'
            ], 500);
        }
    }
    
    /**
     * حذف تذكير
     */
    public function destroy($id)
    {
        try {
            $user = Auth::user();
            
            $reminder = Reminder::where('id', $id)
                ->where('user_id', $user->id)
                ->first();
            
            if (!$reminder) {
                return response()->json([
                    'success' => false,
                    'message' => 'التذكير غير موجود'
                ], 404);
            }
            
            $reminder->delete();
            
            return response()->json([
                'success' => true,
                'message' => 'تم حذف التذكير'
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Error deleting reminder: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في حذف التذكير'
            ], 500);
        }
    }
}