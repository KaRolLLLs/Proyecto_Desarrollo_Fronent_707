<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TipoSolicitud extends Model
{
    use HasFactory;

    protected $table = 'tipo_solicitud';
    protected $primaryKey = 'id_tipo_solicitud';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'descripcion',
        'requiere_adjunto',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'requiere_adjunto' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function solicitudes()
    {
        return $this->hasMany(Solicitud::class, 'id_tipo_solicitud', 'id_tipo_solicitud');
    }
}
