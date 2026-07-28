<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class AIChatHistory extends Model
{
    use HasFactory;

    protected $table = 'ai_chat_histories';

    
    protected $fillable = [
        'user_id',
        'user_message',
        'ai_response',
        'context',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

   
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    
    public function scopeContext(Builder $query, string $context): Builder
    {
        return $query->where('context', $context);
    }

    
    public function scopeRecent(Builder $query, int $limit = 10): Builder
    {
        return $query->orderBy('created_at', 'desc')->limit($limit);
    }


    public function getContextNameAttribute(): string
    {
        $contexts = [
            'mood' => 'المزاج',
            'tasks' => 'المهام',
            'goals' => 'الأهداف',
            'general' => 'عام',
            'productivity' => 'الإنتاجية',
            'motivation' => 'التحفيز',
        ];

        return $contexts[$this->context] ?? $this->context ?? 'عام';
    }
}