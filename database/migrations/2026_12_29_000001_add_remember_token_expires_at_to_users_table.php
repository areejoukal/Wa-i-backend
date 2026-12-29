<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'remember_token_expires_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('remember_token_expires_at')->nullable()->after('remember_token');
            });
        }

        // التوكنات القديمة محفوظة كنص صريح وبلا انتهاء؛ تبطل كلها
        // وسيصدر توكن جديد (hash فقط) عند أول تسجيل دخول مع "تذكرني".
        DB::table('users')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'remember_token_expires_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('remember_token_expires_at');
            });
        }
    }
};
