<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Free soft-deleted emails/staff_nos so composite uniques can be applied cleanly.
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'deleted_at')) {
            $deleted = DB::table('users')->whereNotNull('deleted_at')->get(['id', 'email', 'staff_no']);
            foreach ($deleted as $row) {
                DB::table('users')->where('id', $row->id)->update([
                    'email' => 'deleted+' . $row->id . '+' . $row->email,
                    'staff_no' => ($row->staff_no ? $row->staff_no : 'STF') . '-DEL-' . $row->id,
                ]);
            }
        }

        Schema::table('users', function (Blueprint $table) {
            // Drop global uniques that block the same email/staff_no across labs.
            try {
                $table->dropUnique('users_email_unique');
            } catch (\Throwable $e) {
                // Index name may differ on some installs
            }
            try {
                $table->dropUnique('users_staff_no_unique');
            } catch (\Throwable $e) {
                //
            }
        });

        // Fallback drop by column list if named index drop failed
        $this->dropUniqueIfExists('users', ['email']);
        $this->dropUniqueIfExists('users', ['staff_no']);

        Schema::table('users', function (Blueprint $table) {
            $table->unique(['lab_id', 'email'], 'users_lab_id_email_unique');
            $table->unique(['lab_id', 'staff_no'], 'users_lab_id_staff_no_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            try {
                $table->dropUnique('users_lab_id_email_unique');
            } catch (\Throwable $e) {
                //
            }
            try {
                $table->dropUnique('users_lab_id_staff_no_unique');
            } catch (\Throwable $e) {
                //
            }
            $table->unique('email', 'users_email_unique');
            $table->unique('staff_no', 'users_staff_no_unique');
        });
    }

    private function dropUniqueIfExists(string $table, array $columns): void
    {
        $driver = DB::getDriverName();
        $grouped = [];

        if ($driver === 'sqlite') {
            $indexes = DB::select("PRAGMA index_list('{$table}')");
            foreach ($indexes as $index) {
                if (($index->unique ?? 0) != 1) {
                    continue;
                }
                $name = $index->name ?? null;
                if (!$name || $name === 'PRIMARY') {
                    continue;
                }
                $info = DB::select("PRAGMA index_info('{$name}')");
                $grouped[$name] = array_map(
                    fn ($col) => $col->name ?? null,
                    $info
                );
            }
        } else {
            $indexes = DB::select('SHOW INDEX FROM `' . $table . '` WHERE Non_unique = 0');
            foreach ($indexes as $index) {
                if (($index->Key_name ?? '') === 'PRIMARY') {
                    continue;
                }
                $grouped[$index->Key_name][] = $index->Column_name;
            }
        }

        foreach ($grouped as $name => $cols) {
            if (array_values(array_filter($cols)) === $columns) {
                Schema::table($table, function (Blueprint $blueprint) use ($name) {
                    $blueprint->dropUnique($name);
                });
            }
        }
    }
};
