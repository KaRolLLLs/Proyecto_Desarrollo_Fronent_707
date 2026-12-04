<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class Usuario extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $table = 'usuario';
    protected $primaryKey = 'id_usuario';
    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'correo',
        'contrasena_hash',
        'rol',
        'estado',
        'intentos_fallidos',
        'bloqueado_hasta',
        'ultimo_acceso',
    ];

    protected $hidden = [
        'contrasena_hash',
    ];

    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
            'bloqueado_hasta' => 'datetime',
            'ultimo_acceso' => 'datetime',
            'fecha_creacion' => 'datetime',
        ];
    }

    /**
     * Mapeo del campo de contraseña para la autenticación de Laravel.
     */
    public function getAuthPassword()
    {
        return $this->contrasena_hash;
    }

    /**
     * Clave primaria para el token JWT.
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Claims personalizados incluidos en el payload del token JWT.
     */
    public function getJWTCustomClaims(): array
    {
        return [
            'id_usuario' => $this->id_usuario,
            'nombre'     => $this->nombre,
            'correo'     => $this->correo,
            'rol'        => $this->rol,
        ];
    }

    /**
     * Relación con perfil de estudiante.
     */
    public function estudiante()
    {
        return $this->hasOne(Estudiante::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Relación con perfil de docente.
     */
    public function docente()
    {
        return $this->hasOne(Docente::class, 'id_usuario', 'id_usuario');
    }
}
