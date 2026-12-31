<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Achievement; 
use App\Models\Challenge;
use App\Models\UserChallenge;
use App\Models\Task;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Models\Reminder;
use App\Models\Notification; 
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;

class ChallengeController extends Controller
{
    /**
     * A unified function to retrieve the current user.
     * It supports both:
     * 1. Token authentication (Sanctum) - For casual users
     * 2. Session authentication - For users of Google OAuth
     * 
     * @return \App\Models\User|null
     */
    private function getAuthenticatedUser()
    {
        $user = Auth::guard('sanctum')->user();
        
        if (!$user) {
            $user = Auth::guard('web')->user();
        }

        if ($user) {
            Log::debug('مستخدم مصادق عليه', [
                'user_id' => $user->id,
                'user_name' => $user->name,
                'auth_method' => request()->bearerToken() ? 'Token' : 'Session'
            ]);
        }
        
        return $user;
    }

    /**
     * Get all available challenges with user progress
     * 
     * Retrieves all challenges from the database and attaches user-specific
     * progress data (completed days, added status, scheduled time) if authenticated
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            $challenges = Challenge::all();
            
            $progress = [];
            if ($user) {
                $userChallenges = UserChallenge::where('user_id', $user->id)->get();
                foreach ($userChallenges as $uc) {
                    $progress[$uc->challenge_id] = [
                        'completed_days' => $uc->completed_days,
                        'is_added' => true,
                        'scheduled_time' => $uc->scheduled_time,
                    ];
                }
            }
            
            $result = $challenges->map(function ($challenge) use ($progress) {
                return [
                    'id' => $challenge->id,
                    'category' => $challenge->category,
                    'tag' => $challenge->tag,
                    'title' => $challenge->title,
                    'completed' => $progress[$challenge->id]['completed_days'] ?? 0,
                    'isAdded' => $progress[$challenge->id]['is_added'] ?? false,
                    'scheduledTime' => $progress[$challenge->id]['scheduled_time'] ?? null,
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $result
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Delete a challenge permanently (Admin only)
     * 
     * @param int $challengeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($challengeId)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }

            if ($user->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بحذف التحديات'
                ], 403);
            }
            
            DB::beginTransaction();
            
            UserChallenge::where('challenge_id', $challengeId)->delete();
            
            Task::where('challenge_id', $challengeId)->delete();
            $challenge = Challenge::find($challengeId);
            
            if (!$challenge) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود'
                ], 404);
            }
            
            $challengeTitle = $challenge->title;
            $challenge->delete();
            
            DB::commit();
            
            Log::info("تم حذف التحدي #{$challengeId} نهائياً", [
                'admin_id' => $user->id,
                'challenge_title' => $challengeTitle
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم حذف التحدي نهائياً',
                'data' => [
                    'deleted' => true,
                    'challenge_id' => $challengeId,
                    'title' => $challengeTitle
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في حذف التحدي نهائياً:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في حذف التحدي: '
            ], 500);
        }
    }
    
    /**
     * Get user's challenge progress only
     * 
     * Returns detailed progress data for all challenges the user has added
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function progress(Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }
            
            $userChallenges = UserChallenge::where('user_id', $user->id)->get();
            $progress = [];
            
            foreach ($userChallenges as $uc) {
                $progress[$uc->challenge_id] = [
                    'completed_days' => $uc->completed_days,
                    'is_added' => true,
                    'scheduled_time' => $uc->scheduled_time,
                ];
            }
            
            return response()->json([
                'success' => true,
                'data' => $progress
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Add a challenge to user's list with optional target date
     */
    public function addChallenge(Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }
            
            $request->validate([
                'challenge_id' => 'required|exists:challenges,id',
                'scheduled_time' => 'nullable|string',
                'target_date' => 'nullable|date',
            ]);
            
            $challengeId = $request->challenge_id;
            $scheduledTime = $request->scheduled_time;
            $targetDate = $request->target_date ?? now()->toDateString();
            
            $formattedTime = null;
            $reminderDateTime = null;
            $hasReminder = false;
            
            if ($scheduledTime) {
                if (strpos($scheduledTime, 'ص') !== false || strpos($scheduledTime, 'م') !== false) {
                    $parts = explode(' ', $scheduledTime);
                    $timeParts = explode(':', $parts[0]);
                    $hour = intval($timeParts[0]);
                    $min = $timeParts[1] ?? '00';
                    $period = $parts[1] ?? 'ص';
                    
                    if ($period === 'م' && $hour !== 12) $hour += 12;
                    if ($period === 'ص' && $hour === 12) $hour = 0;
                    
                    $formattedTime = sprintf('%02d:%s:00', $hour, $min);
                } else {
                    $formattedTime = $scheduledTime;
                    if (substr_count($formattedTime, ':') === 1) {
                        $formattedTime .= ':00';
                    }
                }
                
                $reminderDateTime = Carbon::parse($targetDate)->setTimeFromTimeString($formattedTime);
                if ($reminderDateTime->isPast()) {
                    $reminderDateTime->addDay();
                }
                $hasReminder = true;
            }
            
            DB::beginTransaction();
            
            $challenge = Challenge::find($challengeId);
            if (!$challenge) {
                return response()->json([
                    'success' => false,
                    'message' => 'Challenge not found'
                ], 404);
            }

