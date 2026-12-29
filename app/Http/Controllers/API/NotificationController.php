<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    /**
     * Get all notifications for the authenticated user 
     * Returns formatted notifications with title, message, and read status
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $user = Auth::user();
            
            $notifications = Notification::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->get();
            
            $formatted = $notifications->map(function ($notification) {
                $data = $notification->data ?? [];
                return (object) [
                    'id' => $notification->id,
                    'type' => $notification->type,
                    'message' => $notification->message,
                    'data' => $data,
                    'title' => $data['title'] ?? $notification->message ?? 'إشعار جديد',
                    'is_read' => $notification->is_read,
                    'created_at' => $notification->created_at,
                    'read_at' => $notification->read_at,
                ];
            });
            
            $unreadCount = $formatted->filter(function($item) {
                return $item->is_read == false;
            })->count();
            
            return response()->json([
                'success' => true,
                'data' => $formatted,
                'meta' => [
                    'total' => $formatted->count(),
                    'unread' => $unreadCount
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب الإشعارات: ',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
 * Create a new notification for the authenticated user
 * 
 * @param Request $request
 * @return \Illuminate\Http\JsonResponse
 */
public function store(Request $request)
{
    try {
        $validTypes = ['reminder', 'mood', 'system', 'task', 'uncomplete', 'add', 'delete', 'complete', 'achievement', 'mindfulness', 'notification', 'warning', 'info', 'success', 'error'];
        
        $request->validate([
            'type' => 'nullable|string|max:50|in:' . implode(',', $validTypes),
            'title' => 'required|string|max:255',
            'message' => 'nullable|string',
            'data' => 'nullable|array',
        ]);

        $type = $request->type ?? 'system';

        if (!in_array($type, $validTypes)) {
            $type = 'system';
        }

        $notification = Notification::create([
            'user_id' => Auth::id(),
            'type' => $type,
            'message' => $request->message ?? $request->title,
            'data' => $request->data ?? ['title' => $request->title],
            'is_read' => false,
        ]);

        return response()->json([
            'success' => true,
            'data' => $notification,
            'message' => 'تم إنشاء الإشعار بنجاح'
        ], 201);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'بيانات غير صالحة',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        Log::error('Notification Store Error: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ في إنشاء الإشعار',
            'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}
    
    /**
     * Get a specific notification by ID
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(int $id)
    {
        try {
            $notification = Notification::where('user_id', Auth::id())
                ->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $notification
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'الإشعار غير موجود'
            ], 404);
        }
    }
    
    /**
     * Update notification (mark as read/unread)
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, int $id)
    {
        try {
            $notification = Notification::where('user_id', Auth::id())
                ->findOrFail($id);

            $notification->update([
                'is_read' => $request->is_read ?? true,
                'read_at' => $request->is_read ? now() : null,
            ]);

            return response()->json([
                'success' => true,
                'data' => $notification,
                'message' => 'تم تحديث الإشعار'
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث الإشعار'
            ], 500);
        }
    }
    
    /**
     * Mark a single notification as read
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAsRead(int $id)
    {
        try {
            $notification = Notification::where('user_id', Auth::id())
                ->findOrFail($id);
            
            $notification->markAsRead();

            return response()->json([
                'success' => true,
                'message' => 'تم تحديد الإشعار كمقروء '
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث الإشعار',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Mark all notifications as read for the authenticated user
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function markAllAsRead()
    {
        try {
            $user = Auth::user();
            
            Notification::markAllAsRead($user->id);

            return response()->json([
                'success' => true,
                'message' => 'تم تحديد جميع الإشعارات كمقروءة '
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث الإشعارات',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * elete a notification by ID
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(int $id)
    {
        try {
            $notification = Notification::where('user_id', Auth::id())
                ->findOrFail($id);
            
            $notification->delete();

            return response()->json([
                'success' => true,
                'message' => 'تم حذف الإشعار '
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في حذف الإشعار',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Get count of unread notifications for the authenticated user
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function unreadCount()
    {
        try {
            $count = Notification::where('user_id', Auth::id())
                ->where('is_read', false)
                ->count();

            return response()->json([
                'success' => true,
                'count' => $count
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب عدد الإشعارات'
            ], 500);
        }
    }
}