<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * أعمدة يستخدمها الكود ولم تكن تنشئها migrations الأصلية،
 * فكانت قاعدة البيانات الجديدة تنكسر عند أول استخدام لها.
 * كل إضافة محروسة بـ hasColumn لتعمل على قاعدة قديمة أضيف
 * فيها العمود يدويا دون أن تفشل.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_challenges', 'task_id')) {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->unsignedBigInteger('task_id')->nullable()->index();
            });

            try {
                Schema::table('user_challenges', function (Blueprint $table) {
                    $table->foreign('task_id')->references('id')->on('tasks')->nullOnDelete();
                });
            } catch (\Throwable $e) {
                // العمود موجود الآن؛ إن تعذر المفتاح الخارجي لبيانات قديمة
                // يبقى الربط منطقيا عبر الكود ولا ينكسر التثبيت.
            }
        }

        if (!Schema::hasColumn('reminders', 'is_read')) {
            Schema::table('reminders', function (Blueprint $table) {
                $table->boolean('is_read')->default(false);
            });
        }

        if (!Schema::hasColumn('challenges', 'description')) {
            Schema::table('challenges', function (Blueprint $table) {
                $table->text('description')->nullable();
            });
        }

        if (!Schema::hasColumn('users', 'bio')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('bio')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_challenges', 'task_id')) {
            try {
                Schema::table('user_challenges', function (Blueprint $table) {
                    $table->dropForeign(['task_id']);
                });
            } catch (\Throwable $e) {
                // لا مفتاح خارجي؛ نكمل لحذف العمود.
            }

            Schema::table('user_challenges', function (Blueprint $table) {
                $table->dropColumn('task_id');
            });
        }

        foreach (['reminders' => 'is_read', 'challenges' => 'description', 'users' => 'bio'] as $tableName => $column) {
            if (Schema::hasColumn($tableName, $column)) {
                Schema::table($tableName, function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
