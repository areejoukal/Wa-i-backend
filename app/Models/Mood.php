<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Mood extends Model
{
    protected $fillable = [
        'user_id',
        'mood_level',
        'mood_label',
        'emoji',
        'color',
        'date',
        'note'
    ];

    protected $casts = [
        'date' => 'date'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeBetweenDates(Builder $query, string $start, string $end): Builder
    {
        return $query->whereBetween('date', [$start, $end]);
    }

    public function getEmojiAttribute()
    {
        return match($this->mood_level) {
            'great' => '😄',
            'good' => '🙂',
            'okay' => '😐',
            'bad' => '😕',
            'awful' => '😢',
            default => '😐'
        };
    }

    public function getColorAttribute()
    {
        return match($this->mood_level) {
            'great' => '#4CAF50',
            'good' => '#8BC34A',
            'okay' => '#E8C832',
            'bad' => '#63B3D2',
            'awful' => '#6C87E8',
            default => '#E8C832'
        };
    }
}