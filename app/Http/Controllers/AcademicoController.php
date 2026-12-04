<?php

namespace App\Http\Controllers;

use App\Models\Asistencia;
use App\Models\Calificacion;
use App\Models\CalificacionGrupo;
use App\Models\CalificacionGrupoHistorial;
use App\Models\Evaluacion;
use App\Models\EvaluacionGrupo;
use App\Models\Matricula;
use App\Models\Grupo;
use App\Models\Notificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class AcademicoController extends Controller
{
    // ==========================================
    // ASISTENCIAS
    // ==========================================

    public function getAsistenciasGrupo($idGrupo, Request $request)
    {
        try {
            $request->validate([
                'fecha' => 'nullable|date',
            ]);
            $fecha = $request->input('fecha') ?: now()->toDateString();

            $grupo = Grupo::with('curso')->find($idGrupo);
            if (!$grupo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Grupo no encontrado.',
                ], 404);
            }
            if (!$this->canManageGroup($request->user('api'), $grupo)) {
                return response()->json(['status' => 'error', 'message' => 'Solo puedes gestionar grupos asignados a tu perfil.'], 403);
            }

            $matriculas = Matricula::with(['estudiante.usuario'])
                ->where('id_grupo', $idGrupo)
                ->where('estado', 'activa')
                ->get();

            $asistencias = Asistencia::whereIn('id_matricula', $matriculas->pluck('id_matricula'))
                ->where('fecha', $fecha)
                ->get()
                ->keyBy('id_matricula');

            $listado = $matriculas->map(function ($m) use ($asistencias) {
                $asistencia = $asistencias->get($m->id_matricula);
                return [
                    'id_matricula'         => $m->id_matricula,
                    'id_estudiante'        => $m->id_estudiante,
                    'nombre'               => $m->estudiante->usuario->nombre,
                    'codigo_institucional' => $m->estudiante->codigo_institucional,
                    'estado_asistencia'    => $asistencia ? $asistencia->estado : 'presente',
                    'id_asistencia'        => $asistencia ? $asistencia->id_asistencia : null,
                ];
            });

            return response()->json([
                'status'      => 'success',
                'fecha'       => $fecha,
                'grupo'       => $grupo,
                'asistencias' => $listado,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'La fecha indicada no es válida.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener asistencias del grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function guardarAsistencias(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'id_grupo'      => 'nullable|integer|exists:grupo,id_grupo',
                'fecha'         => 'required|date',
                'asistencias'   => 'required|array',
                'asistencias.*.id_matricula' => 'required|integer|exists:matricula,id_matricula',
                'asistencias.*.estado'       => 'required|in:presente,falta,retardo,justificada',
            ]);

            $matriculas = Matricula::whereIn('id_matricula', collect($request->asistencias)->pluck('id_matricula'))
                ->where('estado', 'activa')
                ->lockForUpdate()
                ->get();
            if (count($matriculas) !== count($request->asistencias)) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Una o más matrículas no existen, no están activas o no pertenecen a este grupo.',
                ], 422);
            }

            $groupIds = $matriculas->pluck('id_grupo')->unique();
            if ($groupIds->count() !== 1
                || ($request->filled('id_grupo') && (int) $groupIds->first() !== (int) $request->id_grupo)) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Todas las asistencias deben pertenecer al mismo grupo seleccionado.',
                ], 422);
            }

            $grupo = Grupo::find($groupIds->first());
            if (!$this->canManageGroup($request->user('api'), $grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Solo puedes registrar asistencia en tus grupos asignados.'], 403);
            }

            $fecha = $request->fecha;

            foreach ($request->asistencias as $item) {
                Asistencia::updateOrCreate(
                    [
                        'id_matricula' => $item['id_matricula'],
                        'fecha'        => $fecha,
                    ],
                    [
                        'estado'       => $item['estado'],
                    ]
                );
            }

            DB::commit();

            return response()->json([
                'status'  => 'success',
                'message' => 'Asistencias guardadas exitosamente para la fecha ' . $fecha . '.',
                'registros' => count($request->asistencias),
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al guardar asistencias.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    // ==========================================
    // EVALUACIONES Y CALIFICACIONES
    // ==========================================

    public function getCalificacionesGrupo($idGrupo)
    {
        try {
            $grupo = Grupo::with(['curso'])->find($idGrupo);
            if (!$grupo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Grupo no encontrado.',
                ], 404);
            }
            if (!$this->canManageGroup(request()->user('api'), $grupo)) {
                return response()->json(['status' => 'error', 'message' => 'Solo puedes gestionar grupos asignados a tu perfil.'], 403);
            }

            $matriculas = Matricula::with([
                'estudiante.usuario',
                'evaluaciones.calificacion',
            ])->where('id_grupo', $idGrupo)->where('estado', 'activa')->get();
            $evaluaciones = EvaluacionGrupo::with(['calificaciones.historial'])
                ->where('id_grupo', $idGrupo)
                ->orderBy('fecha')
                ->orderBy('id_evaluacion_grupo')
                ->get();
            $ponderacionTotal = round((float) $evaluaciones->sum('ponderacion'), 2);
            $promedios = $matriculas->map(function ($matricula) use ($evaluaciones, $ponderacionTotal) {
                $puntos = 0;
                $todasLasNotas = $evaluaciones->isNotEmpty();
                $todasPublicadas = $evaluaciones->isNotEmpty();

                foreach ($evaluaciones as $evaluacion) {
                    $calificacion = $evaluacion->calificaciones
                        ->firstWhere('id_matricula', $matricula->id_matricula);
                    if (!$calificacion) {
                        $todasLasNotas = false;
                        if ($evaluacion->estado === 'publicada') {
                            $todasPublicadas = false;
                        }
                        continue;
                    }
                    if ($evaluacion->estado === 'publicada') {
                        $puntos += (float) $calificacion->nota * (float) $evaluacion->ponderacion / 100;
                    } else {
                        $todasPublicadas = false;
                    }
                }

                $completo = $todasLasNotas && $todasPublicadas && $ponderacionTotal === 100.0;
                return [
                    'id_matricula' => $matricula->id_matricula,
                    'puntos_ponderados' => round($puntos, 2),
                    'ponderacion_total' => $ponderacionTotal,
                    'nota_final' => $completo ? round($puntos, 2) : null,
                    'completo' => $completo,
                ];
            });

            return response()->json([
                'status'     => 'success',
                'grupo'      => $grupo,
                'matriculas' => $matriculas,
                'evaluaciones' => $evaluaciones,
                'ponderacion_total' => $ponderacionTotal,
                'promedios' => $promedios,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener calificaciones del grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function crearEvaluacionGrupo(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'id_grupo' => 'required|integer|exists:grupo,id_grupo',
                'nombre' => 'required|string|max:80',
                'tipo' => 'required|in:parcial,final,actividad,otro',
                'ponderacion' => 'required|numeric|between:0.01,100',
                'fecha' => 'nullable|date',
            ]);

            $grupo = Grupo::lockForUpdate()->find($request->id_grupo);
            if (!$this->canManageGroup($request->user('api'), $grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No puedes crear evaluaciones para este grupo.'], 403);
            }

            $ponderacionActual = (float) EvaluacionGrupo::where('id_grupo', $grupo->id_grupo)->sum('ponderacion');
            if (round($ponderacionActual + (float) $request->ponderacion, 2) > 100) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Las ponderaciones de las evaluaciones del grupo no pueden superar el 100%.',
                ], 422);
            }

            $evaluacion = EvaluacionGrupo::create([
                'id_grupo' => $grupo->id_grupo,
                'id_usuario_creador' => $request->user('api')->id_usuario,
                'nombre' => $request->nombre,
                'tipo' => $request->tipo,
                'ponderacion' => $request->ponderacion,
                'fecha' => $request->fecha,
                'estado' => 'borrador',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Evaluación creada para el grupo.',
                'evaluacion' => $evaluacion,
                'ponderacion_total' => round($ponderacionActual + (float) $evaluacion->ponderacion, 2),
            ], 201);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Error al crear la evaluación.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function actualizarEvaluacionGrupo(Request $request, $idEvaluacion)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'nombre' => 'required|string|max:80',
                'tipo' => 'required|in:parcial,final,actividad,otro',
                'ponderacion' => 'required|numeric|between:0.01,100',
                'fecha' => 'nullable|date',
            ]);

            $evaluacion = EvaluacionGrupo::find($idEvaluacion);
            if (!$evaluacion) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Evaluación no encontrada.'], 404);
            }
            $grupo = Grupo::lockForUpdate()->find($evaluacion->id_grupo);
            $evaluacion = EvaluacionGrupo::lockForUpdate()->find($idEvaluacion);
            if (!$this->canManageGroup($request->user('api'), $grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No puedes modificar esta evaluación.'], 403);
            }
            if ($evaluacion->estado !== 'borrador') {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Una evaluación publicada no se puede modificar.'], 422);
            }

            $ponderacionActual = (float) EvaluacionGrupo::where('id_grupo', $evaluacion->id_grupo)
                ->where('id_evaluacion_grupo', '!=', $evaluacion->id_evaluacion_grupo)
                ->sum('ponderacion');
            if (round($ponderacionActual + (float) $request->ponderacion, 2) > 100) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Las ponderaciones de las evaluaciones del grupo no pueden superar el 100%.',
                ], 422);
            }

            $evaluacion->update($request->only(['nombre', 'tipo', 'ponderacion', 'fecha']));
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Evaluación actualizada.',
                'evaluacion' => $evaluacion,
                'ponderacion_total' => round($ponderacionActual + (float) $evaluacion->ponderacion, 2),
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Error al actualizar la evaluación.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function guardarCalificacionGrupo(Request $request, $idEvaluacion, $idMatricula)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'nota' => 'required|numeric|between:0,100',
                'motivo' => 'nullable|string|max:500',
            ]);

            $evaluacion = EvaluacionGrupo::lockForUpdate()->find($idEvaluacion);
            if (!$evaluacion) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Evaluación no encontrada.'], 404);
            }
            if (!$this->canManageGroup($request->user('api'), $evaluacion->grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No puedes calificar este grupo.'], 403);
            }

            $matricula = Matricula::with('estudiante.usuario')
                ->where('id_matricula', $idMatricula)
                ->where('id_grupo', $evaluacion->id_grupo)
                ->where('estado', 'activa')
                ->lockForUpdate()
                ->first();
            if (!$matricula) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'La matrícula no está activa en este grupo.'], 422);
            }

            $calificacion = CalificacionGrupo::where('id_evaluacion_grupo', $evaluacion->id_evaluacion_grupo)
                ->where('id_matricula', $matricula->id_matricula)
                ->lockForUpdate()
                ->first();
            $motivo = trim((string) $request->input('motivo', ''));
            if ($evaluacion->estado === 'publicada' && $motivo === '') {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Para corregir una nota publicada debes indicar el motivo.',
                ], 422);
            }

            $notaAnterior = $calificacion?->nota;
            $registrarCambio = $evaluacion->estado === 'publicada'
                && (!$calificacion || (float) $notaAnterior !== (float) $request->nota);

            if (!$calificacion) {
                $calificacion = new CalificacionGrupo([
                    'id_evaluacion_grupo' => $evaluacion->id_evaluacion_grupo,
                    'id_matricula' => $matricula->id_matricula,
                ]);
            }
            $calificacion->nota = $request->nota;
            $calificacion->id_usuario_registro = $request->user('api')->id_usuario;
            $calificacion->save();

            if ($registrarCambio) {
                CalificacionGrupoHistorial::create([
                    'id_calificacion_grupo' => $calificacion->id_calificacion_grupo,
                    'id_usuario' => $request->user('api')->id_usuario,
                    'nota_anterior' => $notaAnterior,
                    'nota_nueva' => $request->nota,
                    'motivo' => $motivo,
                    'fecha_cambio' => now(),
                ]);
            }

            if ($registrarCambio) {
                Notificacion::create([
                    'id_usuario' => $matricula->estudiante->id_usuario,
                    'tipo' => 'calificacion',
                    'titulo' => 'Nota corregida: ' . $evaluacion->nombre,
                    'mensaje' => 'Tu nota de ' . $evaluacion->nombre . ' cambió a '
                        . number_format((float) $calificacion->nota, 2) . '. Motivo: ' . $motivo,
                    'leida' => false,
                    'fecha_creacion' => now(),
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $evaluacion->estado !== 'publicada'
                    ? 'Calificación guardada.'
                    : ($registrarCambio
                        ? 'Corrección guardada y registrada en el historial.'
                        : 'La calificación no cambió.'),
                'calificacion' => $calificacion->load('historial'),
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Error al guardar la calificación.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function publicarEvaluacionGrupo(Request $request, $idEvaluacion)
    {
        DB::beginTransaction();
        try {
            $evaluacion = EvaluacionGrupo::lockForUpdate()->find($idEvaluacion);
            if (!$evaluacion) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Evaluación no encontrada.'], 404);
            }
            if (!$this->canManageGroup($request->user('api'), $evaluacion->grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No puedes publicar esta evaluación.'], 403);
            }
            if ($evaluacion->estado !== 'borrador') {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'La evaluación ya fue publicada.'], 422);
            }

            $matriculasActivas = Matricula::with('estudiante')
                ->where('id_grupo', $evaluacion->id_grupo)
                ->where('estado', 'activa')
                ->lockForUpdate()
                ->get();
            if ($matriculasActivas->isEmpty()) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No hay alumnos activos para publicar esta evaluación.'], 422);
            }

            $notasRegistradas = CalificacionGrupo::where('id_evaluacion_grupo', $evaluacion->id_evaluacion_grupo)
                ->whereIn('id_matricula', $matriculasActivas->pluck('id_matricula'))
                ->count();
            if ($notasRegistradas !== $matriculasActivas->count()) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Registra la nota de todos los alumnos activos antes de publicar.',
                ], 422);
            }

            $evaluacion->estado = 'publicada';
            $evaluacion->id_usuario_publicador = $request->user('api')->id_usuario;
            $evaluacion->fecha_publicacion = now();
            $evaluacion->save();

            foreach ($matriculasActivas as $matricula) {
                Notificacion::create([
                    'id_usuario' => $matricula->estudiante->id_usuario,
                    'tipo' => 'calificacion',
                    'titulo' => 'Calificación publicada: ' . $evaluacion->nombre,
                    'mensaje' => 'Ya puedes consultar la calificación de ' . $evaluacion->nombre . '.',
                    'leida' => false,
                    'fecha_creacion' => now(),
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Evaluación publicada para todos los alumnos del grupo.',
                'evaluacion' => $evaluacion,
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Error al publicar la evaluación.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function registrarCalificacion(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'id_matricula' => 'required|integer|exists:matricula,id_matricula',
                'nombre'       => 'required|string|max:80',
                'tipo'         => 'required|in:parcial,final,actividad,otro',
                'ponderacion'  => 'required|numeric|between:0,100',
                'fecha'        => 'nullable|date',
                'nota'         => 'required|numeric|between:0,100',
                'publicada'    => 'boolean',
            ]);

            $matricula = Matricula::with('grupo')->find($request->id_matricula);
            if (!$matricula || !$this->canManageGroup($request->user('api'), $matricula->grupo)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No tienes permiso para calificar esta matrícula.'], 403);
            }

            $evaluacion = Evaluacion::create([
                'id_matricula' => $request->id_matricula,
                'nombre'       => $request->nombre,
                'tipo'         => $request->tipo,
                'ponderacion'  => $request->ponderacion,
                'fecha'        => $request->fecha ?? date('Y-m-d'),
            ]);

            $publicada = $request->publicada ?? false;

            $calificacion = Calificacion::create([
                'id_evaluacion'     => $evaluacion->id_evaluacion,
                'nota'              => $request->nota,
                'publicada'         => $publicada,
                'fecha_registro'    => now(),
                'fecha_publicacion' => $publicada ? now() : null,
            ]);

            DB::commit();

            return response()->json([
                'status'       => 'success',
                'message'      => 'Calificación registrada con éxito.',
                'evaluacion'   => $evaluacion,
                'calificacion' => $calificacion,
            ], 201);
        } catch (ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al registrar calificación.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function publicarCalificacion($idCalificacion)
    {
        try {
            $calificacion = Calificacion::find($idCalificacion);
            if (!$calificacion) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Calificación no encontrada.',
                ], 404);
            }

            $calificacion->load('evaluacion.matricula.grupo');
            if (!$this->canManageGroup(request()->user('api'), $calificacion->evaluacion->matricula->grupo)) {
                return response()->json(['status' => 'error', 'message' => 'No tienes permiso para publicar esta calificación.'], 403);
            }

            $calificacion->publicada = true;
            $calificacion->fecha_publicacion = now();
            $calificacion->save();

            return response()->json([
                'status'       => 'success',
                'message'      => 'Calificación publicada para los estudiantes.',
                'calificacion' => $calificacion,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al publicar calificación.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    // ==========================================
    // VISTA ESTUDIANTE AUTENTICADO
    // ==========================================

    public function misCalificaciones()
    {
        try {
            $usuario = Auth::guard('api')->user();

            if (!$usuario || $usuario->rol !== 'estudiante') {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Acción exclusiva para estudiantes.',
                ], 403);
            }

            $estudiante = $usuario->estudiante;
            if (!$estudiante) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Perfil de estudiante no encontrado.',
                ], 404);
            }

            $calificacionesLegadas = DB::table('v_calificaciones_publicadas')
                ->where('id_estudiante', $estudiante->id_estudiante)
                ->get();
            $matriculas = Matricula::with(['grupo.curso', 'grupo.periodo'])
                ->where('id_estudiante', $estudiante->id_estudiante)
                ->get();
            $idsMatriculas = $matriculas->pluck('id_matricula');
            $calificacionesNuevas = CalificacionGrupo::with(['evaluacion.grupo.curso', 'matricula'])
                ->whereIn('id_matricula', $idsMatriculas)
                ->whereHas('evaluacion', fn ($query) => $query->where('estado', 'publicada'))
                ->orderByDesc('updated_at')
                ->get()
                ->map(fn ($calificacion) => [
                    'id_calificacion' => 'grupo-' . $calificacion->id_calificacion_grupo,
                    'nombre' => $calificacion->evaluacion->nombre,
                    'tipo' => $calificacion->evaluacion->tipo,
                    'ponderacion' => $calificacion->evaluacion->ponderacion,
                    'nota' => $calificacion->nota,
                    'fecha' => $calificacion->evaluacion->fecha,
                    'curso' => $calificacion->evaluacion->grupo->curso->nombre ?? 'Curso',
                    'grupo' => $calificacion->evaluacion->grupo->clave ?? '',
                    'fuente' => 'grupal',
                ]);
            $evaluacionesPorGrupo = EvaluacionGrupo::with([
                'calificaciones' => fn ($query) => $query->whereIn('id_matricula', $idsMatriculas),
            ])
                ->whereIn('id_grupo', $matriculas->pluck('id_grupo')->unique())
                ->orderBy('fecha')
                ->get()
                ->groupBy('id_grupo');
            $promedios = $matriculas->map(function ($matricula) use ($evaluacionesPorGrupo) {
                $evaluaciones = $evaluacionesPorGrupo->get($matricula->id_grupo, collect());
                $puntos = 0;
                $ponderacionPublicada = 0;
                $completo = $evaluaciones->isNotEmpty()
                    && round((float) $evaluaciones->sum('ponderacion'), 2) === 100.0;

                foreach ($evaluaciones as $evaluacion) {
                    $calificacion = $evaluacion->calificaciones
                        ->firstWhere('id_matricula', $matricula->id_matricula);
                    if ($evaluacion->estado !== 'publicada' || !$calificacion) {
                        $completo = false;
                        continue;
                    }
                    $puntos += (float) $calificacion->nota * (float) $evaluacion->ponderacion / 100;
                    $ponderacionPublicada += (float) $evaluacion->ponderacion;
                }

                return [
                    'id_matricula' => $matricula->id_matricula,
                    'id_grupo' => $matricula->id_grupo,
                    'curso' => $matricula->grupo->curso->nombre ?? 'Curso',
                    'grupo' => $matricula->grupo->clave ?? '',
                    'estado_matricula' => $matricula->estado,
                    'puntos_ponderados' => round($puntos, 2),
                    'ponderacion_publicada' => round($ponderacionPublicada, 2),
                    'ponderacion_total' => round((float) $evaluaciones->sum('ponderacion'), 2),
                    'nota_final' => $completo ? round($puntos, 2) : null,
                    'completo' => $completo,
                ];
            });

            return response()->json([
                'status'         => 'success',
                'calificaciones' => $calificacionesLegadas->concat($calificacionesNuevas)->values(),
                'promedios' => $promedios,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al consultar calificaciones.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function misAsistencias()
    {
        try {
            $usuario = Auth::guard('api')->user();

            if (!$usuario || $usuario->rol !== 'estudiante') {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Acción exclusiva para estudiantes.',
                ], 403);
            }

            $estudiante = $usuario->estudiante;
            if (!$estudiante) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Perfil de estudiante no encontrado.',
                ], 404);
            }

            $matriculas = Matricula::with(['grupo.curso', 'grupo.periodo', 'asistencias'])
                ->where('id_estudiante', $estudiante->id_estudiante)
                ->get();

            return response()->json([
                'status'     => 'success',
                'matriculas' => $matriculas,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al consultar asistencias.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    private function canManageGroup($usuario, ?Grupo $grupo): bool
    {
        if (!$grupo) {
            return false;
        }
        if (in_array($usuario->rol, ['administrador', 'coordinador'], true)) {
            return true;
        }
        return $usuario->rol === 'docente'
            && $usuario->docente
            && (int) $grupo->id_docente === (int) $usuario->docente->id_docente;
    }
}
