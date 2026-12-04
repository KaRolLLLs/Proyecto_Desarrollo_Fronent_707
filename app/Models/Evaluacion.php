<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Evaluacion extends Model
{
    use HasFactory;

    protected $table = 'evaluacion';
    protected $primaryKey = 'id_evaluacion';
    public $timestamps = false;

    protected $fillable = [
        'id_matricula',
        'nombre',
        'tipo',
        'ponderacion',
        'fecha',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'ponderacion' => 'decimal:2',
        ];
    }

    public function matricula()
    {
        return $this->belongsTo(Matricula::class, 'id_matricula', 'id_matricula');
    }

    public function calificacion()
    {
        return $this->hasOne(Calificacion::class, 'id_evaluacion', 'id_evaluacion');
    }
}
