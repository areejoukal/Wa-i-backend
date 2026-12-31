<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'task_id',
        'calendar_event_id',
        'reminder_time',
        'sent_at',
        'is_sent',
        'is_read'
    ];

    protected $casts = [
        'reminder_time' => 'datetime',
        'sent_at' => 'datetime',
        'is_sent' => 'boolean',
        'is_read' => 'boolean'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function calendarEvent()
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
    }

    public function task()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function getTitleAttribute()
    {
        if ($this->task) {
            return $this->task->title;
        }
        if ($this->calendarEvent) {
            return $this->calendarEvent->title;
        }
        return 'تذكير';
    }
}