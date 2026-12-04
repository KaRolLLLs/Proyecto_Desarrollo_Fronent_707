<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalificacionGrupo extends Model
{
    protected $table = 'calificacion_grupo';
    protected $primaryKey = 'id_calificacion_grupo';

    protected $fillable = [
        'id_evaluacion_grupo',
        'id_matricula',
        'nota',
        'id_usuario_registro',
    ];

    protected function casts(): array
    {
        return [
            'nota' => 'decimal:2',
        ];
    }

    public function evaluacion()
    {
        return $this->belongsTo(EvaluacionGrupo::class, 'id_evaluacion_grupo', 'id_evaluacion_grupo');
    }

    public function matricula()
    {
        return $this->belongsTo(Matricula::class, 'id_matricula', 'id_matricula');
    }

    public function historial()
    {
        return $this->hasMany(CalificacionGrupoHistorial::class, 'id_calificacion_grupo', 'id_calificacion_grupo')
            ->orderByDesc('fecha_cambio');
    }
}
