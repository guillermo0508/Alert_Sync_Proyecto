<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * No hay SMS: el aviso del SOS es por correo. Los contactos con correo quedan con el aviso por
 * correo activado (antes la web los creaba con SMS sí y correo no, y no recibían nada).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('contacts')->update(['notify_sms' => false]);
        DB::table('contacts')->whereNotNull('email')->where('email', '!=', '')->update(['notify_email' => true]);

        // Textos de la web guardados en la base de datos: ninguno debe mencionar SMS.
        $replace = [
            'notificaciones por SMS, correo o llamada' => 'avisos por correo con tu ubicación',
            'reciben la alerta por SMS, llamada o correo' => 'reciben la alerta por correo',
            'SMS, correo o llamada' => 'correo',
            'SMS, llamada o correo' => 'correo',
            'SMS o correo' => 'correo',
            'correo o SMS' => 'correo',
            'SMS y correo' => 'correo',
            'correo y SMS' => 'correo',
            'por SMS' => 'por correo',
            'SMS' => 'correo',
        ];
        foreach (DB::table('site_contents')->get() as $row) {
            $changes = [];
            foreach ((array) $row as $column => $value) {
                if (in_array($column, ['id', 'created_at', 'updated_at'], true) || ! is_string($value)) {
                    continue;
                }
                $fixed = str_ireplace(array_keys($replace), array_values($replace), $value);
                if ($fixed !== $value) {
                    $changes[$column] = $fixed;
                }
            }
            if ($changes) {
                DB::table('site_contents')->where('id', $row->id)->update($changes);
            }
        }
    }

    public function down(): void
    {
        // Sin reversa.
    }
};
