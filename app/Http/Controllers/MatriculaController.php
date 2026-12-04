<?php

namespace App\Http\Controllers;

use App\Models\Matricula;
use App\Models\Grupo;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\TipoSolicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class MatriculaController extends Controller
{
    public function index(Request $request)
    {
        try {
            $usuario = Auth::guard('api')->user();
            $query = Matricula::with([
                'estudiante.usuario',
                'grupo.curso',
                'grupo.periodo',
                'grupo.docente.usuario',
            ]);

            if ($usuario->rol === 'estudiante') {
                $query->whereHas('estudiante', fn ($q) => $q->where('id_usuario', $usuario->id_usuario));
            } elseif ($usuario->rol === 'docente') {
                if (!$usuario->docente) {
                    return response()->json(['status' => 'error', 'message' => 'Perfil docente no encontrado.'], 404);
                }
                $query->whereHas('grupo', fn ($q) => $q->where('id_docente', $usuario->docente->id_docente));
            }

            if ($request->has('id_estudiante')) {
                $query->where('id_estudiante', $request->id_estudiante);
            }

            if ($request->has('id_grupo')) {
                $query->where('id_grupo', $request->id_grupo);
            }

            if ($request->has('estado')) {
                $query->where('estado', $request->estado);
            }

            $matriculas = $query->orderBy('fecha_matricula', 'desc')->get();

            return response()->json([
                'status'     => 'success',
                'matriculas' => $matriculas,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar matrículas.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_estudiante' => 'required|integer|exists:estudiante,id_estudiante',
            'id_grupo'      => 'required|integer|exists:grupo,id_grupo',
        ]);

        DB::beginTransaction();
        try {
            $usuario = Auth::guard('api')->user();
            $grupo = Grupo::with(['curso', 'periodo'])->withCount(['matriculas' => function ($q) {
                $q->where('estado', 'activa');
            }])->lockForUpdate()->find($request->id_grupo);

            if ($usuario->rol === 'docente' && (
                !$usuario->docente || (int) $grupo->id_docente !== (int) $usuario->docente->id_docente
            )) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Solo puedes asignar alumnos a tus grupos.'], 403);
            }
            if ($grupo->estado !== 'abierto' || !$grupo->curso?->activo
                || $grupo->curso?->estado_revision !== 'aprobado' || !$grupo->periodo?->activo) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'El grupo no está disponible para inscripción.',
                ], 422);
            }

            // Validar cupo
            if ($grupo->matriculas_count >= $grupo->cupo_max) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'El grupo no cuenta con lugares disponibles (cupo lleno).',
                ], 422);
            }

            // Validar si ya está matriculado
            $yaMatriculado = Matricula::where('id_estudiante', $request->id_estudiante)
                ->where('id_grupo', $request->id_grupo)
                ->whereIn('estado', ['activa', 'aprobada'])
                ->exists();

            if ($yaMatriculado) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'El estudiante ya se encuentra matriculado en este grupo.',
                ], 422);
            }

            $matricula = Matricula::create([
                'id_estudiante'   => $request->id_estudiante,
                'id_grupo'        => $request->id_grupo,
                'fecha_matricula' => now(),
                'estado'          => 'activa',
            ]);
            DB::commit();

            return response()->json([
                'status'    => 'success',
                'message'   => 'Matrícula realizada exitosamente.',
                'matricula' => $matricula->load(['estudiante.usuario', 'grupo.curso']),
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
                'message' => 'Error al procesar la matrícula.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function solicitar(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'id_grupo' => 'required|integer|exists:grupo,id_grupo',
            ]);

            $usuario = Auth::guard('api')->user();
            $estudiante = $usuario->estudiante;
            if (!$estudiante) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Perfil de estudiante no encontrado.'], 404);
            }

            $grupo = Grupo::with(['curso', 'periodo'])
                ->lockForUpdate()
                ->find($request->id_grupo);
            if (!$grupo || $grupo->estado !== 'abierto' || !$grupo->curso?->activo
                || $grupo->curso?->estado_revision !== 'aprobado' || !$grupo->periodo?->activo) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'El grupo no está disponible para inscripción.'], 422);
            }

            $inscritos = Matricula::where('id_grupo', $grupo->id_grupo)
                ->where('estado', 'activa')
                ->count();
            if ($inscritos >= $grupo->cupo_max) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'El grupo ya no tiene lugares disponibles.'], 422);
            }

            $yaInscrito = Matricula::where('id_estudiante', $estudiante->id_estudiante)
                ->where('id_grupo', $grupo->id_grupo)
                ->whereIn('estado', ['activa', 'aprobada'])
                ->exists();
            if ($yaInscrito) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Ya formas parte de este grupo.'], 422);
            }

            $tipo = TipoSolicitud::where('nombre', 'Inscripción a grupo')
                ->where('activo', true)
                ->first();
            if (!$tipo) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Falta configurar el tipo de solicitud “Inscripción a grupo”. Ejecuta el seeder de tipos de solicitud.',
                ], 500);
            }

            $solicitudExistente = Solicitud::where('id_usuario_solicitante', $usuario->id_usuario)
                ->where('id_tipo_solicitud', $tipo->id_tipo_solicitud)
                ->where('id_grupo', $grupo->id_grupo)
                ->whereIn('estado', ['pendiente', 'en_revision'])
                ->exists();
            if ($solicitudExistente) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Ya tienes una solicitud pendiente para este grupo.'], 422);
            }

            $year = now()->year;
            $nextNumber = Solicitud::whereYear('fecha_creacion', $year)->count() + 1;
            do {
                $folio = sprintf('SOL-%s-%04d', $year, $nextNumber++);
            } while (Solicitud::where('folio', $folio)->exists());

            $solicitud = Solicitud::create([
                'folio' => $folio,
                'id_usuario_solicitante' => $usuario->id_usuario,
                'id_tipo_solicitud' => $tipo->id_tipo_solicitud,
                'id_grupo' => $grupo->id_grupo,
                'asunto' => 'Inscripción a ' . $grupo->curso->nombre . ' (' . $grupo->clave . ')',
                'descripcion' => 'Solicitud de inscripción enviada desde el catálogo de cursos.',
                'estado' => 'pendiente',
                'fecha_creacion' => now(),
                'fecha_actualizacion' => now(),
            ]);

            SolicitudHistorial::create([
                'id_solicitud' => $solicitud->id_solicitud,
                'id_usuario' => $usuario->id_usuario,
                'estado_anterior' => null,
                'estado_nuevo' => 'pendiente',
                'comentario' => 'Solicitud de inscripción enviada por el alumno.',
                'fecha_cambio' => now(),
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Solicitud enviada. La inscripción se activa cuando la apruebe administración.',
                'solicitud' => $solicitud->load('tipo', 'grupo.curso'),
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
                'message' => 'Error al solicitar la inscripción.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function cambiarEstado(Request $request, $id)
    {
        try {
            $matricula = Matricula::find($id);

            if (!$matricula) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Matrícula no encontrada.',
                ], 404);
            }

            $request->validate([
                'estado' => 'required|in:activa,baja,aprobada,reprobada',
            ]);

            $usuario = Auth::guard('api')->user();
            if ($usuario->rol === 'docente') {
                if ($request->estado !== 'baja'
                    || (int) $matricula->grupo->id_docente !== (int) $usuario->docente?->id_docente) {
                    return response()->json(['status' => 'error', 'message' => 'Solo puedes dar de baja alumnos de tus grupos.'], 403);
                }
            }

            $matricula->estado = $request->estado;
            $matricula->save();

            return response()->json([
                'status'    => 'success',
                'message'   => 'Estado de la matrícula actualizado a ' . $request->estado . '.',
                'matricula' => $matricula,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al cambiar estado de la matrícula.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
