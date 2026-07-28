<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Add social login columns to users table
     * Stores provider information for Google, Facebook, LinkedIn authentication
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('provider_id')->nullable()->after('email');
            $table->string('provider_name')->nullable()->after('provider_id');
            $table->string('avatar')->nullable()->after('profile_image');
        });
    }

    /**
     * Reverse the migrations: Drop the added columns
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['provider_id', 'provider_name', 'avatar']);
        });
    }
};