<?php

namespace App\Providers;

use App\Events\RecordsChanged;
use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CalificacionGrupo;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\EvaluacionGrupo;
use App\Models\Grupo;
use App\Models\HorarioGrupo;
use App\Models\Matricula;
use App\Models\Notificacion;
use App\Models\Periodo;
use App\Models\Solicitud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::saved(fn (Model $model) => $this->broadcastModelChange($model));
        Model::deleted(fn (Model $model) => $this->broadcastModelChange($model));
    }

    private function broadcastModelChange(Model $model): void
    {
        $modules = match (true) {
            $model instanceof Curso => ['cursos', 'dashboard'],
            $model instanceof Periodo => ['periodos', 'dashboard'],
            $model instanceof Estudiante => ['estudiantes', 'dashboard'],
            $model instanceof Docente => ['docentes', 'dashboard'],
            $model instanceof Grupo, $model instanceof HorarioGrupo => ['grupos', 'dashboard'],
            $model instanceof Matricula => ['matriculas', 'dashboard'],
            $model instanceof Solicitud => ['solicitudes', 'dashboard'],
            $model instanceof Notificacion => ['notificaciones'],
            $model instanceof Calificacion, $model instanceof Evaluacion,
            $model instanceof CalificacionGrupo, $model instanceof EvaluacionGrupo => ['calificaciones', 'dashboard'],
            $model instanceof Asistencia => ['matriculas', 'dashboard'],
            default => [],
        };

        foreach ($modules as $module) {
            DB::afterCommit(static fn () => RecordsChanged::dispatch($module));
        }
    }
}
