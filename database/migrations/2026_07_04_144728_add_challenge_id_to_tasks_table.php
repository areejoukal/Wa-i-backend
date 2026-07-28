<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * This migration adds a 'challenge_id' foreign key column to the 'tasks' table
     * to associate tasks with challenges. This allows users to link their tasks
     * to specific challenges they are participating in.
     * 
     * @return void
     */
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('challenge_id')->nullable()->constrained()->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     * 
     * This migration removes the 'challenge_id' column from the 'tasks' table
     * and drops its foreign key constraint to rollback the changes.
     * 
     * @return void
     */
    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['challenge_id']);
            $table->dropColumn('challenge_id');
        });
    }
};