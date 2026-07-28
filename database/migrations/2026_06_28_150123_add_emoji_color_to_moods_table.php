<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Add emoji and color columns to moods table
     * Allows storing emoji and color for each mood entry
     */
    public function up()
    {
        Schema::table('moods', function (Blueprint $table) {
            $table->string('emoji')->nullable()->after('mood_label');
            $table->string('color')->nullable()->after('emoji');
        });
    }

    /**
     * Reverse the migrations: Drop the added columns
     */
    public function down()
    {
        Schema::table('moods', function (Blueprint $table) {
            $table->dropColumn(['emoji', 'color']);
        });
    }
};
