<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserChallenge extends Model
{
    use HasFactory;
    
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'challenge_id',
        'date',
        'task_id',          
        'completed_days',
        'is_added',
        'scheduled_time',
        'is_active'
    ];
    
    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'date' => 'date',
        'is_added' => 'boolean',
        'is_active' => 'boolean',
        'completed_days' => 'integer',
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
    
    /**
     * Get the user that owns the challenge.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
    
    /**
     * Get the challenge that the user has added.
     */
    public function challenge()
    {
        return $this->belongsTo(Challenge::class);
    }
    
    /**
     * Get the task associated with this user challenge.
     */
    public function task()
    {
        return $this->belongsTo(Task::class);
    }
    
    /**
     * Check if the challenge is completed (7 days).
     *
     * @return bool
     */
    public function isComplete()
    {
        return $this->completed_days >= 7;
    }
    
    /**
     * Get progress percentage (0-100).
     *
     * @return int
     */
    public function getProgressPercentage()
    {
        return min(100, round(($this->completed_days / 7) * 100));
    }
    
    /**
     * Get remaining days to complete the challenge.
     *
     * @return int
     */
    public function getRemainingDays()
    {
        return max(0, 7 - $this->completed_days);
    }
    
    /**
     * Increment completed days.
     *
     * @param int $days
     * @return bool
     */
    public function incrementDays($days = 1)
    {
        $this->completed_days = min(7, $this->completed_days + $days);
        return $this->save();
    }
    
    /**
     * Reset completed days to 0.
     *
     * @return bool
     */
    public function resetDays()
    {
        $this->completed_days = 0;
        return $this->save();
    }
    
    /**
     * Activate the challenge for the user.
     *
     * @return bool
     */
    public function activate()
    {
        $this->is_active = true;
        $this->is_added = true;
        return $this->save();
    }
    
    /**
     * Deactivate the challenge for the user.
     *
     * @return bool
     */
    public function deactivate()
    {
        $this->is_active = false;
        return $this->save();
    }
    
    /**
     * Scope a query to only include active challenges.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
    
    /**
     * Scope a query to only include added challenges.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeAdded($query)
    {
        return $query->where('is_added', true);
    }
    
    /**
     * Scope a query to only include completed challenges.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeCompleted($query)
    {
        return $query->where('completed_days', '>=', 7);
    }
    
    /**
     * Scope a query to only include incomplete challenges.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeIncomplete($query)
    {
        return $query->where('completed_days', '<', 7);
    }
    
    /**
     * Scope a query to only include challenges with a reminder.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeHasReminder($query)
    {
        return $query->whereNotNull('scheduled_time');
    }
    
    /**
     * Get formatted scheduled time for display.
     *
     * @return string|null
     */
    public function getFormattedScheduledTimeAttribute()
    {
        if (!$this->scheduled_time) {
            return null;
        }
        
        if (preg_match('/^(\d{2}):(\d{2}):(\d{2})$/', $this->scheduled_time, $matches)) {
            $hour = (int)$matches[1];
            $min = $matches[2];
            $period = $hour >= 12 ? 'م' : 'ص';
            $hour12 = $hour > 12 ? $hour - 12 : ($hour === 0 ? 12 : $hour);
            return "{$hour12}:{$min} {$period}";
        }
        
        return $this->scheduled_time;
    }
    
    /**
     * Get the display name for the challenge status.
     *
     * @return string
     */
    public function getStatusAttribute()
    {
        if ($this->isComplete()) {
            return 'مكتمل';
        }
        if ($this->completed_days > 0) {
            return 'قيد التقدم';
        }
        return 'لم يبدأ';
    }
    
    /**
     * Get the status badge color.
     *
     * @return string
     */
    public function getStatusColorAttribute()
    {
        if ($this->isComplete()) {
            return 'green';
        }
        if ($this->completed_days > 0) {
            return 'blue';
        }
        return 'gray';
    }
    
    /**
     * Get the task associated with this user challenge.
     * Alias for task() relationship.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function relatedTask()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }
}