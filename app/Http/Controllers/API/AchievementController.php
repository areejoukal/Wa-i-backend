<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Achievement;
use App\Models\Task;
use App\Models\Mood;
use App\Models\User;

class AchievementController extends Controller
{
    //Retrieve weekly achievements data with statistics and user badges
    public function getWeeklyData(Request $request)
    {
        try {
            $user = Auth::user();
            $weekStart = now()->startOfWeek();
            $weekEnd = now()->endOfWeek();

            $achievements = Achievement::where('user_id', $user->id)
                ->whereBetween('date', [$weekStart->toDateString(), $weekEnd->toDateString()])
                ->orderBy('date', 'desc')
                ->get();

            $totalTasks = Task::where('user_id', $user->id)->count();
            $completedTasks = Task::where('user_id', $user->id)
                ->where('is_completed', true)
                ->count();
            
            $totalMoods = Mood::where('user_id', $user->id)->count();

            $overallCompletionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 2) : 0;

            $weeklyAverage = $achievements->avg('percentage') ?? 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'achievements' => $achievements,
                    'weekly_stats' => [
                        'weekly_average' => round($weeklyAverage, 2),
                        'total_achievements' => $achievements->count(),
                        'tasks_completed' => $completedTasks,
                        'total_tasks' => $totalTasks,
                        'completion_rate' => $overallCompletionRate,
                        'moods_logged' => $totalMoods,
                        'week_start' => $weekStart->toDateString(),
                        'week_end' => $weekEnd->toDateString(),
                    ],
                    'badges' => $this->getUserBadges($user)
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب بيانات الإنجازات',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    //Create a new achievement record for the authenticated user
    public function store(Request $request)
    {
        try {
            $request->validate([
                'percentage' => 'required|integer|min:0|max:100',
                'category' => 'nullable|string|max:50',
                'date' => 'nullable|date',
            ]);

            $date = $request->date ?? now()->toDateString();

            $existing = Achievement::where('user_id', Auth::id())
                ->where('date', $date)
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => false,
                    'message' => 'يوجد إنجاز مسجل لهذا التاريخ بالفعل'
                ], 422);
            }

            $achievement = Achievement::create([
                'user_id' => Auth::id(),
                'date' => $date,
                'percentage' => $request->percentage,
                'category' => $request->category ?? 'daily',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم إضافة الإنجاز بنجاح 🎉',
                'data' => $achievement
            ], 201);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في إضافة الإنجاز',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    //Fetch comprehensive statistics including achievements, tasks, and category distribution
    public function getStatistics(Request $request)
    {
        try {
            $user = Auth::user();
            
            $totalAchievements = Achievement::where('user_id', $user->id)->count();
            $averagePercentage = Achievement::where('user_id', $user->id)->avg('percentage') ?? 0;
            
            $recentAchievements = Achievement::where('user_id', $user->id)
                ->orderBy('date', 'desc')
                ->limit(7)
                ->get();

            $totalTasks = Task::where('user_id', $user->id)->count();
            $completedTasks = Task::where('user_id', $user->id)
                ->where('is_completed', true)
                ->count();
            
            $completionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 2) : 0;

            $categoryDistribution = Achievement::where('user_id', $user->id)
                ->selectRaw('category, count(*) as count, avg(percentage) as avg_percentage')
                ->groupBy('category')
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_achievements' => $totalAchievements,
                    'average_percentage' => round($averagePercentage, 2),
                    'recent_achievements' => $recentAchievements,
                    'task_stats' => [
                        'completed' => $completedTasks,
                        'total' => $totalTasks,
                        'rate' => $completionRate,
                    ],
                    'category_distribution' => $categoryDistribution,
                    'badges' => $this->getUserBadges($user)
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب إحصائيات الإنجازات',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    //Retrieve complete achievement history for the authenticated user
    public function getHistory(Request $request)
    {
        try {
            $user = Auth::user();
            
            $achievements = Achievement::where('user_id', $user->id)
                ->orderBy('date', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $achievements,
                'meta' => [
                    'total' => $achievements->count(),
                    'average' => round($achievements->avg('percentage') ?? 0, 2)
                ]
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب تاريخ الإنجازات',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }

    //Update an existing achievement record
    public function update(Request $request, int $id)
    {
        try {
            $achievement = Achievement::where('user_id', Auth::id())->findOrFail($id);

            $validated = $request->validate([
                'percentage' => 'sometimes|integer|min:0|max:100',
                'category' => 'sometimes|string|max:50',
                'date' => 'sometimes|date',
            ]);

            // البيانات المتحقق منها فقط؛ لا يمكن تغيير user_id
            $achievement->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'تم تحديث الإنجاز بنجاح',
                'data' => $achievement
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تحديث الإنجاز',
                'error' => 'حدث خطأ داخلي، حاول مرة أخرى'
            ], 500);
        }
    }


    //Delete an achievement record owned by the authenticated user
    public function destroy(int $id)
    {
        $deleted = Achievement::where('user_id', Auth::id())->whereKey($id)->delete();

        if (!$deleted) {
            return response()->json([
                'success' => false,
                'message' => 'الإنجاز غير موجود'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'تم حذف الإنجاز بنجاح'
        ]);
    }

    //Generate achievement badges based on user activity and performance
    private function getUserBadges(User $user): array
    {
        $badges = [];

        $totalAchievements = Achievement::where('user_id', $user->id)->count();
        $avgPercentage = Achievement::where('user_id', $user->id)->avg('percentage') ?? 0;
        
        $totalTasks = Task::where('user_id', $user->id)->count();
        $completedTasks = Task::where('user_id', $user->id)
            ->where('is_completed', true)
            ->count();

        if ($totalAchievements >= 7) {
            $badges[] = [
                'name' => 'ملتزم أسبوعي',
                'description' => 'سجلت إنجازات لمدة 7 أيام',
                'icon' => ''
            ];
        }

        if ($totalAchievements >= 30) {
            $badges[] = [
                'name' => 'ملتزم شهري',
                'description' => 'سجلت إنجازات لمدة 30 يوم',
                'icon' => ''
            ];
        }

        if ($avgPercentage >= 80) {
            $badges[] = [
                'name' => 'متميز',
                'description' => 'متوسط إنجازك أكثر من 80%',
                'icon' => ''
            ];
        }

        if ($completedTasks >= 10) {
            $badges[] = [
                'name' => 'منتج',
                'description' => 'أكملت 10 مهام',
                'icon' => ''
            ];
        }

        if ($completedTasks >= 50) {
            $badges[] = [
                'name' => 'منتج محترف',
                'description' => 'أكملت 50 مهمة',
                'icon' => ''
            ];
        }

        $totalMoods = Mood::where('user_id', $user->id)->count();
        if ($totalMoods >= 7) {
            $badges[] = [
                'name' => 'واعي',
                'description' => 'سجلت مزاجك لمدة أسبوع',
                'icon' => ''
            ];
        }

        // شارة البداية
        if (count($badges) == 0) {
            $badges[] = [
                'name' => 'بداية واعدة',
                'description' => 'بدأت رحلتك مع وعي',
                'icon' => ''
            ];
        }

        return $badges;
    }
}