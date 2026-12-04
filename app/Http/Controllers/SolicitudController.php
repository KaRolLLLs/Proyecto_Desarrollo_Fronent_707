<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Models\SolicitudHistorial;
use App\Models\TipoSolicitud;
use App\Models\Grupo;
use App\Models\Matricula;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class SolicitudController extends Controller
{
    public function getTipos()
    {
        try {
            $tipos = TipoSolicitud::where('activo', true)->get();

            return response()->json([
                'status' => 'success',
                'tipos'  => $tipos,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener los tipos de solicitud.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function index(Request $request)
    {
        try {
            $usuario = Auth::guard('api')->user();

            $query = Solicitud::with([
                'tipo',
                'solicitante',
                'responsable',
                'grupo.curso',
            ]);

            // Si es estudiante, restringir a sus solicitudes únicamente
            if ($usuario->rol === 'estudiante') {
                $query->where('id_usuario_solicitante', $usuario->id_usuario);
            } elseif ($usuario->rol === 'docente') {
                if (!$usuario->docente) {
                    return response()->json(['status' => 'error', 'message' => 'Perfil docente no encontrado.'], 404);
                }
                $query->where(function ($subquery) use ($usuario) {
                    $subquery->where('id_usuario_solicitante', $usuario->id_usuario)
                        ->orWhereHas('grupo', fn ($group) => $group->where('id_docente', $usuario->docente->id_docente));
                });
            }

            if ($request->has('estado')) {
                $query->where('estado', $request->estado);
            }

            if ($request->has('id_tipo_solicitud')) {
                $query->where('id_tipo_solicitud', $request->id_tipo_solicitud);
            }

            $solicitudes = $query->orderBy('fecha_creacion', 'desc')->get();

            return response()->json([
                'status'      => 'success',
                'solicitudes' => $solicitudes,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar solicitudes.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $usuario = Auth::guard('api')->user();

            $request->validate([
                'id_tipo_solicitud' => 'required|integer|exists:tipo_solicitud,id_tipo_solicitud',
                'id_grupo'          => 'nullable|integer|exists:grupo,id_grupo',
                'asunto'            => 'required|string|max:150',
                'descripcion'       => 'nullable|string',
            ]);

            if ($usuario->rol === 'docente' && $request->filled('id_grupo')) {
                $grupo = Grupo::find($request->id_grupo);
                if ((int) $grupo->id_docente !== (int) $usuario->docente?->id_docente) {
                    DB::rollBack();
                    return response()->json(['status' => 'error', 'message' => 'Solo puedes crear solicitudes relacionadas con tus grupos.'], 403);
                }
            }

            // Generar folio consecutivo: SOL-YYYY-XXXX
            $year = date('Y');
            $totalYear = Solicitud::whereYear('fecha_creacion', $year)->count() + 1;
            $folio = sprintf('SOL-%s-%04d', $year, $totalYear);

            // Verificar si el folio ya existiera por concurrencia
            while (Solicitud::where('folio', $folio)->exists()) {
                $totalYear++;
                $folio = sprintf('SOL-%s-%04d', $year, $totalYear);
            }

            $solicitud = Solicitud::create([
                'folio'                  => $folio,
                'id_usuario_solicitante' => $usuario->id_usuario,
                'id_tipo_solicitud'      => $request->id_tipo_solicitud,
                'id_grupo'               => $request->id_grupo,
                'asunto'                 => $request->asunto,
                'descripcion'            => $request->descripcion,
                'estado'                 => 'pendiente',
                'fecha_creacion'         => now(),
                'fecha_actualizacion'    => now(),
            ]);

            // Registro inicial en el historial
            SolicitudHistorial::create([
                'id_solicitud'    => $solicitud->id_solicitud,
                'id_usuario'      => $usuario->id_usuario,
                'estado_anterior' => null,
                'estado_nuevo'    => 'pendiente',
                'comentario'      => 'Solicitud creada por el usuario',
                'fecha_cambio'    => now(),
            ]);

            DB::commit();

            return response()->json([
                'status'    => 'success',
                'message'   => 'Solicitud enviada con éxito.',
                'solicitud' => $solicitud->load('tipo'),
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
                'message' => 'Error al crear la solicitud.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $solicitud = Solicitud::with([
                'tipo',
                'solicitante',
                'responsable',
                'grupo.curso',
                'historial.usuario',
            ])->find($id);

            if (!$solicitud) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Solicitud no encontrada.',
                ], 404);
            }

            $usuario = Auth::guard('api')->user();
            if ($usuario->rol === 'estudiante' && (int) $solicitud->id_usuario_solicitante !== (int) $usuario->id_usuario) {
                return response()->json(['status' => 'error', 'message' => 'Solicitud no encontrada.'], 404);
            }
            if ($usuario->rol === 'docente' && (int) $solicitud->id_usuario_solicitante !== (int) $usuario->id_usuario
                && (int) ($solicitud->grupo?->id_docente ?? 0) !== (int) ($usuario->docente?->id_docente ?? 0)) {
                return response()->json(['status' => 'error', 'message' => 'Solicitud no encontrada.'], 404);
            }

            return response()->json([
                'status'    => 'success',
                'solicitud' => $solicitud,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener la solicitud.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function cambiarEstado(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $usuario = Auth::guard('api')->user();
            if (!in_array($usuario->rol, ['administrador', 'coordinador'], true)) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Solo administración puede atender solicitudes.'], 403);
            }

            $solicitud = Solicitud::with('tipo')->lockForUpdate()->find($id);
            if (!$solicitud) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Solicitud no encontrada.',
                ], 404);
            }

            $request->validate([
                'estado'     => 'required|in:pendiente,en_revision,aprobado,rechazado,completado',
                'respuesta'  => 'nullable|string',
                'comentario' => 'nullable|string|max:255',
            ]);

            $estadoAnterior = $solicitud->estado;
            $nuevoEstado    = $request->estado;

            if ($solicitud->tipo?->nombre === 'Inscripción a grupo' && $nuevoEstado === 'aprobado') {
                if (!$solicitud->id_grupo) {
                    DB::rollBack();
                    return response()->json(['status' => 'error', 'message' => 'La solicitud no tiene grupo asociado.'], 422);
                }

                $grupo = Grupo::with(['curso', 'periodo'])->lockForUpdate()->find($solicitud->id_grupo);
                if (!$grupo || $grupo->estado !== 'abierto' || !$grupo->curso?->activo
                    || $grupo->curso?->estado_revision !== 'aprobado' || !$grupo->periodo?->activo) {
                    DB::rollBack();
                    return response()->json(['status' => 'error', 'message' => 'El grupo ya no está disponible para inscripción.'], 422);
                }

                $estudiante = \App\Models\Estudiante::where('id_usuario', $solicitud->id_usuario_solicitante)->first();
                if (!$estudiante) {
                    DB::rollBack();
                    return response()->json(['status' => 'error', 'message' => 'No se encontró el perfil del alumno.'], 422);
                }

                $matriculaExistente = Matricula::where('id_estudiante', $estudiante->id_estudiante)
                    ->where('id_grupo', $grupo->id_grupo)
                    ->whereIn('estado', ['activa', 'aprobada'])
                    ->exists();
                if (!$matriculaExistente) {
                    $lugaresOcupados = Matricula::where('id_grupo', $grupo->id_grupo)
                        ->where('estado', 'activa')
                        ->count();
                    if ($lugaresOcupados >= $grupo->cupo_max) {
                        DB::rollBack();
                        return response()->json(['status' => 'error', 'message' => 'El grupo se llenó antes de aprobar la solicitud.'], 422);
                    }

                    Matricula::create([
                        'id_estudiante' => $estudiante->id_estudiante,
                        'id_grupo' => $grupo->id_grupo,
                        'fecha_matricula' => now(),
                        'estado' => 'activa',
                    ]);
                }
            }

            $solicitud->estado = $nuevoEstado;
            $solicitud->id_usuario_responsable = $usuario->id_usuario;
            $solicitud->fecha_actualizacion = now();

            if ($request->filled('respuesta')) {
                $solicitud->respuesta = $request->respuesta;
            }

            if (in_array($nuevoEstado, ['aprobado', 'rechazado', 'completado'])) {
                $solicitud->fecha_resolucion = now();
            }

            $solicitud->save();

            // Guardar en historial
            SolicitudHistorial::create([
                'id_solicitud'    => $solicitud->id_solicitud,
                'id_usuario'      => $usuario->id_usuario,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo'    => $nuevoEstado,
                'comentario'      => $request->comentario ?? ('Estado actualizado a ' . $nuevoEstado),
                'fecha_cambio'    => now(),
            ]);

            // Notificar al solicitante
            Notificacion::create([
                'id_usuario'     => $solicitud->id_usuario_solicitante,
                'tipo'           => 'solicitud',
                'titulo'         => 'Actualización de solicitud ' . $solicitud->folio,
                'mensaje'        => 'Tu solicitud cambió al estado: ' . strtoupper($nuevoEstado) . '.',
                'id_solicitud'   => $solicitud->id_solicitud,
                'leida'          => false,
                'fecha_creacion' => now(),
            ]);

            DB::commit();

            return response()->json([
                'status'    => 'success',
                'message'   => 'Solicitud actualizada correctamente.',
                'solicitud' => $solicitud->fresh(['tipo', 'historial']),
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
                'message' => 'Error al actualizar la solicitud.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
