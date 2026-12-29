<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// فهارس مركبة لأكثر الاستعلامات تكرارا: بيانات مستخدم واحد مرتبة بالتاريخ.
// بدونها يبطأ كل استعلام كلما كبر عدد المستخدمين والصفوف.
return new class extends Migration
{
    private array $indexes = [
        'tasks' => [['user_id', 'date'], ['user_id', 'is_completed']],
        'moods' => [['user_id', 'date']],
        'calendar_events' => [['user_id', 'date']],
        'notifications' => [['user_id', 'is_read'], ['user_id', 'created_at']],
        'reminders' => [['user_id', 'remind_at']],
        'brain_dumps' => [['user_id', 'created_at']],
        'ai_chat_histories' => [['user_id', 'created_at']],
        'achievements' => [['user_id', 'category']],
        'user_challenges' => [['user_id', 'status']],
        'personal_access_tokens' => [['tokenable_id', 'tokenable_type']],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $columnsList) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columnsList as $columns) {
                $missing = array_filter($columns, fn ($c) => !Schema::hasColumn($table, $c));
                if ($missing) {
                    continue;
                }
                $name = $table.'_'.implode('_', $columns).'_scale_idx';
                try {
                    Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                        $blueprint->index($columns, $name);
                    });
                } catch (\Throwable $e) {
                    // الفهرس موجود مسبقا بصيغة أخرى، لا نوقف النشر
                }
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $columnsList) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($columnsList as $columns) {
                $name = $table.'_'.implode('_', $columns).'_scale_idx';
                try {
                    Schema::table($table, function (Blueprint $blueprint) use ($name) {
                        $blueprint->dropIndex($name);
                    });
                } catch (\Throwable $e) {
                }
            }
        }
    }
};
