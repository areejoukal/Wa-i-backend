<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'دينية')
            ->update(['tasks.category' => 'دينية']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'كتابة وتفكير')
            ->update(['tasks.category' => 'كتابة وتفكير']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'أوفلاين')
            ->update(['tasks.category' => 'أوفلاين']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'تطوير عادات')
            ->update(['tasks.category' => 'تطوير عادات']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'صحة وجسد')
            ->update(['tasks.category' => 'صحة وجسد']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'دينية')
            ->update(['tasks.category' => 'العقل']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'كتابة وتفكير')
            ->update(['tasks.category' => 'العقل']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'أوفلاين')
            ->update(['tasks.category' => 'التركيز']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'تطوير عادات')
            ->update(['tasks.category' => 'العقل']);

        DB::table('tasks')
            ->join('challenges', 'tasks.challenge_id', '=', 'challenges.id')
            ->where('challenges.category', 'صحة وجسد')
            ->update(['tasks.category' => 'الجسد']);
    }
};