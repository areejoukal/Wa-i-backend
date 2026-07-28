<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('challenges')
            ->whereIn('category', ['digital', 'التركيز'])
            ->update(['category' => 'أوفلاين']);
        
        DB::table('challenges')
            ->whereIn('category', ['behavioral', 'العقل'])
            ->update(['category' => 'تطوير عادات']);
        
        DB::table('challenges')
            ->where('category', 'inner')
            ->update(['category' => 'دينية']);
        
        DB::table('challenges')
            ->where('category', 'intellectual')
            ->update(['category' => 'كتابة وتفكير']);
        
        DB::table('challenges')
            ->whereIn('category', ['physical', 'الجسد'])
            ->update(['category' => 'صحة وجسد']);
        
        DB::table('tasks')
            ->where('category', 'التركيز')
            ->update(['category' => 'أوفلاين']);
        
        DB::table('tasks')
            ->where('category', 'العقل')
            ->update(['category' => 'تطوير عادات']);
        
        DB::table('tasks')
            ->where('category', 'الجسد')
            ->update(['category' => 'صحة وجسد']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('challenges')
            ->where('category', 'أوفلاين')
            ->update(['category' => 'التركيز']);
        
        DB::table('challenges')
            ->where('category', 'تطوير عادات')
            ->update(['category' => 'العقل']);
        
        DB::table('challenges')
            ->where('category', 'دينية')
            ->update(['category' => 'inner']);
        
        DB::table('challenges')
            ->where('category', 'كتابة وتفكير')
            ->update(['category' => 'intellectual']);
        
        DB::table('challenges')
            ->where('category', 'صحة وجسد')
            ->update(['category' => 'الجسد']);
        
        DB::table('tasks')
            ->where('category', 'أوفلاين')
            ->update(['category' => 'التركيز']);
        
        DB::table('tasks')
            ->where('category', 'تطوير عادات')
            ->update(['category' => 'العقل']);
        
        DB::table('tasks')
            ->where('category', 'صحة وجسد')
            ->update(['category' => 'الجسد']);
    }
};