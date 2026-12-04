<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Curso extends Model
{
    use HasFactory;

    protected $table = 'curso';
    protected $primaryKey = 'id_curso';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'nivel_mcer',
        'descripcion',
        'id_curso_prerrequisito',
        'activo',
        'estado_revision',
        'id_usuario_creador',
        'id_usuario_revisor',
        'comentario_revision',
        'fecha_revision',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'fecha_revision' => 'datetime',
        ];
    }

    public function prerrequisito()
    {
        return $this->belongsTo(Curso::class, 'id_curso_prerrequisito', 'id_curso');
    }

    public function grupos()
    {
        return $this->hasMany(Grupo::class, 'id_curso', 'id_curso');
    }

    public function creador()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_creador', 'id_usuario');
    }

    public function revisor()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_revisor', 'id_usuario');
    }
}
