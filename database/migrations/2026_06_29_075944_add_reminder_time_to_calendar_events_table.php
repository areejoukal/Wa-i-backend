<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Add reminder_time column to calendar_events table
     * Stores the scheduled time for event reminders
     */
    public function up()
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->timestamp('reminder_time')->nullable()->after('is_completed');
        });
    }

    /**
     * Reverse the migrations: Drop the added column
     */
    public function down()
    {
        Schema::table('calendar_events', function (Blueprint $table) {
            $table->dropColumn('reminder_time');
        });
    }
};