<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Solicitud extends Model
{
    use HasFactory;

    protected $table = 'solicitud';
    protected $primaryKey = 'id_solicitud';
    public $timestamps = false;

    protected $fillable = [
        'folio',
        'id_usuario_solicitante',
        'id_tipo_solicitud',
        'id_usuario_responsable',
        'id_grupo',
        'asunto',
        'descripcion',
        'estado',
        'respuesta',
        'fecha_creacion',
        'fecha_actualizacion',
        'fecha_resolucion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_creacion' => 'datetime',
            'fecha_actualizacion' => 'datetime',
            'fecha_resolucion' => 'datetime',
        ];
    }

    public function solicitante()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_solicitante', 'id_usuario');
    }

    public function responsable()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario_responsable', 'id_usuario');
    }

    public function tipo()
    {
        return $this->belongsTo(TipoSolicitud::class, 'id_tipo_solicitud', 'id_tipo_solicitud');
    }

    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'id_grupo', 'id_grupo');
    }

    public function historial()
    {
        return $this->hasMany(SolicitudHistorial::class, 'id_solicitud', 'id_solicitud')->orderBy('fecha_cambio', 'desc');
    }
}
