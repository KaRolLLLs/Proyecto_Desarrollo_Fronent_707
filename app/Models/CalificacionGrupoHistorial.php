<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalificacionGrupoHistorial extends Model
{
    protected $table = 'calificacion_grupo_historial';
    protected $primaryKey = 'id_historial';
    public $timestamps = false;

    protected $fillable = [
        'id_calificacion_grupo',
        'id_usuario',
        'nota_anterior',
        'nota_nueva',
        'motivo',
        'fecha_cambio',
    ];

    protected function casts(): array
    {
        return [
            'nota_anterior' => 'decimal:2',
            'nota_nueva' => 'decimal:2',
            'fecha_cambio' => 'datetime',
        ];
    }
}
