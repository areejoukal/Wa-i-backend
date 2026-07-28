<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Makes the 'calendar_event_id' column nullable in the 'reminders' table.
     * This allows reminders to exist without being linked to a calendar event.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->foreignId('calendar_event_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     * Reverts the 'calendar_event_id' column back to NOT NULL.
     * This enforces that every reminder must be linked to a calendar event.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->foreignId('calendar_event_id')->nullable(false)->change();
        });
    }
};