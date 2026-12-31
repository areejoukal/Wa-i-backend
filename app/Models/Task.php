<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Carbon\Carbon;

class Task extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'category',
        'time',
        'date',
        'is_completed',
        'note',
        'challenge_id'  
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'is_completed' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    public function userChallenge(): BelongsTo
    {
        return $this->belongsTo(UserChallenge::class, 'challenge_id', 'challenge_id')
            ->where('user_id', $this->user_id);
    }

    public function reminder(): BelongsTo
    {
        return $this->belongsTo(Reminder::class);
    }

    public function calendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class);
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('date', Carbon::today());
    }

    public function scopeForDate(Builder $query, string $date): Builder
    {
        return $query->whereDate('date', $date);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('is_completed', false);
    }

    public function scopeCompleted(Builder $query): Builder
    {
        return $query->where('is_completed', true);
    }

    public function scopeCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    public function scopeHasChallenge(Builder $query): Builder
    {
        return $query->whereNotNull('challenge_id');
    }

    public function scopeWithoutChallenge(Builder $query): Builder
    {
        return $query->whereNull('challenge_id');
    }

    public function scopeForChallenge(Builder $query, int $challengeId): Builder
    {
        return $query->where('challenge_id', $challengeId);
    }

    public function scopeOrderByTime(Builder $query): Builder
    {
        return $query->orderBy('time', 'asc');
    }

    public function scopeOrderByDate(Builder $query): Builder
    {
        return $query->orderBy('date', 'desc');
    }

    public function scopeThisWeek(Builder $query): Builder
    {
        $startOfWeek = Carbon::now()->startOfWeek();
        $endOfWeek = Carbon::now()->endOfWeek();
        
        return $query->whereBetween('date', [$startOfWeek, $endOfWeek]);
    }

    public function scopeThisMonth(Builder $query): Builder
    {
        return $query->whereMonth('date', Carbon::now()->month)
            ->whereYear('date', Carbon::now()->year);
    }

    public function isOverdue(): bool
    {
        if ($this->is_completed) {
            return false;
        }
        
        return Carbon::parse($this->date)->isPast();
    }

    public function getStatusAttribute(): string
    {
        if ($this->is_completed) {
            return 'completed';
        }
        
        if ($this->isOverdue()) {
            return 'overdue';
        }
        
        return 'pending';
    }

    public function getStatusLabelAttribute(): string
    {
        $status = $this->getStatusAttribute();
        
        return match ($status) {
            'completed' => 'مكتملة',
            'overdue' => 'متأخرة',
            default => 'قيد الانتظار',
        };
    }

    public function getStatusColorAttribute(): string
    {
        $status = $this->getStatusAttribute();
        
        return match ($status) {
            'completed' => 'green',
            'overdue' => 'red',
            default => 'yellow',
        };
    }

    public function getFormattedTimeAttribute(): string
    {
        if (!$this->time) {
            return 'وقت غير محدد';
        }
        
        try {
            $time = Carbon::parse($this->time);
            return $time->format('h:i A');
        } catch (\Exception $e) {
            return $this->time;
        }
    }

    public function getFormattedDateAttribute(): string
    {
        if (!$this->date) {
            return 'تاريخ غير محدد';
        }
        
        try {
            $date = Carbon::parse($this->date);
            return $date->format('d/m/Y');
        } catch (\Exception $e) {
            return $this->date;
        }
    }

    public function getDayNameAttribute(): string
    {
        if (!$this->date) {
            return '';
        }
        
        $dayNames = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
        $dayIndex = Carbon::parse($this->date)->dayOfWeek;
        
        return $dayNames[$dayIndex] ?? '';
    }

    public function getIsFromChallengeAttribute(): bool
    {
        return !is_null($this->challenge_id);
    }

    public function markComplete(): bool
    {
        $this->is_completed = true;
        return $this->save();
    }

    public function markPending(): bool
    {
        $this->is_completed = false;
        return $this->save();
    }

    public function toggleComplete(): bool
    {
        $this->is_completed = !$this->is_completed;
        return $this->save();
    }

    public function getChallengeTitle(): ?string
    {
        if ($this->challenge_id && $this->challenge) {
            return $this->challenge->title;
        }
        return null;
    }

    public function getChallengeProgress(): ?array
    {
        if (!$this->challenge_id) {
            return null;
        }
        
        $userChallenge = UserChallenge::where('user_id', $this->user_id)
            ->where('challenge_id', $this->challenge_id)
            ->first();
        
        if (!$userChallenge) {
            return null;
        }
        
        return [
            'completed_days' => $userChallenge->completed_days,
            'total_days' => 7,
            'percentage' => $userChallenge->getProgressPercentage(),
            'is_complete' => $userChallenge->isComplete(),
        ];
    }

    public static function getCategoriesCounts(int $userId): array
    {
        $tasks = self::where('user_id', $userId)->get();
        
        $categories = [
            'أوفلاين' => 0,
            'تطوير عادات' => 0,
            'دينية' => 0,
            'كتابة وتفكير' => 0,
            'صحة وجسد' => 0,
        ];
        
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

    public static function getStatistics(int $userId): array
    {
        $tasks = self::where('user_id', $userId)->get();
        
        $total = $tasks->count();
        $completed = $tasks->where('is_completed', true)->count();
        $pending = $total - $completed;
        $overdue = $tasks->filter(function ($task) {
            return !$task->is_completed && $task->isOverdue();
        })->count();
        
        $completionRate = $total > 0 ? round(($completed / $total) * 100) : 0;
        
        return [
            'total' => $total,
            'completed' => $completed,
            'pending' => $pending,
            'overdue' => $overdue,
            'completion_rate' => $completionRate,
        ];
    }

    public static function createFromChallenge(Challenge $challenge, int $userId, ?string $time = null): self
    {
        return self::create([
            'user_id' => $userId,
            'title' => $challenge->title,
            'category' => self::mapCategoryToArabic($challenge->category),
            'date' => Carbon::today()->toDateString(),
            'time' => $time ?? '09:00:00',
            'note' => "تحدي من المكتبة: {$challenge->title}",
            'challenge_id' => $challenge->id,
            'is_completed' => false,
        ]);
    }

    private static function mapCategoryToArabic(string $category): string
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
}