<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CursoController;
use App\Http\Controllers\PeriodoController;
use App\Http\Controllers\GrupoController;
use App\Http\Controllers\EstudianteController;
use App\Http\Controllers\DocenteController;
use App\Http\Controllers\MatriculaController;
use App\Http\Controllers\AcademicoController;
use App\Http\Controllers\SolicitudController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\DashboardController;

// Verificación de conectividad para Vue
Route::get('/ping', function () {
    return response()->json([
        'status'    => 'success',
        'message'   => 'API de Sistema Inglés conectada y funcionando correctamente.',
        'timestamp' => now()->toIso8601String(),
    ]);
});

Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/register', [AuthController::class, 'registerEstudiante']);

Route::middleware('auth:api')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });

    Route::get('/cursos', [CursoController::class, 'index']);
    Route::get('/cursos/{curso}', [CursoController::class, 'show']);
    Route::middleware('role:administrador,coordinador,docente')->post('/cursos', [CursoController::class, 'store']);
    Route::middleware('role:administrador,coordinador,docente')->put('/cursos/{curso}', [CursoController::class, 'update']);
    Route::middleware('role:administrador,coordinador,docente')->patch('/cursos/{curso}', [CursoController::class, 'update']);
    Route::get('/periodos/activos', [PeriodoController::class, 'activos']);
    Route::middleware('role:administrador,coordinador,docente')->get('/estudiantes/disponibles', [EstudianteController::class, 'disponibles']);
    Route::middleware('role:administrador,coordinador')->group(function () {
        Route::delete('/cursos/{curso}', [CursoController::class, 'destroy']);
        Route::put('/cursos/{curso}/revisar', [CursoController::class, 'revisar']);
        Route::get('/dashboard/resumen', [DashboardController::class, 'resumen']);
        Route::put('/periodos/{id}/activar', [PeriodoController::class, 'activar']);
        Route::apiResource('periodos', PeriodoController::class);
        Route::apiResource('estudiantes', EstudianteController::class)->except(['destroy']);
        Route::apiResource('docentes', DocenteController::class)->except(['destroy']);
        Route::put('/solicitudes/{id}/atender', [SolicitudController::class, 'cambiarEstado']);
    });
    Route::get('/grupos', [GrupoController::class, 'index']);
    Route::get('/grupos/{grupo}', [GrupoController::class, 'show']);
    Route::middleware('role:administrador,coordinador,docente')->group(function () {
        Route::post('/grupos', [GrupoController::class, 'store']);
        Route::put('/grupos/{grupo}', [GrupoController::class, 'update']);
        Route::patch('/grupos/{grupo}', [GrupoController::class, 'update']);
        Route::delete('/grupos/{grupo}', [GrupoController::class, 'destroy']);
    });

    Route::get('/matriculas', [MatriculaController::class, 'index']);
    Route::middleware('role:administrador,coordinador,docente')->post('/matriculas', [MatriculaController::class, 'store']);
    Route::middleware('role:estudiante')->post('/matriculas/solicitar', [MatriculaController::class, 'solicitar']);
    Route::middleware('role:administrador,coordinador,docente')->put('/matriculas/{id}/estado', [MatriculaController::class, 'cambiarEstado']);

    Route::prefix('academico')->group(function () {
        Route::middleware('role:administrador,coordinador,docente')->group(function () {
        Route::get('/grupos/{id}/asistencias', [AcademicoController::class, 'getAsistenciasGrupo']);
        Route::post('/asistencias', [AcademicoController::class, 'guardarAsistencias']);
        Route::get('/grupos/{id}/calificaciones', [AcademicoController::class, 'getCalificacionesGrupo']);
        Route::post('/evaluaciones-grupo', [AcademicoController::class, 'crearEvaluacionGrupo']);
        Route::put('/evaluaciones-grupo/{id}', [AcademicoController::class, 'actualizarEvaluacionGrupo']);
        Route::put('/evaluaciones-grupo/{id}/publicar', [AcademicoController::class, 'publicarEvaluacionGrupo']);
        Route::put('/evaluaciones-grupo/{idEvaluacion}/matriculas/{idMatricula}/calificacion', [AcademicoController::class, 'guardarCalificacionGrupo']);
        Route::post('/calificaciones', [AcademicoController::class, 'registrarCalificacion']);
        Route::put('/calificaciones/{id}/publicar', [AcademicoController::class, 'publicarCalificacion']);
        });
        Route::middleware('role:estudiante')->group(function () {
            Route::get('/mis-calificaciones', [AcademicoController::class, 'misCalificaciones']);
            Route::get('/mis-asistencias', [AcademicoController::class, 'misAsistencias']);
        });
    });

    Route::get('/solicitudes/tipos', [SolicitudController::class, 'getTipos']);
    Route::get('/solicitudes', [SolicitudController::class, 'index']);
    Route::post('/solicitudes', [SolicitudController::class, 'store']);
    Route::get('/solicitudes/{id}', [SolicitudController::class, 'show']);

    Route::get('/notificaciones', [NotificacionController::class, 'index']);
    Route::put('/notificaciones/marcar-todas-leidas', [NotificacionController::class, 'marcarTodasLeidas']);
    Route::put('/notificaciones/{id}/leer', [NotificacionController::class, 'marcarLeida']);
});
