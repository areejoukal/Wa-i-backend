<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Task;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Models\Challenge;
use App\Models\UserChallenge;
use App\Models\Notification;
use App\Models\Achievement;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class TaskController extends Controller
{
    /**
     * Get tasks with filtering by date, category, and status
     * Defaults to today's tasks if no date provided
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $query = Task::where('user_id', Auth::id());

            if ($request->has('date')) {
                $query->whereDate('date', $request->date);
            } else {
                $query->whereDate('date', today());
            }

            if ($request->has('category')) {
                $query->category($request->category);
            }

            if ($request->has('status')) {
                if ($request->status === 'completed') {
                    $query->where('is_completed', true);
                } elseif ($request->status === 'pending') {
                    $query->pending();
                }
            }

            $tasks = $query->orderBy('time')->get();

            return response()->json([
                'success' => true,
                'data' => $tasks,
                'meta' => [
                    'total' => $tasks->count(),
                    'completed' => $tasks->where('is_completed', true)->count(),
                    'pending' => $tasks->where('is_completed', false)->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب المهام',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get a single task by ID
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(int $id)
    {
        try {
            $task = Task::where('user_id', Auth::id())->findOrFail($id);

            $challengeData = null;
            if ($task->challenge_id) {
                $userChallenge = UserChallenge::where('user_id', Auth::id())
                    ->where('challenge_id', $task->challenge_id)
                    ->first();
                
                if ($userChallenge) {
                    $challengeData = [
                        'challenge_id' => $task->challenge_id,
                        'completed_days' => $userChallenge->completed_days,
                        'progress_percentage' => $userChallenge->getProgressPercentage(),
                        'is_complete' => $userChallenge->isComplete(),
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'data' => $task,
                'challenge' => $challengeData
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'المهمة غير موجودة',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 404);
        }
    }

    /**
     * Create a new task with automatic challenge linking
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'title' => 'required|string|max:255',
                'category' => 'nullable|string',
                'date' => 'required|date',
                'time' => 'nullable|string',
                'note' => 'nullable|string|max:500',
                'challenge_id' => 'nullable|exists:challenges,id'
            ]);

            // المالك دائما المستخدم المصادق؛ أي user_id من العميل يُتجاهل
            $userId = Auth::id();
            $time = $request->time;
            if ($time && strpos($time, ':') === false) {
                $time = '09:00:00';
            }
            if ($time && substr_count($time, ':') === 1) {
                $time .= ':00';
            }

            DB::beginTransaction();

            $task = Task::create([
                'user_id' => $userId,
                'title' => $request->title,
                'category' => $request->category ?? 'العقل',
                'date' => $request->date,
                'time' => $time ?? '09:00:00',
                'note' => $request->note,
                'challenge_id' => $request->challenge_id,
                'is_completed' => false
            ]);

            Log::info("تم إنشاء المهمة #{$task->id}: {$task->title} للمستخدم {$userId}");

            if ($request->challenge_id) {
                $this->linkTaskToUserChallenge($userId, $request->challenge_id, $task->id, $time);
            }

            $this->updateDailyAchievement($userId);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'تم إنشاء المهمة بنجاح',
                'data' => $task
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في إنشاء المهمة:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إنشاء المهمة: ',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Update an existing task
     * 
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, int $id)
    {
        try {
            $task = Task::where('user_id', Auth::id())->findOrFail($id);

            $validated = $request->validate([
                'title' => 'sometimes|string|max:255',
                'category' => 'sometimes|string',
                'date' => 'sometimes|date',
                'time' => 'nullable|string',
                'is_completed' => 'sometimes|boolean',
                'note' => 'nullable|string|max:500'
            ]);

            // البيانات المتحقق منها فقط؛ لا يمكن تغيير user_id أو challenge_id
            $task->update($validated);

            if ($request->has('is_completed')) {
                $this->updateDailyAchievement(Auth::id());
            }

            return response()->json([
                'success' => true,
                'message' => 'تم تحديث المهمة بنجاح',
                'data' => $task
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث المهمة',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Delete a task and optionally remove associated user challenge
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(int $id)
    {
        try {
            $task = Task::where('user_id', Auth::id())->findOrFail($id);
            
            $taskTitle = $task->title;
            $userId = $task->user_id;
            $challengeId = $task->challenge_id;
            
            DB::beginTransaction();

            $task->delete();
            Log::info("تم حذف المهمة #{$id}: {$taskTitle}");

            if ($challengeId) {
                $deleted = UserChallenge::where('user_id', $userId)
                    ->where('challenge_id', $challengeId)
                    ->delete();
                
                if ($deleted) {
                    Log::info("🗑️ تم حذف التحدي #{$challengeId} من user_challenges للمستخدم {$userId}");
                }
            } else {
                $challenge = Challenge::where('title', $taskTitle)->first();
                if ($challenge) {
                    $deleted = UserChallenge::where('user_id', $userId)
                        ->where('challenge_id', $challenge->id)
                        ->delete();
                    
                    if ($deleted) {
                        Log::info("تم حذف التحدي '{$taskTitle}' من user_challenges للمستخدم {$userId}");
                    }
                }
            }

            $this->updateDailyAchievement($userId);
            
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'تم حذف المهمة بنجاح'
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('خطأ في حذف المهمة:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في حذف المهمة: ',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Toggle task completion status (complete/uncomplete)
     * Updates user challenge progress and daily achievement
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleComplete(int $id)
    {
        try {
            $task = Task::where('user_id', Auth::id())->findOrFail($id);
            $task->is_completed = !$task->is_completed;
            $task->save();

            $userId = Auth::id();
            $isCompleted = $task->is_completed;

            $this->updateDailyAchievement($userId);

            if ($task->challenge_id) {
                $userChallenge = UserChallenge::where('user_id', $userId)
                    ->where('challenge_id', $task->challenge_id)
                    ->first();

                if ($userChallenge && $isCompleted) {
                    if ($userChallenge->completed_days < 7) {
                        $userChallenge->completed_days += 1;
                        $userChallenge->save();
                        
                        Log::info("تم زيادة completed_days للتحدي #{$task->challenge_id} إلى {$userChallenge->completed_days}");
                        
                        $this->createAchievementNotification($userId, $task->challenge_id, $userChallenge->completed_days);
                    }
                }
            }

            if ($isCompleted) {
                $this->createTaskCompleteNotification($userId, $task->title);
            }

            return response()->json([
                'success' => true,
                'message' => $isCompleted ? 'تم إكمال المهمة 🎉' : 'تم إلغاء إكمال المهمة',
                'data' => $task
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('خطأ في تبديل حالة المهمة:', [
                'message' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تبديل حالة المهمة: ',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get task statistics (total, completed, pending, completion rate, by category)
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function statistics()
    {
        try {
            $userId = Auth::id();
            $tasks = Task::where('user_id', $userId)->get();
            
            $stats = [
                'total' => $tasks->count(),
                'completed' => $tasks->where('is_completed', true)->count(),
                'pending' => $tasks->where('is_completed', false)->count(),
                'completion_rate' => $tasks->count() > 0 ? 
                    round(($tasks->where('is_completed', true)->count() / $tasks->count()) * 100, 1) : 0,
                'by_category' => $this->getCategoryStats($userId),
                'today' => Task::where('user_id', $userId)
                    ->whereDate('date', today())
                    ->count(),
                'overdue' => Task::where('user_id', $userId)
                    ->whereDate('date', '<', today())
                    ->where('is_completed', false)
                    ->count()
            ];

            return response()->json([
                'success' => true,
                'data' => $stats
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب إحصائيات المهام',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get today's tasks only
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTodayTasks(Request $request)
    {
        try {
            $today = today()->toDateString();
            
            $tasks = Task::where('user_id', Auth::id())
                ->whereDate('date', $today)
                ->orderBy('time', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $tasks,
                'meta' => [
                    'total' => $tasks->count(),
                    'completed' => $tasks->where('is_completed', true)->count(),
                    'pending' => $tasks->where('is_completed', false)->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب مهام اليوم',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get upcoming tasks (future dates, not completed)
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUpcomingTasks(Request $request)
    {
        try {
            $today = today()->toDateString();
            
            $tasks = Task::where('user_id', Auth::id())
                ->whereDate('date', '>', $today)
                ->where('is_completed', false)
                ->orderBy('date', 'asc')
                ->orderBy('time', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $tasks,
                'meta' => [
                    'total' => $tasks->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب المهام القادمة',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Get tasks for a specific user (admin only)
     * 
     * @param int $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserTasks($userId)
    {
        try {
            // لا يقرأ مهام غيره إلا الأدمن
            if ((int) $userId !== (int) Auth::id() && Auth::user()?->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بعرض مهام مستخدم آخر'
                ], 403);
            }

            $user = User::find($userId);
            
            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'المستخدم غير موجود'
                ], 404);
            }
            
            $tasks = Task::where('user_id', $userId)
                ->orderBy('created_at', 'desc')
                ->get();
            
            return response()->json([
                'success' => true,
                'data' => $tasks,
                'count' => $tasks->count()
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'فشل في جلب مهام المستخدم: '
            ], 500);
        }
    }

    /**
     * Get tasks for a specific date
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTasksByDate(Request $request)
    {
        try {
            $request->validate([
                'date' => 'required|date'
            ]);

            $date = $request->date;
            $tasks = Task::where('user_id', Auth::id())
                ->whereDate('date', $date)
                ->orderBy('time', 'asc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $tasks,
                'meta' => [
                    'total' => $tasks->count(),
                    'completed' => $tasks->where('is_completed', true)->count(),
                    'pending' => $tasks->where('is_completed', false)->count()
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب المهام',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    /**
     * Link a task to user_challenges
     */
    private function linkTaskToUserChallenge(int $userId, int $challengeId, int $taskId, ?string $time)
    {
        try {
            $userChallenge = UserChallenge::where('user_id', $userId)
                ->where('challenge_id', $challengeId)
                ->first();

            if ($userChallenge) {
                $userChallenge->task_id = $taskId;
                if ($time) {
                    $userChallenge->scheduled_time = $time;
                }
                $userChallenge->is_added = true;
                $userChallenge->is_active = true;
                $userChallenge->save();
                
                Log::info("🔗 تم تحديث task_id #{$taskId} في user_challenges للمستخدم {$userId}");
            } else {
                UserChallenge::create([
                    'user_id' => $userId,
                    'challenge_id' => $challengeId,
                    'task_id' => $taskId,
                    'scheduled_time' => $time,
                    'completed_days' => 0,
                    'is_added' => true,
                    'is_active' => true
                ]);
                
                Log::info("تم إنشاء سجل جديد في user_challenges للمستخدم {$userId} مع task_id #{$taskId}");
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في ربط المهمة بـ user_challenges:', [
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى',
                'userId' => $userId,
                'challengeId' => $challengeId,
                'taskId' => $taskId
            ]);
        }
    }

    /**
     * Update daily achievement based on completed tasks
     */
    private function updateDailyAchievement(int $userId)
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

            $achievement = Achievement::updateOrCreate(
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

    /**
     * Get category statistics
     */
    private function getCategoryStats(int $userId): array
    {
        $categories = [
            'العقل' => 0,
            'الجسد' => 0,
            'التركيز' => 0,
            'أوفلاين' => 0,
            'تطوير عادات' => 0,
            'دينية' => 0,
            'كتابة وتفكير' => 0,
            'صحة وجسد' => 0,
        ];

        $tasks = Task::where('user_id', $userId)->get();
        
        foreach ($tasks as $task) {
            $category = $task->category;
            if (isset($categories[$category])) {
                $categories[$category]++;
            } else {
                $categories[$category] = 1;
            }
        }

        return $categories;
    }

    /**
     * Create achievement notification
     */
    private function createAchievementNotification(int $userId, int $challengeId, int $completedDays)
    {
        try {
            $challenge = Challenge::find($challengeId);
            
            if (!$challenge) return;

            $title = $completedDays >= 7 
                ? "أنجزت التحدي: {$challenge->title}"
                : "يوم جديد في التحدي: {$challenge->title}";

            $message = $completedDays >= 7
                ? "تهانينا! أكملت 7 أيام من التحدي بنجاح!"
                : "أكملت يوم {$completedDays} من 7 في التحدي. استمر!";

            Notification::create([
                'user_id' => $userId,
                'type' => 'achievement',
                'message' => $message,
                'data' => [
                    'title' => $title,
                    'message' => $message,
                    'challenge_id' => $challengeId,
                    'completed_days' => $completedDays,
                    'is_complete' => $completedDays >= 7
                ],
                'is_read' => false,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في إنشاء إشعار الإنجاز:', ['error' => 'حدث خطأ داخلي، حاول مرة أخرى']);
        }
    }

    /**
     * Create task complete notification
     */
    private function createTaskCompleteNotification(int $userId, string $taskTitle)
    {
        try {
            Notification::create([
                'user_id' => $userId,
                'type' => 'task',
                'message' => "تم إكمال: {$taskTitle}",
                'data' => [
                    'title' => "تم إكمال المهمة",
                    'message' => "أحسنت! أكملت المهمة: {$taskTitle} 🎉",
                    'task_title' => $taskTitle,
                    'action' => 'complete'
                ],
                'is_read' => false,
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::warning('فشل في إنشاء إشعار إكمال المهمة:', ['error' => 'حدث خطأ داخلي، حاول مرة أخرى']);
        }
    }
}