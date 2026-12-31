<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Mood;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class MoodController extends Controller
{
    /**
     * Store or update mood entry for a specific date
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        try {
            $request->validate([
                'mood_level' => ['required', Rule::in(['great', 'good', 'okay', 'bad', 'awful'])],
                'date' => 'required|date',
                'note' => 'nullable|string|max:500'
            ]);

            $moodLabels = [
                'great' => 'رائع',
                'good' => 'جيد',
                'okay' => 'عادي',
                'bad' => 'ضعيف',
                'awful' => 'سيء جداً'
            ];

            $mood = Mood::updateOrCreate(
                [
                    'user_id' => Auth::id(),
                    'date' => $request->date
                ],
                [
                    'mood_level' => $request->mood_level,
                    'mood_label' => $moodLabels[$request->mood_level],
                    'note' => $request->note,
                    'emoji' => $this->getMoodEmoji($request->mood_level),
                    'color' => $this->getMoodColor($request->mood_level),
                ]
            );

            Log::info('تم تسجيل المزاج:', [
                'user_id' => Auth::id(),
                'date' => $request->date,
                'mood_level' => $request->mood_level,
                'mood_label' => $moodLabels[$request->mood_level],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'تم تسجيل الحالة المزاجية بنجاح',
                'data' => $mood
            ]);

        } catch (\Exception $e) {
            Log::error('خطأ في تسجيل المزاج:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في تسجيل الحالة المزاجية',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get weekly mood data for a specific week
     * Returns mood levels with emojis and colors for each day
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getWeeklyMood(Request $request)
    {
        try {
            $user = Auth::user();

            $requestDate = $request->input('date') ?? now()->toDateString();
            $targetDate = new \DateTime($requestDate);

            $dayOfWeek = $targetDate->format('w');
            $daysFromSaturday = ($dayOfWeek == 6) ? 0 : $dayOfWeek + 1;
            
            $weekStart = clone $targetDate;
            $weekStart->modify("-$daysFromSaturday days");
            $weekStart->setTime(0, 0, 0);
            
            $weekEnd = clone $weekStart;
            $weekEnd->modify('+6 days');
            $weekEnd->setTime(23, 59, 59);
            
            $startDate = $weekStart->format('Y-m-d');
            $endDate = $weekEnd->format('Y-m-d');
            
            Log::info('جلب المزاج للأسبوع:', [
                'user_id' => $user->id,
                'request_date' => $requestDate,
                'start_date' => $startDate,
                'end_date' => $endDate
            ]);

            $moods = Mood::where('user_id', $user->id)
                ->whereDate('date', '>=', $startDate)
                ->whereDate('date', '<=', $endDate)
                ->orderBy('date', 'asc')
                ->get();
            
            Log::info('سجلات المزاج في الأسبوع:', [
                'count' => $moods->count(),
                'records' => $moods->map(function($m) {
                    return [
                        'id' => $m->id,
                        'date' => $m->date,
                        'mood_level' => $m->mood_level,
                        'mood_label' => $m->mood_label,
                    ];
                })
            ]);
            
            $moodsByDate = [];
            foreach ($moods as $mood) {
                $dateKey = date('Y-m-d', strtotime($mood->date));
                $moodsByDate[$dateKey] = $mood;
            }
            
            $daysOfWeek = ['سبت', 'أحد', 'إثن', 'ثلا', 'أرب', 'خمس', 'جمعة'];
            $moodData = [];
            $currentDate = clone $weekStart;
            
            for ($i = 0; $i < 7; $i++) {
                $dateStr = $currentDate->format('Y-m-d');
                $mood = $moodsByDate[$dateStr] ?? null;
                
                if ($mood) {
                    $moodData[] = [
                        'id' => $mood->id,
                        'user_id' => $mood->user_id,
                        'day' => $daysOfWeek[$i],
                        'date' => $dateStr,
                        'mood' => $mood->mood_level,
                        'mood_level' => $mood->mood_level,
                        'mood_label' => $mood->mood_label,
                        'label' => $mood->mood_label,
                        'emoji' => $mood->emoji ?? $this->getMoodEmoji($mood->mood_level),
                        'color' => $mood->color ?? $this->getMoodColor($mood->mood_level),
                        'note' => $mood->note,
                        'created_at' => $mood->created_at,
                        'updated_at' => $mood->updated_at,
                    ];
                } else {
                    $moodData[] = [
                        'id' => null,
                        'user_id' => null,
                        'day' => $daysOfWeek[$i],
                        'date' => $dateStr,
                        'mood' => null,
                        'mood_level' => null,
                        'mood_label' => null,
                        'label' => 'غير مسجل',
                        'emoji' => '',
                        'color' => '#CCCCCC',
                        'note' => null,
                        'created_at' => null,
                        'updated_at' => null,
                    ];
                }
                
                $currentDate->modify('+1 day');
            }

            return response()->json([
                'success' => true,
                'data' => $moodData,
                'debug' => [
                    'user_id' => $user->id,
                    'request_date' => $requestDate,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'week_start' => $weekStart->format('Y-m-d'),
                    'week_end' => $weekEnd->format('Y-m-d'),
                    'moods_found' => count($moodsByDate),
                    'total_moods' => $moods->count(),
                    'moods_raw' => $moods->map(function($m) {
                        return [
                            'id' => $m->id,
                            'date' => $m->date,
                            'date_key' => date('Y-m-d', strtotime($m->date)),
                            'mood_level' => $m->mood_level,
                            'mood_label' => $m->mood_label,
                        ];
                    })
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('❌ خطأ في جلب المزاج:', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب بيانات المزاج',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get mood for a specific date
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMoodByDate(Request $request)
    {
        try {
            $user = Auth::user();
            $date = $request->input('date', now()->toDateString());
            
            $mood = Mood::where('user_id', $user->id)
                ->whereDate('date', $date)
                ->first();
            
            if ($mood) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'id' => $mood->id,
                        'user_id' => $mood->user_id,
                        'mood_level' => $mood->mood_level,
                        'mood_label' => $mood->mood_label,
                        'emoji' => $mood->emoji ?? $this->getMoodEmoji($mood->mood_level),
                        'color' => $mood->color ?? $this->getMoodColor($mood->mood_level),
                        'date' => $mood->date,
                        'note' => $mood->note,
                        'created_at' => $mood->created_at,
                        'updated_at' => $mood->updated_at,
                    ],
                    'date' => $date
                ]);
            } else {
                return response()->json([
                    'success' => true,
                    'data' => null,
                    'message' => 'لا يوجد مزاج مسجل لهذا التاريخ',
                    'date' => $date
                ]);
            }
            
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب المزاج',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get emoji for mood level
     * 
     * @param string $level
     * @return string
     */
    private function getMoodEmoji(string $level)
    {
        $map = [
            'great' => '😍',
            'good' => '😊',
            'okay' => '😐',
            'bad' => '😔',
            'awful' => '😢'
        ];
        return $map[$level] ?? '';
    }

    /**
     * Get color for mood level
     * 
     * @param string $level
     * @return string
     */
    private function getMoodColor(string $level)
    {
        $map = [
            'great' => '#4CAF50',
            'good' => '#8BC34A',
            'okay' => '#FFC107',
            'bad' => '#FF9800',
            'awful' => '#F44336'
        ];
        return $map[$level] ?? '#CCCCCC';
    }

    /**
     * Get mood analytics for the last 30 days
     * Includes average, distribution, trend, and weekly averages
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMoodAnalytics()
    {
        try {
            $user = Auth::user();
            $moods = Mood::where('user_id', $user->id)
                ->where('date', '>=', now()->subDays(30))
                ->orderBy('date')
                ->get();

            $analytics = [
                'total_days' => $moods->count(),
                'average_mood' => $this->calculateAverageMood($moods),
                'mood_distribution' => [
                    'great' => $moods->where('mood_level', 'great')->count(),
                    'good' => $moods->where('mood_level', 'good')->count(),
                    'okay' => $moods->where('mood_level', 'okay')->count(),
                    'bad' => $moods->where('mood_level', 'bad')->count(),
                    'awful' => $moods->where('mood_level', 'awful')->count(),
                ],
                'trend' => $this->calculateTrend($moods),
                'weekly_average' => $this->getWeeklyAverage($moods)
            ];

            return response()->json([
                'success' => true,
                'data' => $analytics
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ في جلب تحليل المزاج',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate average mood value (1-5 scale)
     * 
     * @param \Illuminate\Database\Eloquent\Collection $moods
     * @return float
     */
    private function calculateAverageMood($moods)
    {
        if ($moods->isEmpty()) return 0;
        
        $moodValues = [
            'awful' => 1,
            'bad' => 2,
            'okay' => 3,
            'good' => 4,
            'great' => 5
        ];

        $total = $moods->sum(function($mood) use ($moodValues) {
            return $moodValues[$mood->mood_level];
        });

        return round($total / $moods->count(), 1);
    }

    /**
     * calculate mood trend direction
     * 
     * @param \Illuminate\Database\Eloquent\Collection $moods
     * @return string 'improving', 'declining', or 'stable'
     */
    private function calculateTrend($moods)
    {
        if ($moods->count() < 2) return 'stable';
        
        $firstHalf = $moods->take(ceil($moods->count() / 2));
        $secondHalf = $moods->slice(ceil($moods->count() / 2));

        $avgFirst = $this->calculateAverageMood($firstHalf);
        $avgSecond = $this->calculateAverageMood($secondHalf);

        if ($avgSecond > $avgFirst) return 'improving';
        if ($avgSecond < $avgFirst) return 'declining';
        return 'stable';
    }

    /**
     * Calculate weekly average mood for the last 4 weeks
     * 
     * @param \Illuminate\Database\Eloquent\Collection $moods
     * @return array
     */
    private function getWeeklyAverage($moods)
    {
        $weekly = [];
        $currentWeek = now()->startOfWeek();
        
        for ($i = 0; $i < 4; $i++) {
            $weekMoods = $moods->filter(function($mood) use ($currentWeek) {
                return $mood->date->between($currentWeek, $currentWeek->copy()->endOfWeek());
            });
            
            $weekly[$currentWeek->format('W')] = $this->calculateAverageMood($weekMoods);
            $currentWeek->subWeek();
        }

        return $weekly;
    }

    /**
     * Get mood history for the authenticated user
     * 
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMoodHistory(Request $request)
    {
        $user = $request->user();
        
        $moods = Mood::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get();
        
        return response()->json([
            'success' => true,
            'data' => $moods
        ]);
    }

    /**
     * Delete a mood entry by ID
     * 
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(int $id)
    {
        $mood = Mood::find($id);
        
        if (!$mood) {
            return response()->json([
                'success' => false,
                'message' => 'Mood entry not found'
            ], 404);
        }

        if ($mood->user_id != auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized to delete this mood entry'
            ], 403);
        }

        $mood->delete();

        return response()->json([
            'success' => true,
            'message' => 'Mood entry deleted successfully'
        ]);
    }
}