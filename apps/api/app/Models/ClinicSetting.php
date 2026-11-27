<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Singleton de configuración del consultorio (una fila por tenant).
 * Usa ClinicSetting::current() para leer/crear la fila bajo demanda.
 */
class ClinicSetting extends Model
{
    use HasUuids;

    protected $guarded = [];

    public static function current(): self
    {
        return static::query()->first() ?? static::create([]);
    }
}
