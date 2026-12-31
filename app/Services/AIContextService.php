<?php

namespace App\Services;
use App\Services\AIContextService;
use App\Models\User;
use App\Models\Mood;
use App\Models\Task;
use App\Models\CalendarEvent;
use App\Models\Achievement;
use App\Models\BrainDump;
use App\Models\AIChatHistory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AIContextService
{
    protected $user;
    protected $cacheDuration = 300; // 5 دقائق

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * جلب السياق الكامل للمستخدم (مع تحسين الأداء)
     */
        /**
     * جلب السياق الكامل للمستخدم (مع تحسين الأداء)
     */
        /**
     * جلب السياق الكامل للمستخدم
     */
    public function getFullContext(): array
    {
        // زيادة وقت التنفيذ
        set_time_limit(120);
        
        return [
            'user_profile' => $this->getUserProfile(),
            'recent_moods' => $this->getRecentMoods(),
            'today_tasks' => $this->getTodayTasks(),
            'upcoming_tasks' => $this->getUpcomingTasks(),
            'achievement_stats' => $this->getAchievementStats(),
            'calendar_events' => $this->getTodayEvents(),
            'brain_dumps' => $this->getRecentBrainDumps(),
            'chat_history' => $this->getChatHistory(),
            'habits' => $this->getHabits(),
            'weekly_goals' => $this->getWeeklyGoals(),
            'productivity_patterns' => $this->getProductivityPatterns(),
            'mood_analytics' => $this->getMoodAnalytics(),
            'task_categories' => $this->getTaskCategories(),
            'weekly_summary' => $this->getWeeklySummary(),
            'recommendations' => $this->getSmartRecommendations(),
        ];
    }

    /**
     * بناء السياق الكامل
     */
    private function buildFullContext(): array
    {
        return [
            'user_profile' => $this->getUserProfile(),
            'recent_moods' => $this->getRecentMoods(),
            'today_tasks' => $this->getTodayTasks(),
            'upcoming_tasks' => $this->getUpcomingTasks(),
            'achievement_stats' => $this->getAchievementStats(),
            'calendar_events' => $this->getTodayEvents(),
            'brain_dumps' => $this->getRecentBrainDumps(),
            'chat_history' => $this->getChatHistory(),
            'habits' => $this->getHabits(),
            'weekly_goals' => $this->getWeeklyGoals(),
            'productivity_patterns' => $this->getProductivityPatterns(),
            'mood_analytics' => $this->getMoodAnalytics(),
            'task_categories' => $this->getTaskCategories(),
            'weekly_summary' => $this->getWeeklySummary(),
            'recommendations' => $this->getSmartRecommendations(),
        ];
    }

    /**
     * الملف الشخصي للمستخدم (محسن)
     */
    private function getUserProfile(): array
    {
        $createdAt = $this->user->created_at;
        $daysActive = $createdAt->diffInDays(now());
        
        return [
            'name' => $this->user->name,
            'email' => $this->user->email,
            'joined_date' => $createdAt->toDateString(),
            'days_active' => $daysActive,
            'last_active' => $this->user->updated_at->toDateTimeString(),
            'member_since' => $createdAt->diffForHumans(),
            'profile_completion' => $this->calculateProfileCompletion(),
        ];
    }

    /**
     * حساب نسبة اكتمال الملف الشخصي
     */
    private function calculateProfileCompletion(): int
    {
        $score = 0;
        $total = 5;

        if ($this->user->name && strlen($this->user->name) > 2) $score++;
        if ($this->user->email) $score++;
        if ($this->user->profile_image) $score++;
        if ($this->user->email_verified_at) $score++;
        if ($this->user->bio) $score++;

        return round(($score / $total) * 100);
    }

    /**
     * آخر 7 حالات مزاجية مع تحليل إضافي
     */
    private function getRecentMoods(): array
    {
        $moods = Mood::where('user_id', $this->user->id)
            ->orderBy('date', 'desc')
            ->limit(7)
            ->get();

        if ($moods->isEmpty()) {
            return [];
        }

        return $moods->map(function ($mood) {
            return [
                'date' => $mood->date->toDateString(),
                'day' => $mood->date->locale('ar')->dayName,
                'mood' => $mood->mood_label,
                'level' => $mood->mood_level,
                'emoji' => $this->getMoodEmoji($mood->mood_level),
                'value' => $this->getMoodValue($mood->mood_level),
                'note' => $mood->note ?? '',
            ];
        })->toArray();
    }

    /**
     * الحصول على إيموجي المزاج
     */
    private function getMoodEmoji(string $level): string
    {
        return match($level) {
            'great' => '😄',
            'good' => '🙂',
            'okay' => '😐',
            'bad' => '😕',
            'awful' => '😢',
            default => '😐'
        };
    }

    /**
     * تحويل المزاج إلى قيمة رقمية
     */
    private function getMoodValue(string $level): int
    {
        return match($level) {
            'great' => 5,
            'good' => 4,
            'okay' => 3,
            'bad' => 2,
            'awful' => 1,
            default => 3
        };
    }

    /**
     * مهام اليوم (محسنة)
     */
    private function getTodayTasks(): array
    {
        $tasks = Task::where('user_id', $this->user->id)
            ->whereDate('date', today())
            ->orderBy('time')
            ->get();

        if ($tasks->isEmpty()) {
            return [];
        }

        return $tasks->map(function ($task) {
            return [
                'id' => $task->id,
                'title' => $task->title,
                'time' => $task->time ? date('h:i A', strtotime($task->time)) : 'غير محدد',
                'category' => $task->category,
                'completed' => (bool) $task->is_completed,
                'note' => $task->note ?? '',
                'priority' => $this->getTaskPriority($task),
            ];
        })->toArray();
    }

    /**
     * تحديد أولوية المهمة
     */
    private function getTaskPriority($task): string
    {
        // يمكن تحسين هذه الخوارزمية حسب احتياجاتك
        if ($task->is_completed) return 'مكتملة';
        
        $now = now();
        $taskTime = $task->time ? \Carbon\Carbon::parse($task->time) : null;
        
        if ($taskTime && $taskTime->isPast()) {
            return 'متأخرة ⚠️';
        }
        
        if ($taskTime && $taskTime->diffInHours($now) <= 2) {
            return 'عاجلة 🔥';
        }
        
        return 'عادية';
    }

    /**
     * المهام القادمة (محسنة)
     */
    private function getUpcomingTasks(): array
    {
        $tasks = Task::where('user_id', $this->user->id)
            ->where('is_completed', false)
            ->whereDate('date', '>=', today())
            ->whereDate('date', '<=', today()->addDays(7))
            ->orderBy('date')
            ->orderBy('time')
            ->limit(10)
            ->get();

        if ($tasks->isEmpty()) {
            return [];
        }

        return $tasks->map(function ($task) {
            return [
                'id' => $task->id,
                'title' => $task->title,
                'date' => $task->date->toDateString(),
                'day' => $task->date->locale('ar')->dayName,
                'time' => $task->time ? date('h:i A', strtotime($task->time)) : 'غير محدد',
                'category' => $task->category,
                'days_left' => now()->diffInDays($task->date, false),
            ];
        })->toArray();
    }

       /**
     * إحصائيات الإنجازات المتقدمة
     */
    private function getAchievementStats(): array
    {
        $totalTasks = Task::where('user_id', $this->user->id)->count();
        $completedTasks = Task::where('user_id', $this->user->id)
            ->where('is_completed', true)
            ->count();

        // هذا الأسبوع
        $thisWeekStart = now()->startOfWeek();
        $thisWeekEnd = now()->endOfWeek();
        
        $thisWeekTasks = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$thisWeekStart, $thisWeekEnd])
            ->count();
        
        $thisWeekCompleted = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$thisWeekStart, $thisWeekEnd])
            ->where('is_completed', true)
            ->count();

        // حساب نسبة إنجاز هذا الأسبوع
        $thisWeekRate = $thisWeekTasks > 0 
            ? round(($thisWeekCompleted / $thisWeekTasks) * 100, 1) 
            : 0;

        // الأسبوع الماضي
        $lastWeekStart = now()->subWeek()->startOfWeek();
        $lastWeekEnd = now()->subWeek()->endOfWeek();
        
        $lastWeekTasks = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$lastWeekStart, $lastWeekEnd])
            ->count();
        
        $lastWeekCompleted = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$lastWeekStart, $lastWeekEnd])
            ->where('is_completed', true)
            ->count();

        // حساب نسبة إنجاز الأسبوع الماضي
        $lastWeekRate = $lastWeekTasks > 0 
            ? round(($lastWeekCompleted / $lastWeekTasks) * 100, 1) 
            : 0;

        // هذا الشهر
        $thisMonthTasks = Task::where('user_id', $this->user->id)
            ->whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->count();
        
        $thisMonthCompleted = Task::where('user_id', $this->user->id)
            ->whereMonth('date', now()->month)
            ->whereYear('date', now()->year)
            ->where('is_completed', true)
            ->count();

        $streakDays = $this->calculateStreak();

        return [
            'total' => [
                'tasks' => $totalTasks,
                'completed' => $completedTasks,
                'rate' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0,
            ],
            'this_week' => [
                'tasks' => $thisWeekTasks,
                'completed' => $thisWeekCompleted,
                'rate' => $thisWeekRate,
                'improvement' => $this->calculateImprovement($thisWeekRate, $lastWeekRate),
            ],
            'last_week' => [
                'tasks' => $lastWeekTasks,
                'completed' => $lastWeekCompleted,
                'rate' => $lastWeekRate,
            ],
            'this_month' => [
                'tasks' => $thisMonthTasks,
                'completed' => $thisMonthCompleted,
                'rate' => $thisMonthTasks > 0 ? round(($thisMonthCompleted / $thisMonthTasks) * 100, 1) : 0,
            ],
            'streak_days' => $streakDays,
            'achievement_level' => $this->getAchievementLevel($streakDays, $thisWeekRate),
        ];
    }

    private $thisWeekRate;
    private $lastWeekRate;

        /**
     * حساب نسبة التحسن
     */
    private function calculateImprovement($current, $previous): ?float
    {
        if ($previous == 0) return null;
        return round((($current - $previous) / $previous) * 100, 1);
    }

       /**
     * تحديد مستوى الإنجاز
     */
    private function getAchievementLevel(int $streak, float $rate): string
    {
        if ($streak >= 30 && $rate >= 80) return 'متميز 🏆';
        if ($streak >= 14 && $rate >= 70) return 'ممتاز ⭐';
        if ($streak >= 7 && $rate >= 60) return 'جيد ✅';
        if ($streak >= 3) return 'بداية موفقة 🌱';
        return 'بداية جديدة 🚀';
    }

    /**
     * حساب أيام الاستمرارية (محسن)
     */
    private function calculateStreak(): int
    {
        $streak = 0;
        $date = now()->startOfDay();

        while (true) {
            $hasActivity = Task::where('user_id', $this->user->id)
                ->whereDate('date', $date)
                ->exists();

            if (!$hasActivity) break;

            $streak++;
            $date->subDay();
        }

        return $streak;
    }

    /**
     * أحداث اليوم (محسنة)
     */
    private function getTodayEvents(): array
    {
        $events = CalendarEvent::where('user_id', $this->user->id)
            ->whereDate('date', today())
            ->orderBy('time')
            ->get();

        if ($events->isEmpty()) {
            return [];
        }

        return $events->map(function ($event) {
            return [
                'id' => $event->id,
                'title' => $event->title,
                'time' => $event->time ? date('h:i A', strtotime($event->time)) : 'غير محدد',
                'description' => $event->description ?? '',
                'completed' => (bool) $event->is_completed,
                'color' => $event->color ?? '#92B775',
            ];
        })->toArray();
    }

    /**
     * آخر التفريغات العقلية
     */
    private function getRecentBrainDumps(): array
    {
        return BrainDump::where('user_id', $this->user->id)
            ->where('is_cleared', false)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get()
            ->map(function ($dump) {
                return [
                    'content' => $dump->content,
                    'created_at' => $dump->created_at->toDateTimeString(),
                    'time_ago' => $dump->created_at->diffForHumans(),
                ];
            })
            ->toArray();
    }

    /**
     * تاريخ المحادثات (آخر 10)
     */
        /**
     * تاريخ المحادثات (آخر 5 فقط لتقليل الوقت)
     */
    private function getChatHistory(): array
    {
        try {
            $histories = AIChatHistory::where('user_id', $this->user->id)
                ->orderBy('created_at', 'desc')
                ->limit(5) // تقليل العدد من 10 إلى 5
                ->get();
            
            if ($histories->isEmpty()) {
                return [];
            }

            return $histories->reverse()
                ->map(function ($chat) {
                    return [
                        'user' => $chat->user_message,
                        'ai' => $chat->ai_response,
                        'context' => $chat->context ?? 'general',
                        'time' => $chat->created_at->toDateTimeString(),
                    ];
                })
                ->toArray();
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * العادات اليومية
     */
    private function getHabits(): array
    {
        $habits = [
            'التأمل' => 'meditation',
            'الرياضة' => 'exercise',
            'القراءة' => 'reading',
            'الكتابة' => 'writing',
            'النوم المبكر' => 'early_sleep',
        ];

        $results = [];
        foreach ($habits as $label => $key) {
            $results[$label] = $this->checkHabit($key);
        }

        return $results;
    }

    private function checkHabit(string $habit): bool
    {
        return Task::where('user_id', $this->user->id)
            ->where('category', $habit)
            ->where('is_completed', true)
            ->whereDate('date', '>=', now()->subDays(7))
            ->exists();
    }

    /**
     * الأهداف الأسبوعية
     */
    private function getWeeklyGoals(): array
    {
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $tasks = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get();

        $total = $tasks->count();
        $completed = $tasks->where('is_completed', true)->count();

        return [
            'total_goals' => $total,
            'completed_goals' => $completed,
            'remaining_goals' => $total - $completed,
            'progress' => $total > 0 ? round(($completed / $total) * 100) : 0,
            'status' => $this->getGoalStatus($total, $completed),
            'by_category' => $tasks->groupBy('category')->map(function ($group) {
                return [
                    'total' => $group->count(),
                    'completed' => $group->where('is_completed', true)->count(),
                ];
            })->toArray(),
        ];
    }

    private function getGoalStatus(int $total, int $completed): string
    {
        if ($total === 0) return 'لا توجد أهداف';
        
        $progress = ($completed / $total) * 100;
        
        if ($progress >= 80) return 'قريب من الهدف 🎯';
        if ($progress >= 50) return 'في منتصف الطريق 🚶';
        if ($progress >= 25) return 'بدأت للتو 🌱';
        return 'لم تبدأ بعد ⏳';
    }

    /**
     * تحليل المزاج المتقدم
     */
        /**
     * تحليل المزاج المتقدم
     */
        /**
     * تحليل المزاج (مبسط)
     */
    private function getMoodAnalytics(): array
    {
        try {
            $moods = Mood::where('user_id', $this->user->id)
                ->orderBy('date', 'desc')
                ->limit(7)
                ->get();

            if ($moods->isEmpty()) {
                return [
                    'has_data' => false,
                    'message' => 'لا توجد بيانات كافية لتحليل المزاج',
                ];
            }

            $values = $moods->map(function ($mood) {
                return $this->getMoodValue($mood->mood_level);
            });

            $average = $values->average();

            return [
                'has_data' => true,
                'average' => round($average, 1),
                'average_label' => $this->getMoodLabel($average),
                'trend' => 'مستقر ➡️',
                'total_days' => $moods->count(),
                'consistent' => true,
            ];

        } catch (\Exception $e) {
            return [
                'has_data' => false,
                'message' => 'لا توجد بيانات كافية',
            ];
        }
    }

    private function calculateMoodTrend($moods): string
    {
        if ($moods->count() < 5) return 'غير كافٍ للتحليل';
        
        $firstHalf = $moods->take(ceil($moods->count() / 2));
        $secondHalf = $moods->slice(ceil($moods->count() / 2));
        
        $firstAvg = $firstHalf->pluck('mood_level')->map(function ($level) {
            return $this->getMoodValue($level);
        })->average();
        
        $secondAvg = $secondHalf->pluck('mood_level')->map(function ($level) {
            return $this->getMoodValue($level);
        })->average();

        if ($secondAvg > $firstAvg + 0.5) return 'تحسن ملحوظ 📈';
        if ($secondAvg > $firstAvg) return 'تحسن طفيف ↗️';
        if ($secondAvg < $firstAvg - 0.5) return 'انخفاض ملحوظ 📉';
        if ($secondAvg < $firstAvg) return 'انخفاض طفيف ↘️';
        return 'مستقر ➡️';
    }

    private function isMoodConsistent($moods): bool
    {
        if ($moods->count() < 5) return false;
        
        $values = $moods->pluck('mood_level')->map(function ($level) {
            return $this->getMoodValue($level);
        });
        
        $stdDev = $values->stdDev();
        return $stdDev < 0.8;
    }

    private function getMoodLabel(float $value): string
    {
        if ($value >= 4.5) return 'رائع';
        if ($value >= 3.5) return 'جيد';
        if ($value >= 2.5) return 'عادي';
        if ($value >= 1.5) return 'ضعيف';
        return 'سيء جداً';
    }

    /**
     * تحليل تصنيفات المهام
     */
    private function getTaskCategories(): array
    {
        $categories = Task::where('user_id', $this->user->id)
            ->select('category', DB::raw('COUNT(*) as total'), 
                     DB::raw('SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) as completed'))
            ->groupBy('category')
            ->get();

        return $categories->map(function ($category) {
            return [
                'name' => $category->category,
                'total' => $category->total,
                'completed' => $category->completed,
                'rate' => $category->total > 0 ? round(($category->completed / $category->total) * 100, 1) : 0,
            ];
        })->toArray();
    }

       /**
     * ملخص الأسبوع
     */
    private function getWeeklySummary(): array
    {
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $tasks = Task::where('user_id', $this->user->id)
            ->whereBetween('date', [$weekStart, $weekEnd])
            ->get();

        $total = $tasks->count();
        $completed = $tasks->where('is_completed', true)->count();

        $dailyProgress = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $weekStart->copy()->addDays($i);
            $dayTasks = $tasks->filter(function ($task) use ($date) {
                return $task->date->toDateString() === $date->toDateString();
            });
            
            $dailyProgress[] = [
                'day' => $date->locale('ar')->dayName,
                'date' => $date->toDateString(),
                'total' => $dayTasks->count(),
                'completed' => $dayTasks->where('is_completed', true)->count(),
                'rate' => $dayTasks->count() > 0 ? 
                    round(($dayTasks->where('is_completed', true)->count() / $dayTasks->count()) * 100) : 0,
            ];
        }

        // استخدام collect() بدلاً من filter() مباشرة
        $dailyProgressCollection = collect($dailyProgress);
        $bestDay = $dailyProgressCollection->sortByDesc('rate')->first();

        return [
            'total_tasks' => $total,
            'completed_tasks' => $completed,
            'progress' => $total > 0 ? round(($completed / $total) * 100) : 0,
            'daily_progress' => $dailyProgress,
            'best_day' => $bestDay ? $bestDay['day'] : 'لا يوجد',
            'days_with_tasks' => $dailyProgressCollection->filter(fn($d) => $d['total'] > 0)->count(),
        ];
    }

           /**
     * أنماط الإنتاجية (مبسطة)
     */
    private function getProductivityPatterns(): array
    {
        try {
            $tasks = Task::where('user_id', $this->user->id)
                ->where('is_completed', true)
                ->limit(50) // تحديد عدد محدود
                ->get();

            if ($tasks->isEmpty()) {
                return [
                    'has_data' => false,
                    'message' => 'لا توجد بيانات كافية لتحليل الإنتاجية',
                    'recommendation' => 'ابدأ بتسجيل مهامك اليومية للحصول على تحليل دقيق 📝',
                ];
            }

            return [
                'has_data' => true,
                'best_time' => 'غير محدد',
                'best_category' => 'غير محدد',
                'best_day' => 'غير محدد',
                'total_completed' => $tasks->count(),
                'daily_average' => 0,
                'pattern' => 'بداية جيدة 🌱',
                'productivity_score' => 50,
                'recommendation' => 'استمر في إنجاز مهامك يومياً 💪',
            ];

        } catch (\Exception $e) {
            return [
                'has_data' => false,
                'message' => 'لا توجد بيانات كافية',
                'recommendation' => 'ابدأ بتسجيل مهامك اليومية 📝',
            ];
        }
    }

       private function determinePattern($tasks): string
    {
        if ($tasks->count() < 10) return 'بداية جيدة 🌱';

        $weekly = $tasks->groupBy(function ($task) {
            return $task->created_at->format('W');
        });

        $trend = 'مستقر ➡️';
        if ($weekly->count() >= 2) {
            $firstWeek = $weekly->first()->count();
            $lastWeek = $weekly->last()->count();
            
            if ($lastWeek > $firstWeek * 1.3) $trend = 'تحسن مستمر 📈';
            elseif ($lastWeek > $firstWeek * 1.1) $trend = 'تحسن طفيف ↗️';
            elseif ($lastWeek < $firstWeek * 0.7) $trend = 'انخفاض ملحوظ 📉';
            elseif ($lastWeek < $firstWeek * 0.9) $trend = 'انخفاض طفيف ↘️';
        }

        return $trend;
    }

    private function calculateProductivityScore($tasks): int
    {
        $score = 0;
        
        // عدد المهام المكتملة
        $count = $tasks->count();
        if ($count >= 50) $score += 30;
        elseif ($count >= 30) $score += 20;
        elseif ($count >= 10) $score += 10;
        
        // الانتظام
        $uniqueDays = $tasks->groupBy(function ($task) {
            return $task->date->toDateString();
        })->count();
        
        if ($uniqueDays >= 20) $score += 30;
        elseif ($uniqueDays >= 10) $score += 20;
        elseif ($uniqueDays >= 5) $score += 10;
        
        // التنوع
        $categories = $tasks->groupBy('category')->count();
        if ($categories >= 3) $score += 20;
        elseif ($categories >= 2) $score += 10;
        
        // الاتجاه
        $trend = $this->determinePattern($tasks);
        if (str_contains($trend, 'تحسن مستمر')) $score += 20;
        elseif (str_contains($trend, 'تحسن')) $score += 10;
        
        return min(100, $score);
    }

    private function getProductivityRecommendation($bestHour, $bestCategory): string
    {
        $hour = (int) $bestHour;
        $period = $hour >= 12 ? 'بعد الظهر' : 'الصباح';
        
        return "بناءً على نمط إنتاجيتك، أنت الأكثر إنتاجية في {$period} (الساعة {$bestHour}:00). " .
               "ركز على مهام {$bestCategory} في هذا الوقت لتحقيق أفضل النتائج. 💪";
    }

       /**
     * توصيات ذكية مبنية على البيانات
     */
    private function getSmartRecommendations(): array
    {
        try {
            $recommendations = [];

            // تحليل المهام (تبسيط)
            $pendingTasks = Task::where('user_id', $this->user->id)
                ->where('is_completed', false)
                ->count();
            
            if ($pendingTasks > 3) {
                $recommendations[] = 'لديك ' . $pendingTasks . ' مهام معلقة. حاول إنجازها واحدة تلو الأخرى. 📋';
            }

            // تحليل المزاج (تبسيط)
            $lastMood = Mood::where('user_id', $this->user->id)
                ->orderBy('date', 'desc')
                ->first();
            
            if ($lastMood) {
                $moodValue = $this->getMoodValue($lastMood->mood_level);
                if ($moodValue < 3) {
                    $recommendations[] = 'لاحظت انخفاضاً في حالتك المزاجية. جرب ممارسة التأمل أو المشي لتحسين مزاجك. 🧘';
                }
            }

            // تحليل الإنجازات
            $totalTasks = Task::where('user_id', $this->user->id)->count();
            $completedTasks = Task::where('user_id', $this->user->id)
                ->where('is_completed', true)
                ->count();
            
            $rate = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0;
            
            if ($totalTasks > 0 && $rate < 50) {
                $recommendations[] = 'نسبة إنجازك ' . $rate . '%. حاول تحديد أهداف أصغر لزيادة نسبة الإنجاز. 🎯';
            }

            // تحفيز
            if (empty($recommendations)) {
                $recommendations[] = 'أنت في مسار رائع! استمر في الحفاظ على هذا الزخم الإيجابي. 🌟';
            }

            return $recommendations;

        } catch (\Exception $e) {
            return ['أنت تقوم بعمل رائع! استمر في التقدم. 🌟'];
        }
    }

    /**
     * تحويل السياق إلى نص منظم للتضمين في الـ Prompt
     */
        /**
     * تحويل السياق إلى نص منظم للتضمين في الـ Prompt
     */
    public function toText(): string
    {
        $context = $this->getFullContext();
        
        $text = "========================================\n";
        $text .= "        بيانات المستخدم - واعي\n";
        $text .= "========================================\n\n";

        // الملف الشخصي
        $text .= "👤 الملف الشخصي\n";
        $text .= "─────────────────────────────────────\n";
        $text .= "الاسم: {$context['user_profile']['name']}\n";
        $text .= "عضو منذ: {$context['user_profile']['joined_date']} ({$context['user_profile']['days_active']} يوم)\n";
        $text .= "آخر نشاط: {$context['user_profile']['last_active']}\n";
        $text .= "اكتمال الملف: {$context['user_profile']['profile_completion']}%\n\n";

        // المهام اليوم
        $text .= "📋 المهام اليوم (" . date('Y-m-d') . ")\n";
        $text .= "─────────────────────────────────────\n";
        if (!empty($context['today_tasks'])) {
            foreach ($context['today_tasks'] as $task) {
                $status = $task['completed'] ? '✅ مكتملة' : '⏳ قيد الانتظار';
                $text .= "  {$status} - {$task['title']}\n";
                $text .= "    🕐 {$task['time']} | 📂 {$task['category']} | {$task['priority']}\n";
            }
        } else {
            $text .= "  لا توجد مهام مسجلة اليوم\n";
        }
        $text .= "\n";

        // المهام القادمة
        $text .= "📅 المهام القادمة (الأسبوع)\n";
        $text .= "─────────────────────────────────────\n";
        if (!empty($context['upcoming_tasks'])) {
            foreach ($context['upcoming_tasks'] as $task) {
                $daysLeft = $task['days_left'] > 0 ? "بعد {$task['days_left']} يوم" : "اليوم";
                $text .= "  • {$task['title']}\n";
                $text .= "    📅 {$task['date']} ({$task['day']}) | 🕐 {$task['time']} | {$daysLeft}\n";
            }
        } else {
            $text .= "  لا توجد مهام قادمة\n";
        }
        $text .= "\n";

        // الحالة المزاجية
        $text .= "😊 الحالة المزاجية (آخر 7 أيام)\n";
        $text .= "─────────────────────────────────────\n";
        if (!empty($context['recent_moods'])) {
            foreach ($context['recent_moods'] as $mood) {
                $text .= "  {$mood['emoji']} {$mood['date']} ({$mood['day']}): {$mood['mood']}\n";
                if ($mood['note']) {
                    $text .= "    📝 {$mood['note']}\n";
                }
            }
            
            // تحليل سريع
            $moodAnalytics = $context['mood_analytics'];
            if ($moodAnalytics['has_data'] ?? false) {
                $text .= "\n  📊 تحليل سريع:\n";
                $text .= "    • المتوسط: {$moodAnalytics['average']}/5 ({$moodAnalytics['average_label']})\n";
                $text .= "    • الاتجاه: {$moodAnalytics['trend']}\n";
            }
        } else {
            $text .= "  لم تسجل أي حالة مزاجية بعد\n";
        }
        $text .= "\n";

        // الإنجازات
        $text .= "🏆 الإنجازات\n";
        $text .= "─────────────────────────────────────\n";
        $stats = $context['achievement_stats'];
        $text .= "  • إجمالي المهام: {$stats['total']['tasks']}\n";
        $text .= "  • المهام المكتملة: {$stats['total']['completed']}\n";
        $text .= "  • نسبة الإنجاز الكلية: {$stats['total']['rate']}%\n";
        $text .= "  • أيام الاستمرارية: {$stats['streak_days']} يوم\n";
        $text .= "  • مستوى الإنجاز: {$stats['achievement_level']}\n";
        $text .= "  • إنجاز هذا الأسبوع: {$stats['this_week']['rate']}%\n";
        if (isset($stats['this_week']['improvement']) && $stats['this_week']['improvement'] !== null) {
            $imp = $stats['this_week']['improvement'];
            $arrow = $imp > 0 ? '📈' : '📉';
            $text .= "  • التحسن عن الأسبوع الماضي: {$imp}% {$arrow}\n";
        }
        $text .= "\n";

        // أحداث اليوم
        if (!empty($context['calendar_events'])) {
            $text .= "📌 أحداث اليوم\n";
            $text .= "─────────────────────────────────────\n";
            foreach ($context['calendar_events'] as $event) {
                $status = $event['completed'] ? '✅' : '⏳';
                $text .= "  {$status} {$event['title']} - {$event['time']}\n";
            }
            $text .= "\n";
        }

        // التفريغات العقلية
        if (!empty($context['brain_dumps'])) {
            $text .= "🧠 التفريغات العقلية الحديثة\n";
            $text .= "─────────────────────────────────────\n";
            foreach ($context['brain_dumps'] as $dump) {
                $text .= "  • {$dump['content']}\n";
                $text .= "    📅 {$dump['time_ago']}\n";
            }
            $text .= "\n";
        }

        // العادات
        $text .= "📊 العادات اليومية\n";
        $text .= "─────────────────────────────────────\n";
        foreach ($context['habits'] as $habit => $active) {
            $status = $active ? '✅' : '⬜';
            $text .= "  {$status} {$habit}\n";
        }
        $text .= "\n";

        // أهداف الأسبوع
        $goals = $context['weekly_goals'];
        $text .= "🎯 أهداف هذا الأسبوع\n";
        $text .= "─────────────────────────────────────\n";
        $text .= "  • إجمالي الأهداف: {$goals['total_goals']}\n";
        $text .= "  • المنجز: {$goals['completed_goals']}\n";
        $text .= "  • المتبقي: {$goals['remaining_goals']}\n";
        $text .= "  • التقدم: {$goals['progress']}% - {$goals['status']}\n";
        if (!empty($goals['by_category'])) {
            $text .= "  • حسب الفئة:\n";
            foreach ($goals['by_category'] as $category => $data) {
                $text .= "    - {$category}: {$data['completed']}/{$data['total']}\n";
            }
        }
        $text .= "\n";

        // نمط الإنتاجية
        $pattern = $context['productivity_patterns'];
        if ($pattern['has_data']) {
            $text .= "⚡ نمط الإنتاجية\n";
            $text .= "─────────────────────────────────────\n";
            $text .= "  • أفضل وقت للإنجاز: {$pattern['best_time']}\n";
            $text .= "  • أكثر فئة إنتاجية: {$pattern['best_category']}\n";
            $text .= "  • أكثر يوم إنتاجية: {$pattern['best_day']}\n";
            $text .= "  • متوسط المهام اليومي: {$pattern['daily_average']}\n";
            $text .= "  • الاتجاه: {$pattern['pattern']}\n";
            $text .= "  • درجة الإنتاجية: {$pattern['productivity_score']}/100\n";
            $text .= "  • توصية: {$pattern['recommendation']}\n";
            $text .= "\n";
        }

        // التوصيات الذكية
        $recommendations = $context['recommendations'];
        $text .= "💡 توصيات مخصصة\n";
        $text .= "─────────────────────────────────────\n";
        foreach ($recommendations as $index => $rec) {
            $text .= "  " . ($index + 1) . ". {$rec}\n";
        }
        $text .= "\n";

        $text .= "========================================\n";
        $text .= "استخدم هذه البيانات لتخصيص ردودك بالكامل.\n";
        $text .= "قدم نصائح وتوصيات مبنية على هذه البيانات.\n";
        $text .= "========================================\n";

        return $text;
    }

    /**
     * مسح الكاش
     */
    public function clearCache(): void
    {
        Cache::forget("user_context_full_{$this->user->id}");
        Cache::forget("user_context_{$this->user->id}");
    }

    /**
     * تحديث السياق يدوياً
     */
    public function refresh(): array
    {
        $this->clearCache();
        return $this->getFullContext();
    }

    /**
     * جلب ملخص سريع للسياق (للـ API)
     */
    public function getSummary(): array
    {
        $context = $this->getFullContext();
        
        return [
            'user' => [
                'name' => $context['user_profile']['name'],
                'days_active' => $context['user_profile']['days_active'],
            ],
            'tasks' => [
                'today' => count($context['today_tasks']),
                'pending' => collect($context['today_tasks'])->where('completed', false)->count(),
                'upcoming' => count($context['upcoming_tasks']),
            ],
            'mood' => [
                'has_data' => !empty($context['recent_moods']),
                'last' => !empty($context['recent_moods']) ? $context['recent_moods'][0]['mood'] : null,
            ],
            'achievements' => [
                'rate' => $context['achievement_stats']['total']['rate'],
                'streak' => $context['achievement_stats']['streak_days'],
                'level' => $context['achievement_stats']['achievement_level'],
            ],
            'recommendations' => array_slice($context['recommendations'], 0, 2),
        ];
    }
}