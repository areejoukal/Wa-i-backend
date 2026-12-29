<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Task;
use App\Models\Mood;

class DashboardController extends Controller
{
    /**
     * لوحة الإحصائيات للأدمن فقط؛ أي مستخدم عادي يأخذ 403.
     */
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            if ($request->user()?->role !== 'admin') {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح لك بالوصول إلى لوحة الإدارة'
                ], 403);
            }

            return $next($request);
        });
    }

    /**
     * Get main dashboard data with user, task, and mood counts
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $totalUsers = User::count();
        $totalTasks = Task::count();
        $totalMoods = Mood::count();

        return response()->json([
            'success' => true,
            'message' => 'Dashboard data retrieved successfully',
            'data' => [
                'total_users' => $totalUsers,
                'total_tasks' => $totalTasks,
                'total_moods' => $totalMoods,
            ]
        ]);
    }

     /**
     * Get dashboard statistics including task completion rate
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function statistics()
    {
        $totalUsers = User::count();
        $totalTasks = Task::count();
        $totalMoods = Mood::count();

        $completedTasks = Task::where('is_completed', true)->count();
        $taskCompletionRate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 2) : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'users' => $totalUsers,
                'tasks' => $totalTasks,
                'moods' => $totalMoods,
                'task_completion_rate' => $taskCompletionRate,
                'weekly_mood' => [],
            ]
        ]);
    }

    /**
     * Get analytics data for admin (user growth, activity, popular features)
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAnalytics()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user_growth' => [],
                'activity_heatmap' => [],
                'popular_features' => [
                    'tasks' => Task::count(),
                    'moods' => Mood::count(),
                ],
            ]
        ]);
    }

    /**
     * Get reports data (active users statistics)
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getReports()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'daily_active_users' => 0,
                'weekly_active_users' => 0,
                'monthly_active_users' => 0,
                'most_active_users' => [],
            ]
        ]);
    }
}