            $existing = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->whereDate('date', $targetDate)
                ->first();
            
            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'هذا التحدي مضاف بالفعل ليوم ' . $targetDate
                ], 400);
            }

            $userChallenge = UserChallenge::create([
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'date' => $targetDate,
                'scheduled_time' => $scheduledTime,
                'completed_days' => 0,
                'is_added' => true,
                'is_active' => true,
            ]);

            $task = Task::create([
                'title' => $challenge->title,
                'category' => $this->mapCategoryToArabic($challenge->category),
                'date' => $targetDate,
                'time' => $formattedTime ?? '09:00:00',
                'note' => "تحدي من المكتبة: {$challenge->title} (تم إضافته ليوم {$targetDate})",
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'is_completed' => false,
            ]);
            
            $reminder = null;
            if ($hasReminder && $formattedTime && $reminderDateTime) {
                $reminder = Reminder::create([
                    'user_id' => $user->id,
                    'task_id' => $task->id, 
                    'reminder_time' => $reminderDateTime,
                    'sent_at' => null,
                    'is_sent' => false,
                ]);
            }
            
            DB::commit();
            
            return response()->json([
                'success' => true,
                'message' => 'تم إضافة التحدي ليوم ' . $targetDate . ($hasReminder ? ' مع تذكير' : ''),
                'data' => [
                    'challenge' => $userChallenge,
                    'task' => $task,
                    'reminder' => $reminder,
                    'has_reminder' => $hasReminder,
                    'target_date' => $targetDate
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في إضافة التحدي:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }
    
    /**
     * Remove a challenge from user's list and delete associated tasks
     * 
     * @param int $challengeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function removeChallenge($challengeId)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            DB::beginTransaction();

            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->first();
            
            if (!$userChallenge) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود في قائمة المستخدم'
                ], 404);
            }

            $deletedTasks = Task::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->delete();

            $deletedReminders = Reminder::where('user_id', $user->id)
                ->where('task_id', function($query) use ($user, $challengeId) {
                    $query->select('id')
                        ->from('tasks')
                        ->where('user_id', $user->id)
                        ->where('challenge_id', $challengeId);
                })
                ->delete();

            $userChallenge->delete();
            
            DB::commit();
            
            Log::info("تم إزالة التحدي #{$challengeId} من قائمة المستخدم", [
                'user_id' => $user->id,
                'deleted_tasks' => $deletedTasks,
                'deleted_reminders' => $deletedReminders
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم إزالة التحدي والمهام المرتبطة به بنجاح',
                'data' => [
                    'removed' => true,
                    'challenge_id' => $challengeId,
                    'deleted_tasks' => $deletedTasks,
                    'deleted_reminders' => $deletedReminders
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في إزالة التحدي:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'challenge_id' => $challengeId
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في إزالة التحدي: '
            ], 500);
        }
    }
    
    /**
     * Mark a specific day as completed for a challenge
     */
    public function completeDay($challengeId, Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }

            $targetDate = $request->input('date', today()->toDateString());
            $dayIndex = $request->input('day_index');

            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->whereDate('date', $targetDate)
                ->first();
            
            if (!$userChallenge) {
                $userChallenge = UserChallenge::where('user_id', $user->id)
                    ->where('challenge_id', $challengeId)
                    ->first();
                
                if (!$userChallenge) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Challenge not found in user library for this date'
                    ], 404);
                }
            }
            
            if ($dayIndex === null) {
                $dayIndex = $userChallenge->completed_days;
            }

            if ($dayIndex > 6) {
                return response()->json([
                    'success' => false,
                    'message' => 'يوم غير صالح (الحد الأقصى 6)'
                ], 400);
            }

            if ($dayIndex >= $userChallenge->completed_days) {
                $userChallenge->completed_days = $dayIndex + 1;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'هذا اليوم مكتمل بالفعل'
                ], 400);
            }
            
            $userChallenge->save();
            
            Log::info('تم إكمال يوم في التحدي', [
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'date' => $targetDate,
                'day_index' => $dayIndex,
                'completed_days' => $userChallenge->completed_days
            ]);

            try {
                $challenge = Challenge::find($challengeId);
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'achievement',
                    'message' => $userChallenge->completed_days >= 7 
                        ? "أنجزت التحدي: {$challenge->title}"
                        : "يوم جديد في التحدي: {$challenge->title}",
                    'data' => [
                        'title' => $userChallenge->completed_days >= 7 
                            ? "أنجزت التحدي"
                            : "يوم جديد",
                        'message' => $userChallenge->completed_days >= 7 
                            ? "تهانينا! أكملت 7 أيام من التحدي بنجاح! "
                            : "أكملت يوم {$userChallenge->completed_days} من 7 في التحدي. استمر! 💪",
                        'challenge_id' => $challengeId,
                        'date' => $targetDate,
                        'day_index' => $dayIndex,
                        'completed_days' => $userChallenge->completed_days,
                        'is_complete' => $userChallenge->completed_days >= 7
                    ],
                    'is_read' => false,
                ]);
            } catch (\Illuminate\Validation\ValidationException $e) {
                throw $e;
            } catch (\Exception $e) {
                Log::warning('فشل في إنشاء إشعار الإكمال:', ['error' => 'حدث خطأ داخلي، حاول مرة أخرى']);
            }
            
            return response()->json([
                'success' => true,
                'message' => 'Day completed successfully',
                'data' => [
                    'completed_days' => $userChallenge->completed_days,
                    'day_index' => $dayIndex,
                    'date' => $targetDate
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في إكمال اليوم:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }



public function uncomplete(Request $request)
{
    try {
        Log::info('=== بدء عملية إلغاء الإكمال ===');
        Log::info('جميع البيانات:', $request->all());

        $user = $this->getAuthenticatedUser();
        
        $challengeId = $request->challenge_id;
        $date = $request->date;
        $dayIndex = $request->day_index;

        Log::info('بيانات الطلب:', [
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'challenge_id' => $challengeId,
            'date' => $date,
            'day_index' => $dayIndex
        ]);

        if (!$user) {
            Log::error('المستخدم غير مسجل دخول');
            return response()->json([
                'success' => false,
                'message' => 'يجب تسجيل الدخول أولاً'
            ], 401);
        }

        Log::info('البحث عن UserChallenge...');
        
        $userChallenge = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->whereDate('date', $date)
            ->first();

        if (!$userChallenge) {
            Log::warning('لم يتم العثور على السجل بالتاريخ المحدد، محاولة البحث بدون date');

            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->first();
        }

        if (!$userChallenge) {
            Log::error('لم يتم العثور على أي سجل للتحدي', [
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'date' => $date
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'التحدي غير موجود'
            ], 404);
        }

        Log::info('تم العثور على UserChallenge:', [
            'id' => $userChallenge->id,
            'completed_days' => $userChallenge->completed_days,
            'date' => $userChallenge->date,
            'challenge_id' => $userChallenge->challenge_id
        ]);

        $oldValue = $userChallenge->completed_days;
        $userChallenge->completed_days = max($userChallenge->completed_days - 1, 0);
        $userChallenge->save();

        Log::info('تم تحديث completed_days:', [
            'old_value' => $oldValue,
            'new_value' => $userChallenge->completed_days,
            'user_id' => $user->id,
            'challenge_id' => $challengeId,
            'date' => $date
        ]);

        try {
            $task = Task::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->whereDate('date', $date)
                ->first();

            if ($task) {
                $task->is_completed = false;
                $task->save();
                Log::info('تم تحديث المهمة إلى غير مكتملة', ['task_id' => $task->id]);
            } else {
                Log::warning('لم يتم العثور على مهمة مرتبطة');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في تحديث المهمة:', ['error' => 'حدث خطأ داخلي، حاول مرة أخرى']);
        }

        try {
            $this->updateAchievement($user->id, $date);
            Log::info('تم تحديث الإنجاز');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في تحديث الإنجاز:', ['error' => 'حدث خطأ داخلي، حاول مرة أخرى']);
        }

        Log::info('=== انتهت عملية إلغاء الإكمال بنجاح ===');

        return response()->json([
            'success' => true,
            'message' => 'تم إلغاء إكمال اليوم بنجاح',
            'data' => [
                'completed_days' => $userChallenge->completed_days,
                'date' => $date,
                'challenge_id' => $challengeId,
                'old_value' => $oldValue
            ]
        ]);

    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('خطأ في إلغاء الإكمال:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ]);

        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}


public function updateCompletedDays(Request $request, $id)
{
    try {
        $user = $this->getAuthenticatedUser();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated'
            ], 401);
        }
        
        $request->validate([
            'date' => 'required|date',
            'completed_days' => 'required|integer|min:0|max:7',
        ]);
        
        $targetDate = $request->date;
        
        Log::info(' تحديث completed_days', [
            'user_id' => $user->id,
            'challenge_id' => $id,
            'target_date' => $targetDate,
            'completed_days' => $request->completed_days
        ]);

        $userChallenge = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $id)
            ->whereDate('date', $targetDate)
            ->first();

        if (!$userChallenge) {
            Log::warning('لم يتم العثور بالسجل باستخدام whereDate، محاولة البحث المباشر');
            
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $id)
                ->where('date', 'LIKE', $targetDate . '%')
                ->first();
        }

        if (!$userChallenge) {
            Log::warning('لم يتم العثور بالسجل، محاولة البحث بدون date');
            
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $id)
                ->first();
        }
        
        if (!$userChallenge) {
            Log::error('لم يتم العثور على user_challenge', [
                'user_id' => $user->id,
                'challenge_id' => $id,
                'date' => $targetDate
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Challenge not found for this date'
            ], 404);
        }
        
        $oldValue = $userChallenge->completed_days;
        $userChallenge->completed_days = $request->completed_days;
        $userChallenge->save();
        
        Log::info(' تم تحديث completed_days', [
            'user_id' => $user->id,
            'challenge_id' => $id,
            'date' => $userChallenge->date,
            'old_value' => $oldValue,
            'new_value' => $request->completed_days
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'تم تحديث completed_days بنجاح',
            'data' => [
                'completed_days' => $userChallenge->completed_days,
                'old_value' => $oldValue,
                'date' => $userChallenge->date
            ]
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('خطأ في تحديث completed_days:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}
    /**
     * Store a new challenge (for admin use only)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            // ✅ استخدام الدالة الموحدة
            $user = $this->getAuthenticatedUser();
            
            if (!$user || $user->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بإضافة تحديات'
                ], 403);
            }
            
            $validator = Validator::make($request->all(), [
                'title' => 'required|string|max:255',
                'category' => 'required|string|max:50',
                'tag' => 'nullable|string|max:50',
                'description' => 'nullable|string',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first()
                ], 422);
            }

            $challenge = Challenge::create([
                'title' => $request->title,
                'category' => $request->category,
                'tag' => $request->tag ?? $this->getCategoryTag($request->category),
                'description' => $request->description ?? '',
            ]);

            return response()->json([
                'success' => true,
                'data' => $challenge,
                'message' => 'تم إنشاء التحدي بنجاح'
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إنشاء التحدي: '
            ], 500);
        }
    }
    
    
private function updateAchievement(int $userId, string $date) 
{
    $tasks = Task::where('user_id', $userId)
        ->whereDate('date', $date)
        ->get();

    $totalTasks = $tasks->count();
    $completedTasks = $tasks->where('is_completed', true)->count();
    
    $percentage = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;

    $achievement = Achievement::where('user_id', $userId)
        ->whereDate('date', $date)
        ->first();

    if ($achievement) {
        $achievement->percentage = $percentage;
        $achievement->save();
    } else {
        Achievement::create([
            'user_id' => $userId,
            'date' => $date,
            'percentage' => $percentage,
            'category' => 'daily'
        ]);
    }

    Log::info('تم تحديث الإنجاز', [
        'user_id' => $userId,
        'date' => $date,
        'percentage' => $percentage,
        'total_tasks' => $totalTasks,
        'completed_tasks' => $completedTasks
    ]);
}
    /**
     * Add challenge to user's library (user_challenges only)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function addToLibrary(Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }

            $validator = Validator::make($request->all(), [
                'challenge_id' => 'required|exists:challenges,id',
                'scheduled_time' => 'nullable|string',
                'task_id' => 'nullable|exists:tasks,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first()
                ], 422);
            }

            $challenge = Challenge::find($request->challenge_id);
            
            if (!$challenge) {
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود'
                ], 404);
            }

            // لا يربط إلا مهمة يملكها المستخدم نفسه
            if ($request->task_id && !Task::where('user_id', $user->id)->whereKey($request->task_id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'المهمة غير موجودة'
                ], 404);
            }

            $existing = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challenge->id)
                ->first();

            if ($existing) {
                $existing->is_active = true;
                if ($request->scheduled_time) {
                    $existing->scheduled_time = $request->scheduled_time;
                }
                if ($request->task_id) {
                    $existing->task_id = $request->task_id;
                }
                $existing->save();
                
                return response()->json([
                    'success' => true,
                    'message' => 'تم تحديث التحدي في مكتبتك',
                    'data' => $existing
                ]);
            }

            $userChallenge = UserChallenge::create([
                'user_id' => $user->id,
                'challenge_id' => $challenge->id,
                'completed_days' => 0,
                'scheduled_time' => $request->scheduled_time ?? null,
                'task_id' => $request->task_id ?? null,
                'is_active' => true
            ]);

            return response()->json([
                'success' => true,
                'data' => $userChallenge,
                'message' => 'تم إضافة التحدي إلى مكتبتك'
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في إضافة التحدي للمكتبة:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في إضافة التحدي: '
            ], 500);
        }
    }

    /**
     * Add challenge to user with task_id (for Dashboard integration)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function addUserChallenge(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'challenge_id' => 'required|exists:challenges,id',
                'scheduled_time' => 'nullable|string',
                'task_id' => 'nullable|exists:tasks,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first()
                ], 422);
            }

            // المستخدم من التوكن دائما؛ أي user_id من العميل يُتجاهل
            $user = $this->getAuthenticatedUser();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }

            if ($request->task_id && !Task::where('user_id', $user->id)->whereKey($request->task_id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'المهمة غير موجودة'
                ], 404);
            }
            $challenge = Challenge::find($request->challenge_id);

            if (!$user || !$challenge) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم أو التحدي غير موجود'
                ], 404);
            }

            $existing = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challenge->id)
                ->first();

            if ($existing) {
                if ($request->scheduled_time) {
                    $existing->scheduled_time = $request->scheduled_time;
                }
                if ($request->task_id) {
                    $existing->task_id = $request->task_id;
                }
                $existing->is_active = true;
                $existing->save();
                
                return response()->json([
                    'success' => true,
                    'message' => 'تم تحديث التحدي للمستخدم',
                    'data' => $existing
                ]);
            }

            $userChallenge = UserChallenge::create([
                'user_id' => $user->id,
                'challenge_id' => $challenge->id,
                'scheduled_time' => $request->scheduled_time,
                'task_id' => $request->task_id,
                'completed_days' => 0,
                'is_active' => true
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إضافة التحدي للمستخدم بنجاح',
                'data' => $userChallenge
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في إضافة التحدي للمستخدم:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في إضافة التحدي: '
            ], 500);
        }
    }

    /**
     * Get user's challenges with progress
     * 
     * @param int $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserChallenges($userId)
    {
        try {
            // نتجاهل معرف الرابط ونقرأ تحديات صاحب التوكن فقط
            $userId = $this->getAuthenticatedUser()?->id;
            $user = $userId ? User::find($userId) : null;
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير موجود'
                ], 404);
            }
            
            $userChallenges = UserChallenge::where('user_id', $userId)
                ->where('is_active', true)
                ->with('challenge')
                ->get();
            
            $data = $userChallenges->map(function ($uc) {
                $challenge = $uc->challenge;
                
                return [
                    'id' => $uc->id,
                    'challenge_id' => $uc->challenge_id,
                    'challenge_title' => $challenge ? $challenge->title : 'تحدي محذوف',
                    'category' => $challenge ? $challenge->category : 'general',
                    'tag' => $challenge ? $challenge->tag : '',
                    'completed_days' => $uc->completed_days ?? 0,
                    'scheduled_time' => $uc->scheduled_time,
                    'task_id' => $uc->task_id,
                    'user_id' => $uc->user_id,
                    'is_active' => $uc->is_active ?? true,
                    'created_at' => $uc->created_at,
                    'updated_at' => $uc->updated_at
                ];
            });
            
            return response()->json([
                'success' => true,
                'data' => $data
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في جلب تحديات المستخدم:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'userId' => $userId
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في جلب تحديات المستخدم: '
            ], 500);
        }
    }

    /**
     * Remove user challenge (delete from user_challenges)
     * 
     * @param int $challengeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function removeUserChallenge($challengeId)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }
            
            Log::info('محاولة إزالة التحدي من user_challenges', [
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'user_name' => $user->name
            ]);
            
            DB::beginTransaction();
            
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->first();
            
            if (!$userChallenge) {
                DB::rollBack();
                Log::warning('التحدي غير موجود في قائمة المستخدم', [
                    'user_id' => $user->id,
                    'challenge_id' => $challengeId
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود في قائمة المستخدم'
                ], 404);
            }

            $tasksDeleted = Task::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->delete();

            $remindersDeleted = Reminder::where('user_id', $user->id)
                ->whereHas('task', function($query) use ($challengeId) {
                    $query->where('challenge_id', $challengeId);
                })
                ->delete();
            
            Log::info("تم حذف {$tasksDeleted} مهمة و {$remindersDeleted} تذكير مرتبطة بالتحدي #{$challengeId}");

            $userChallenge->delete();
            
            DB::commit();
            
            Log::info("تم إزالة التحدي #{$challengeId} من user_challenges بنجاح", [
                'user_id' => $user->id,
                'challenge_id' => $challengeId,
                'tasks_deleted' => $tasksDeleted
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم إزالة التحدي وجميع المهام المرتبطة به بنجاح',
                'data' => [
                    'deleted' => true,
                    'challenge_id' => $challengeId,
                    'user_id' => $user->id,
                    'tasks_deleted' => $tasksDeleted
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('خطأ في إزالة التحدي:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'user_id' => $user->id ?? null,
                'challenge_id' => $challengeId
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في إزالة التحدي: '
            ], 500);
        }
    }

    /**
     * Get user progress for all challenges
     * 
     * @param int $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserProgress($userId)
    {
        try {
            // نتجاهل معرف الرابط ونقرأ تقدم صاحب التوكن فقط
            $userId = $this->getAuthenticatedUser()?->id;
            $user = $userId ? User::find($userId) : null;
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير موجود'
                ], 404);
            }
            
            $userChallenges = UserChallenge::where('user_id', $userId)
                ->where('is_active', true)
                ->get();
            
            $progress = [];
            foreach ($userChallenges as $uc) {
                $progress[$uc->challenge_id] = [
                    'completed_days' => $uc->completed_days ?? 0,
                    'is_added' => true,
                    'scheduled_time' => $uc->scheduled_time,
                    'task_id' => $uc->task_id,
                    'user_id' => $uc->user_id,
                ];
            }
            
            return response()->json([
                'success' => true,
                'data' => $progress
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'فشل في جلب تقدم المستخدم: '
            ], 500);
        }
    }

    /**
     * Update reminder time for a challenge
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
public function updateReminder(Request $request, $id)
{
    try {
        $user = $this->getAuthenticatedUser();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'المستخدم غير مسجل دخول'
            ], 401);
        }
        
        $request->validate([
            'scheduled_time' => 'required|string|max:20',
            'date' => 'nullable|date',
        ]);
        
        // ✅ استخدام التاريخ المرسل من الطلب
        $targetDate = $request->date ? Carbon::parse($request->date)->toDateString() : now()->toDateString();
        
        Log::info('⏰ تحديث تذكير', [
            'user_id' => $user->id,
            'challenge_id' => $id,
            'requested_date' => $request->date,
            'target_date' => $targetDate,
            'scheduled_time' => $request->scheduled_time
        ]);
        
        // ✅ البحث عن user_challenge بالتاريخ المحدد
        $userChallenge = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $id)
            ->whereDate('date', $targetDate)
            ->first();
        
        // ✅ إذا لم يوجد في التاريخ المحدد، نبحث عن أي سجل لهذا التحدي
        if (!$userChallenge) {
            Log::warning('⚠️ لم يتم العثور على التحدي بالتاريخ المحدد، محاولة البحث عن أي سجل', [
                'target_date' => $targetDate,
                'challenge_id' => $id,
                'user_id' => $user->id
            ]);
            
            // ✅ البحث عن أي سجل لهذا التحدي
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $id)
                ->first();
            
            if ($userChallenge) {
                // ✅ استخدام تاريخ السجل الموجود
                $targetDate = Carbon::parse($userChallenge->date)->toDateString();
                Log::info('📅 تم العثور على سجل بتاريخ: ' . $targetDate);
            } else {
                Log::error('❌ لم يتم العثور على أي سجل للتحدي', [
                    'challenge_id' => $id,
                    'user_id' => $user->id
                ]);
                
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود أو غير مضاف'
                ], 404);
            }
        }
        
        // ✅ تحديث وقت التذكير
        $userChallenge->scheduled_time = $request->scheduled_time;
        $userChallenge->save();
        
        Log::info('✅ تم تحديث التذكير', [
            'user_challenge_id' => $userChallenge->id,
            'date' => $targetDate,
            'scheduled_time' => $request->scheduled_time
        ]);
        
        // ✅ تحديث أو إنشاء التذكير في جدول reminders
        $task = Task::where('user_id', $user->id)
            ->where('challenge_id', $id)
            ->whereDate('date', $targetDate)
            ->first();
        
        if ($task) {
            $reminder = Reminder::where('task_id', $task->id)
                ->where('user_id', $user->id)
                ->first();
            
            $formattedTime = $this->formatTimeForReminder($request->scheduled_time);
            
            if ($formattedTime) {
                $reminderDateTime = Carbon::parse($targetDate)->setTimeFromTimeString($formattedTime);
                if ($reminderDateTime->isPast()) {
                    $reminderDateTime->addDay();
                }
                
                if ($reminder) {
                    $reminder->reminder_time = $reminderDateTime;
                    $reminder->is_sent = false;
                    $reminder->save();
                } else {
                    Reminder::create([
                        'user_id' => $user->id,
                        'task_id' => $task->id,
                        'reminder_time' => $reminderDateTime,
                        'sent_at' => null,
                        'is_sent' => false,
                    ]);
                }
            }
        }
        
        // ✅ إنشاء إشعار
        Notification::create([
            'user_id' => $user->id,
            'type' => 'reminder',
            'message' => "⏰ تم ضبط تذكير للتحدي",
            'data' => [
                'title' => "⏰ تم ضبط تذكير",
                'message' => "تم ضبط التذكير في الساعة {$request->scheduled_time} ليوم " . Carbon::parse($targetDate)->format('Y-m-d'),
                'challenge_id' => $id,
                'date' => $targetDate,
                'scheduled_time' => $request->scheduled_time
            ],
            'is_read' => false,
        ]);
        
        return response()->json([
            'success' => true,
            'data' => [
                'scheduled_time' => $userChallenge->scheduled_time,
                'date' => $targetDate
            ],
            'message' => 'تم تحديث وقت التذكير بنجاح ⏰'
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('❌ خطأ في تحديث التذكير:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'request' => $request->all()
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ في تحديث التذكير: '
        ], 500);
    }
}

public function complete($id, Request $request)
{
    try {
        $user = $this->getAuthenticatedUser();
        $date = $request->date;
        $dayIndex = $request->day_index;
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'يجب تسجيل الدخول أولاً'
            ], 401);
        }

        $userChallenge = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $id)
            ->where('date', $date)
            ->first();
        
        if (!$userChallenge) {
            return response()->json([
                'success' => false,
                'message' => 'التحدي غير موجود لهذا التاريخ'
            ]);
        }

        $userChallenge->completed_days = min($userChallenge->completed_days + 1, 7);
        $userChallenge->save();

        $userChallenge->touch();
        
        return response()->json([
            'success' => true,
            'message' => 'تم إكمال اليوم بنجاح',
            'data' => [
                'completed_days' => $userChallenge->completed_days,
                'date' => $date,
                'challenge_id' => $id
            ]
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}
    /**
     * Delete challenge permanently from library
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function permanentDelete($id)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }

            if ($user->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بحذف التحديات نهائياً'
                ], 403);
            }
            
            DB::beginTransaction();
            
            UserChallenge::where('challenge_id', $id)->delete();

            Task::where('challenge_id', $id)->delete();

            Reminder::where('task_id', function($query) use ($id) {
                $query->select('id')
                    ->from('tasks')
                    ->where('challenge_id', $id);
            })->delete();

            $challenge = Challenge::find($id);
            
            if (!$challenge) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود'
                ], 404);
            }
            
            $challengeTitle = $challenge->title;
            $challenge->delete();
            
            DB::commit();
            
            Log::info("تم حذف التحدي #{$id} نهائياً", [
                'admin_id' => $user->id,
                'challenge_title' => $challengeTitle
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'تم حذف التحدي نهائياً',
                'data' => [
                    'deleted' => true,
                    'challenge_id' => $id,
                    'title' => $challengeTitle
                ]
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في حذف التحدي نهائياً:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'challenge_id' => $id
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'فشل في حذف التحدي: '
            ], 500);
        }
    }

    /**
     * Update task_id in user_challenges
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateTaskId(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'challenge_id' => 'required|exists:challenges,id',
                'task_id' => 'required|exists:tasks,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first()
                ], 422);
            }

            // المستخدم من التوكن دائما؛ أي user_id من العميل يُتجاهل
            $user = $this->getAuthenticatedUser();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير مسجل دخول'
                ], 401);
            }

            if (!Task::where('user_id', $user->id)->whereKey($request->task_id)->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'المهمة غير موجودة'
                ], 404);
            }

            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $request->challenge_id)
                ->first();

            if (!$userChallenge) {
                return response()->json([
                    'success' => false,
                    'message' => 'التحدي غير موجود في مكتبة المستخدم'
                ], 404);
            }

            $userChallenge->task_id = $request->task_id;
            $userChallenge->save();

            Log::info("تم تحديث task_id للتحدي #{$request->challenge_id}", [
                'user_id' => $user->id,
                'task_id' => $request->task_id
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم تحديث task_id بنجاح',
                'data' => $userChallenge
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في تحديث task_id:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'فشل في تحديث task_id: '
            ], 500);
        }
    }

    /**
     * Map English category names to Arabic equivalents
     * 
     * @param string $category
     * @return string
     */
    private function mapCategoryToArabic($category)
    {
        $map = [
            'digital' => 'أوفلاين',
            'behavioral' => 'تطوير عادات',
            'inner' => 'دينية',
            'intellectual' => 'كتابة وتفكير',
            'physical' => 'صحة وجسد'
        ];
        return $map[$category] ?? 'العقل';
    }

    /**
     * Get Arabic tag from category
     * 
     * @param string $category
     * @return string
     */
    private function getCategoryTag($category)
    {
        $map = [
            'digital' => 'أوفلاين',
            'behavioral' => 'تطوير عادات',
            'inner' => 'دينية',
            'intellectual' => 'كتابة وتفكير',
            'physical' => 'صحة وجسد'
        ];
        return $map[$category] ?? 'عام';
    }

    /**
     * Format time string for reminder
     * 
     * @param string $timeStr
     * @return string|null
     */
    private function formatTimeForReminder($timeStr)
    {
        if (!$timeStr) return null;
        
        if (strpos($timeStr, 'ص') !== false || strpos($timeStr, 'م') !== false) {
            $parts = explode(' ', $timeStr);
            $timeParts = explode(':', $parts[0]);
            $hour = intval($timeParts[0]);
            $min = $timeParts[1] ?? '00';
            $period = $parts[1] ?? 'ص';
            
            if ($period === 'م' && $hour !== 12) $hour += 12;
            if ($period === 'ص' && $hour === 12) $hour = 0;
            
            return sprintf('%02d:%s:00', $hour, $min);
        } else {
            $formattedTime = $timeStr;
            if (substr_count($formattedTime, ':') === 1) {
                $formattedTime .= ':00';
            }
            return $formattedTime;
        }
    }

    /**
     * Update daily achievement based on completed tasks
     * 
     * @param int $userId
     * @return void
     */
    private function updateDailyAchievement($userId)
    {
        try {
            $today = Carbon::today()->toDateString();
            
            $totalTasks = Task::where('user_id', $userId)
                ->whereDate('date', $today)
                ->count();
            
            $completedTasks = Task::where('user_id', $userId)
                ->whereDate('date', $today)
                ->where('is_completed', true)
                ->count();

            $percentage = $totalTasks > 0 
                ? round(($completedTasks / $totalTasks) * 100) 
                : 0;

            $achievement = \App\Models\Achievement::updateOrCreate(
                [
                    'user_id' => $userId,
                    'date' => $today
                ],
                [
                    'percentage' => $percentage,
                    'category' => 'daily'
                ]
            );

            Log::info("تم تحديث الإنجاز اليومي", [
                'user_id' => $userId,
                'percentage' => $percentage,
                'completed_tasks' => $completedTasks,
                'total_tasks' => $totalTasks
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في تحديث الإنجاز اليومي:', [
                'user_id' => $userId,
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ]);
        }
    }

    public function addChallengeForDate(Request $request)
{
    try {
        $user = $this->getAuthenticatedUser();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated'
            ], 401);
        }
        
        $request->validate([
            'challenge_id' => 'required|exists:challenges,id',
            'date' => 'required|date',
            'scheduled_time' => 'nullable|string',
        ]);
        
        $challengeId = $request->challenge_id;
        $targetDate = Carbon::parse($request->date)->toDateString();
        $scheduledTime = $request->scheduled_time;
        
        Log::info('محاولة إضافة تحدي مع تذكير', [
            'challenge_id' => $challengeId,
            'target_date' => $targetDate,
            'scheduled_time' => $scheduledTime,
            'user_id' => $user->id
        ]);
        
        $formattedTime = null;
        if ($scheduledTime && $scheduledTime !== 'بدون' && $scheduledTime !== 'null') {
            if (strpos($scheduledTime, 'ص') !== false || strpos($scheduledTime, 'م') !== false) {
                $parts = explode(' ', $scheduledTime);
                $timeParts = explode(':', $parts[0]);
                $hour = intval($timeParts[0]);
                $min = $timeParts[1] ?? '00';
                $period = $parts[1] ?? 'ص';
                
                if ($period === 'م' && $hour !== 12) $hour += 12;
                if ($period === 'ص' && $hour === 12) $hour = 0;
                
                $formattedTime = sprintf('%02d:%s:00', $hour, $min);
            } else {
                $formattedTime = $scheduledTime;
                if (substr_count($formattedTime, ':') === 1) {
                    $formattedTime .= ':00';
                }
            }
        }
        
        DB::beginTransaction();
        
        $challenge = Challenge::find($challengeId);
        if (!$challenge) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Challenge not found'
            ], 404);
        }

        $existing = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->whereDate('date', $targetDate)
            ->first();
        
        if ($existing) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'هذا التحدي مضاف بالفعل ليوم ' . $targetDate
            ], 400);
        }

        $userChallenge = UserChallenge::create([
            'user_id' => $user->id,
            'challenge_id' => $challengeId,
            'date' => $targetDate,
            'scheduled_time' => $scheduledTime,
            'completed_days' => 0,
            'is_added' => true,
            'is_active' => true,
        ]);

        $task = Task::create([
            'user_id' => $user->id,
            'title' => $challenge->title,
            'category' => $this->mapCategoryToArabic($challenge->category),
            'date' => $targetDate,
            'time' => $formattedTime ?? '09:00:00',
            'note' => "تحدي من المكتبة: {$challenge->title} (تم إضافته ليوم {$targetDate})",
            'challenge_id' => $challengeId,
            'is_completed' => false,
        ]);
        
        Log::info('تم إنشاء المهمة', ['task_id' => $task->id]);

        $reminder = null;
        if ($scheduledTime && $scheduledTime !== 'بدون' && $scheduledTime !== 'null' && $formattedTime) {
            $reminderDateTime = Carbon::parse($targetDate)->setTimeFromTimeString($formattedTime);
            if ($reminderDateTime->isPast()) {
                $reminderDateTime->addDay();
            }
            
            $reminder = Reminder::create([
                'user_id' => $user->id,
                'task_id' => $task->id,
                'reminder_time' => $reminderDateTime,
                'sent_at' => null,
                'is_sent' => false,
            ]);
            
            Log::info('تم إنشاء التذكير', [
                'reminder_id' => $reminder->id,
                'task_id' => $task->id,
                'reminder_time' => $reminderDateTime
            ]);
        }
        
        DB::commit();
        
        return response()->json([
            'success' => true,
            'message' => 'تم إضافة التحدي ليوم ' . $targetDate . ($reminder ? ' مع تذكير' : ''),
            'data' => [
                'challenge' => $userChallenge,
                'task' => $task,
                'reminder' => $reminder,
                'target_date' => $targetDate
            ]
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('خطأ في إضافة التحدي:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}

   
public function removeChallengeForDate(Request $request)
{
    try {
        $user = $this->getAuthenticatedUser();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated'
            ], 401);
        }
        
        $request->validate([
            'challenge_id' => 'required|exists:challenges,id',
            'date' => 'required|date',
        ]);
        
        $challengeId = $request->challenge_id;
        $targetDate = Carbon::parse($request->date)->toDateString();
        
        Log::info('محاولة حذف تحدي من تاريخ', [
            'user_id' => $user->id,
            'user_name' => $user->name,
            'challenge_id' => $challengeId,
            'date' => $targetDate
        ]);
        
        DB::beginTransaction();
        
        $deleted = false;
        $tasksDeleted = 0;
        $userChallenge = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->whereDate('date', $targetDate)
            ->first();
        
        if ($userChallenge) {
            $userChallenge->delete();
            $deleted = true;
            Log::info('تم الحذف باستخدام whereDate');
        }

        if (!$deleted) {
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->where('date', 'LIKE', $targetDate . '%')
                ->first();
            
            if ($userChallenge) {
                $userChallenge->delete();
                $deleted = true;
                Log::info('تم الحذف باستخدام LIKE');
            }
        }
        
        if (!$deleted) {
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->whereRaw("DATE(date) = ?", [$targetDate])
                ->first();
            
            if ($userChallenge) {
                $userChallenge->delete();
                $deleted = true;
                Log::info('تم الحذف باستخدام whereRaw');
            }
        }

        if (!$deleted) {
            $userChallenges = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challengeId)
                ->get();
            
            if ($userChallenges->count() > 0) {
                foreach ($userChallenges as $uc) {
                    $uc->delete();
                }
                $deleted = true;
                Log::info('تم حذف جميع تواريخ هذا التحدي');
            }
        }
        
        $tasksDeleted += Task::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->whereDate('date', $targetDate)
            ->delete();
        
        $tasksDeleted += Task::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->where('date', 'LIKE', $targetDate . '%')
            ->delete();

        $tasksDeleted += Task::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->whereRaw("DATE(date) = ?", [$targetDate])
            ->delete();
        
        $remindersDeleted = Reminder::where('user_id', $user->id)
            ->whereHas('task', function($query) use ($challengeId, $targetDate) {
                $query->where('challenge_id', $challengeId)
                    ->where(function($q) use ($targetDate) {
                        $q->whereDate('date', $targetDate)
                            ->orWhere('date', 'LIKE', $targetDate . '%')
                            ->orWhereRaw("DATE(date) = ?", [$targetDate]);
                    });
            })
            ->delete();
        
        DB::commit();

        Log::info('اكتملت عملية الحذف (أو التحدي غير موجود)', [
            'user_id' => $user->id,
            'challenge_id' => $challengeId,
            'date' => $targetDate,
            'deleted' => $deleted,
            'tasks_deleted' => $tasksDeleted,
            'reminders_deleted' => $remindersDeleted
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'تم إزالة التحدي بنجاح',
            'data' => [
                'challenge_id' => $challengeId,
                'date' => $targetDate,
                'deleted' => $deleted,
                'tasks_deleted' => $tasksDeleted,
                'reminders_deleted' => $remindersDeleted
            ]
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        DB::rollBack();
        Log::error('خطأ في حذف التحدي:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
        
        return response()->json([
            'success' => true,
            'message' => 'تم إزالة التحدي بنجاح',
            'data' => [
                'challenge_id' => $request->challenge_id,
                'date' => $request->date,
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ]
        ]);
    }
}

    /**
     * Check if a challenge exists for a specific date
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkChallengeExists(Request $request)
    {
        try {
            $user = $this->getAuthenticatedUser();
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }
            
            $request->validate([
                'challenge_id' => 'required|exists:challenges,id',
                'date' => 'required|date',
            ]);
            
            $exists = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $request->challenge_id)
                ->whereDate('date', $request->date)
                ->exists();
            
            return response()->json([
                'success' => true,
                'exists' => $exists
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get all dates where a challenge is added for the user
     * 
     * @param int $challengeId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getChallengeDates(int $challengeId)
{
    try {
        $user = $this->getAuthenticatedUser();
        
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User not authenticated'
            ], 401);
        }
        
        $dates = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challengeId)
            ->where('is_active', true)
            ->orderBy('date', 'desc')
            ->get(['date', 'scheduled_time', 'completed_days']);

        $formattedDates = $dates->map(function ($item) {
            $date = Carbon::parse($item->date);
            
            return [
                'date' => $item->date,
                'date_formatted' => $date->toDateString(), 
                'date_display' => $date->translatedFormat('l، d F Y'), 
                'scheduled_time' => $item->scheduled_time,
                'completed_days' => $item->completed_days
            ];
        });
        
        Log::info('جلب التواريخ للتحدي', [
            'challenge_id' => $challengeId,
            'user_id' => $user->id,
            'count' => $formattedDates->count(),
            'dates' => $formattedDates->pluck('date')->toArray()
        ]);
        
        return response()->json([
            'success' => true,
            'dates' => $formattedDates,
            'count' => $formattedDates->count()
        ]);
        
    } catch (\Illuminate\Validation\ValidationException $e) {
        throw $e;
    } catch (\Exception $e) {
        Log::error('خطأ في جلب التواريخ:', [
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'challengeId' => $challengeId
        ]);
        
        return response()->json([
            'success' => false,
            'message' => 'حدث خطأ داخلي، حاول مرة أخرى'
        ], 500);
    }
}
}