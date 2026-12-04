<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Grupo extends Model
{
    use HasFactory;

    protected $table = 'grupo';
    protected $primaryKey = 'id_grupo';
    public $timestamps = false;

    protected $fillable = [
        'id_curso',
        'id_periodo',
        'id_docente',
        'clave',
        'aula',
        'cupo_max',
        'estado',
    ];

    public function curso()
    {
        return $this->belongsTo(Curso::class, 'id_curso', 'id_curso');
    }

    public function periodo()
    {
        return $this->belongsTo(Periodo::class, 'id_periodo', 'id_periodo');
    }

    public function docente()
    {
        return $this->belongsTo(Docente::class, 'id_docente', 'id_docente');
    }

    public function horarios()
    {
        return $this->hasMany(HorarioGrupo::class, 'id_grupo', 'id_grupo');
    }

    public function matriculas()
    {
        return $this->hasMany(Matricula::class, 'id_grupo', 'id_grupo');
    }
}
