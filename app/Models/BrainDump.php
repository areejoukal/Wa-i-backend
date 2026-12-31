<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BrainDump extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'content',
        'is_cleared',
    ];

    protected $casts = [
        'is_cleared' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}