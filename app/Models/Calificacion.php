<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Calificacion extends Model
{
    use HasFactory;

    protected $table = 'calificacion';
    protected $primaryKey = 'id_calificacion';
    public $timestamps = false;

    protected $fillable = [
        'id_evaluacion',
        'nota',
        'publicada',
        'fecha_registro',
        'fecha_publicacion',
    ];

    protected function casts(): array
    {
        return [
            'nota' => 'decimal:2',
            'publicada' => 'boolean',
            'fecha_registro' => 'datetime',
            'fecha_publicacion' => 'datetime',
        ];
    }

    public function evaluacion()
    {
        return $this->belongsTo(Evaluacion::class, 'id_evaluacion', 'id_evaluacion');
    }
}
