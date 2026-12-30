<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

        if (DB::getDriverName() === 'mysql') { DB::statement('SET FOREIGN_KEY_CHECKS=0'); }

        $foreignKeys = $this->getForeignKeys('user_challenges');

        Schema::table('user_challenges', function (Blueprint $table) use ($foreignKeys) {
            if (in_array('user_challenges_user_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_user_id_foreign');
            }
            if (in_array('user_challenges_challenge_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_challenge_id_foreign');
            }
            if (in_array('user_challenges_task_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_task_id_foreign');
            }
        });

        if (!Schema::hasColumn('user_challenges', 'date')) {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->date('date')->nullable()->after('challenge_id');
            });
        }

        try {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->dropUnique('user_challenges_user_id_challenge_id_unique');
            });
        } catch (\Exception $e) {

        }

        try {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->unique(['user_id', 'challenge_id', 'date'], 'uc_user_challenge_date_unique');
            });
        } catch (\Exception $e) {
        }

        Schema::table('user_challenges', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('challenge_id')->references('id')->on('challenges')->onDelete('cascade');
            if (Schema::hasColumn('user_challenges', 'task_id')) {
                $table->foreign('task_id')->references('id')->on('tasks')->onDelete('set null');
            }
        });

        if (DB::getDriverName() === 'mysql') { DB::statement('SET FOREIGN_KEY_CHECKS=1'); }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') { DB::statement('SET FOREIGN_KEY_CHECKS=0'); }

        $foreignKeys = $this->getForeignKeys('user_challenges');

        Schema::table('user_challenges', function (Blueprint $table) use ($foreignKeys) {
            if (in_array('user_challenges_user_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_user_id_foreign');
            }
            if (in_array('user_challenges_challenge_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_challenge_id_foreign');
            }
            if (in_array('user_challenges_task_id_foreign', $foreignKeys)) {
                $table->dropForeign('user_challenges_task_id_foreign');
            }
        });

        try {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->dropUnique('uc_user_challenge_date_unique');
            });
        } catch (\Exception $e) {
        }

        if (Schema::hasColumn('user_challenges', 'date')) {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->dropColumn('date');
            });
        }

        try {
            Schema::table('user_challenges', function (Blueprint $table) {
                $table->unique(['user_id', 'challenge_id']);
            });
        } catch (\Exception $e) {
        }

        Schema::table('user_challenges', function (Blueprint $table) {
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('challenge_id')->references('id')->on('challenges')->onDelete('cascade');
            if (Schema::hasColumn('user_challenges', 'task_id')) {
                $table->foreign('task_id')->references('id')->on('tasks')->onDelete('set null');
            }
        });

        if (DB::getDriverName() === 'mysql') { DB::statement('SET FOREIGN_KEY_CHECKS=1'); }
    }

    /**
     * Get all foreign keys for a table.
     */
    private function getForeignKeys(string $table): array
    {
        try {
            $database = config('database.connections.mysql.database');
            $result = DB::select("
                SELECT CONSTRAINT_NAME 
                FROM information_schema.KEY_COLUMN_USAGE 
                WHERE TABLE_SCHEMA = ? 
                AND TABLE_NAME = ? 
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ", [$database, $table]);

            return array_map(function ($row) {
                return $row->CONSTRAINT_NAME;
            }, $result);
        } catch (\Exception $e) {
            return [];
        }
    }
};