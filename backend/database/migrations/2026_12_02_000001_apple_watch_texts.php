<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El reloj es un Apple Watch: los textos guardados en la base de datos ya no dicen "Smartwatch".
 */
return new class extends Migration
{
    private function fix(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = str_replace('reloj inteligente', 'Apple Watch', $value);

        return preg_replace('/(?<![\w\-\/.])smart ?watch(?![\w-])/iu', 'Apple Watch', $value);
    }

    private function fixTable(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }
        foreach (DB::table($table)->get() as $row) {
            $changes = [];
            foreach ($columns as $column) {
                if (! property_exists($row, $column) || ! is_string($row->$column)) {
                    continue;
                }
                $fixed = $this->fix($row->$column);
                if ($fixed !== $row->$column) {
                    $changes[$column] = $fixed;
                }
            }
            if ($changes) {
                DB::table($table)->where('id', $row->id)->update($changes);
            }
        }
    }

    public function up(): void
    {
        if (Schema::hasTable('site_contents')) {
            $columns = array_diff(Schema::getColumnListing('site_contents'), ['id', 'created_at', 'updated_at']);
            $this->fixTable('site_contents', $columns);
        }
        $this->fixTable('plans', ['name', 'description', 'features']);
        $this->fixTable('users', ['device_names']);
    }

    public function down(): void
    {
        // Sin reversa.
    }
};
