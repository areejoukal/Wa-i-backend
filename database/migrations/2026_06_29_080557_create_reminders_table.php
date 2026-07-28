<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the reminders table
     * Stores event reminders with scheduled times and delivery status
     * Each reminder is linked to a calendar event
     */
    public function up()
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('calendar_event_id')->constrained()->onDelete('cascade');
            $table->timestamp('reminder_time');
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_sent')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations: Drop the reminders table
     */
    public function down()
    {
        Schema::dropIfExists('reminders');
    }
};