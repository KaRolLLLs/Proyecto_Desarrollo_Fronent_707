<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EvaluacionGrupo extends Model
{
    protected $table = 'evaluacion_grupo';
    protected $primaryKey = 'id_evaluacion_grupo';

    protected $fillable = [
        'id_grupo',
        'id_usuario_creador',
        'nombre',
        'tipo',
        'ponderacion',
        'fecha',
        'estado',
        'id_usuario_publicador',
        'fecha_publicacion',
    ];

    protected function casts(): array
    {
        return [
            'ponderacion' => 'decimal:2',
            'fecha' => 'date',
            'fecha_publicacion' => 'datetime',
        ];
    }

    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    public function creador()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_creador', 'id_usuario');
    }

    public function calificaciones()
    {
        return $this->hasMany(CalificacionGrupo::class, 'id_evaluacion_grupo', 'id_evaluacion_grupo');
    }
}
