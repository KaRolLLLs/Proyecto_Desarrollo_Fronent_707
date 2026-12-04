<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Matricula extends Model
{
    use HasFactory;

    protected $table = 'matricula';
    protected $primaryKey = 'id_matricula';
    public $timestamps = false;

    protected $fillable = [
        'id_estudiante',
        'id_grupo',
        'fecha_matricula',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'fecha_matricula' => 'datetime',
        ];
    }

    public function estudiante()
    {
        return $this->belongsTo(Estudiante::class, 'id_estudiante', 'id_estudiante');
    }

    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    public function asistencias()
    {
        return $this->hasMany(Asistencia::class, 'id_matricula', 'id_matricula')
            ->orderByDesc('fecha');
    }

    public function evaluaciones()
    {
        return $this->hasMany(Evaluacion::class, 'id_matricula', 'id_matricula');
    }
}
