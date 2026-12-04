<?php

use Illuminate\Support\Facades\Broadcast;
use App\Models\Usuario;

Broadcast::channel('records.{module}', function (Usuario $user, string $module) {
    $roles = [
        'calificaciones' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'cursos' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'dashboard' => ['administrador', 'coordinador'],
        'docentes' => ['administrador', 'coordinador'],
        'estudiantes' => ['administrador', 'coordinador'],
        'grupos' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'matriculas' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'notificaciones' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'periodos' => ['administrador', 'coordinador'],
        'solicitudes' => ['administrador', 'coordinador', 'docente', 'estudiante'],
        'tipos' => ['administrador', 'coordinador', 'docente', 'estudiante'],
    ];

    return in_array($user->rol, $roles[$module] ?? [], true);
});
