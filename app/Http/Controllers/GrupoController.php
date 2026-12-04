<?php

namespace App\Http\Controllers;

use App\Models\Grupo;
use App\Models\HorarioGrupo;
use App\Models\Curso;
use App\Models\Periodo;
use App\Models\Matricula;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class GrupoController extends Controller
{
    public function index(Request $request)
    {
        try {
            $usuario = Auth::guard('api')->user();
            $query = Grupo::with([
                'curso',
                'periodo',
                'docente.usuario',
                'horarios',
            ])->withCount(['matriculas' => function ($q) {
                $q->where('estado', 'activa');
            }]);

            if ($usuario->rol === 'docente') {
                $docente = $usuario->docente;
                if (!$docente) {
                    return response()->json(['status' => 'error', 'message' => 'Perfil docente no encontrado.'], 404);
                }
                $query->where('id_docente', $docente->id_docente);
            } elseif ($usuario->rol === 'estudiante') {
                $query->where('estado', 'abierto')
                    ->whereHas('curso', fn ($q) => $q->where('activo', true)->where('estado_revision', 'aprobado'))
                    ->whereHas('periodo', fn ($q) => $q->where('activo', true));
            }

            if ($request->has('id_periodo')) {
                $query->where('id_periodo', $request->id_periodo);
            }

            if ($request->has('id_curso')) {
                $query->where('id_curso', $request->id_curso);
            }

            if ($request->has('estado')) {
                $query->where('estado', $request->estado);
            }

            $grupos = $query->orderBy('id_grupo', 'desc')->get()->map(function ($g) {
                $g->inscritos = $g->matriculas_count;
                $g->lugares_disponibles = max(0, $g->cupo_max - $g->matriculas_count);
                return $g;
            });

            return response()->json([
                'status' => 'success',
                'grupos' => $grupos,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar los grupos.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $usuario = Auth::guard('api')->user();
            $docente = $usuario->rol === 'docente' ? $usuario->docente : null;
            if ($usuario->rol === 'docente' && !$docente) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Perfil docente no encontrado.'], 404);
            }

            $request->validate([
                'id_curso'       => 'required|integer|exists:curso,id_curso',
                'id_periodo'     => 'required|integer|exists:periodo,id_periodo',
                'id_docente'     => 'nullable|integer|exists:docente,id_docente',
                'clave'          => 'required|string|max:20',
                'aula'           => 'nullable|string|max:30',
                'cupo_max'       => 'required|integer|min:1',
                'estado'         => 'in:abierto,cerrado,cancelado',
                'horarios'       => 'nullable|array',
                'horarios.*.dia_semana'  => 'required|integer|between:1,7',
                'horarios.*.hora_inicio' => 'required',
                'horarios.*.hora_fin'    => 'required',
            ]);

            $curso = Curso::findOrFail($request->id_curso);
            $periodo = Periodo::findOrFail($request->id_periodo);
            if (!$curso->activo || $curso->estado_revision !== 'aprobado') {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Los grupos solo pueden usar cursos aprobados y activos.',
                ], 422);
            }
            if ($usuario->rol === 'docente' && !$periodo->activo) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Solo puedes crear grupos en periodos activos.',
                ], 422);
            }

            // Verificar clave única por periodo
            $existe = Grupo::where('clave', $request->clave)
                ->where('id_periodo', $request->id_periodo)
                ->exists();

            if ($existe) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Ya existe un grupo con esa clave en el mismo periodo.',
                ], 422);
            }

            $grupo = Grupo::create([
                'id_curso'   => $request->id_curso,
                'id_periodo' => $request->id_periodo,
                'id_docente' => $docente?->id_docente ?? $request->id_docente,
                'clave'      => $request->clave,
                'aula'       => $request->aula,
                'cupo_max'   => $request->cupo_max,
                'estado'     => $request->estado ?? 'abierto',
            ]);

            if (!empty($request->horarios)) {
                foreach ($request->horarios as $h) {
                    HorarioGrupo::create([
                        'id_grupo'    => $grupo->id_grupo,
                        'dia_semana'  => $h['dia_semana'],
                        'hora_inicio' => $h['hora_inicio'],
                        'hora_fin'    => $h['hora_fin'],
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'status'  => 'success',
                'message' => 'Grupo creado exitosamente.',
                'grupo'   => $grupo->load(['curso', 'periodo', 'docente.usuario', 'horarios']),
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
                'message' => 'Error al crear el grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $usuario = Auth::guard('api')->user();
            $grupo = Grupo::with([
                'curso',
                'periodo',
                'docente.usuario',
                'horarios',
                'matriculas.estudiante.usuario',
            ])->withCount(['matriculas' => function ($q) {
                $q->where('estado', 'activa');
            }])->find($id);

            if (!$grupo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Grupo no encontrado.',
                ], 404);
            }

            if ($usuario->rol === 'docente' && (int) $grupo->id_docente !== (int) $usuario->docente?->id_docente) {
                return response()->json(['status' => 'error', 'message' => 'No tienes acceso a este grupo.'], 403);
            }
            if ($usuario->rol === 'estudiante' && (
                $grupo->estado !== 'abierto' || !$grupo->curso->activo
                || $grupo->curso->estado_revision !== 'aprobado' || !$grupo->periodo->activo
            )) {
                return response()->json(['status' => 'error', 'message' => 'Grupo no disponible.'], 404);
            }

            $grupo->inscritos = $grupo->matriculas_count;
            $grupo->lugares_disponibles = max(0, $grupo->cupo_max - $grupo->matriculas_count);

            return response()->json([
                'status' => 'success',
                'grupo'  => $grupo,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener el grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $usuario = Auth::guard('api')->user();
            $grupo = Grupo::lockForUpdate()->find($id);

            if (!$grupo) {
                DB::rollBack();
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Grupo no encontrado.',
                ], 404);
            }
            if ($usuario->rol === 'docente' && (int) $grupo->id_docente !== (int) $usuario->docente?->id_docente) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Solo puedes modificar tus grupos.'], 403);
            }

            $request->validate([
                'id_curso'       => 'required|integer|exists:curso,id_curso',
                'id_periodo'     => 'required|integer|exists:periodo,id_periodo',
                'id_docente'     => 'nullable|integer|exists:docente,id_docente',
                'clave'          => 'required|string|max:20',
                'aula'           => 'nullable|string|max:30',
                'cupo_max'       => 'required|integer|min:1',
                'estado'         => 'in:abierto,cerrado,cancelado',
                'horarios'       => 'nullable|array',
                'horarios.*.dia_semana'  => 'required|integer|between:1,7',
                'horarios.*.hora_inicio' => 'required|date_format:H:i',
                'horarios.*.hora_fin'    => 'required|date_format:H:i|after:horarios.*.hora_inicio',
            ]);

            if ($usuario->rol === 'docente' && (
                (int) $grupo->id_curso !== (int) $request->id_curso
                || (int) $grupo->id_periodo !== (int) $request->id_periodo
            )) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'No puedes reasignar cursos o periodos de tus grupos.'], 403);
            }

            $curso = Curso::findOrFail($request->id_curso);
            if (!$curso->activo || $curso->estado_revision !== 'aprobado') {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Los grupos solo pueden usar cursos aprobados y activos.',
                ], 422);
            }

            $matriculasActivas = Matricula::where('id_grupo', $id)
                ->where('estado', 'activa')
                ->count();
            if ($request->cupo_max < $matriculasActivas) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'El cupo máximo no puede ser menor que las matrículas activas del grupo.',
                ], 422);
            }

            $grupo->update([
                'id_curso'   => $request->id_curso,
                'id_periodo' => $request->id_periodo,
                'id_docente' => $usuario->rol === 'docente' ? $grupo->id_docente : $request->id_docente,
                'clave'      => $request->clave,
                'aula'       => $request->aula,
                'cupo_max'   => $request->cupo_max,
                'estado'     => $request->estado ?? $grupo->estado,
            ]);

            if ($request->has('horarios')) {
                HorarioGrupo::where('id_grupo', $id)->delete();
                foreach ($request->horarios as $h) {
                    HorarioGrupo::create([
                        'id_grupo'    => $id,
                        'dia_semana'  => $h['dia_semana'],
                        'hora_inicio' => $h['hora_inicio'],
                        'hora_fin'    => $h['hora_fin'],
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'status'  => 'success',
                'message' => 'Grupo actualizado exitosamente.',
                'grupo'   => $grupo->load(['curso', 'periodo', 'docente.usuario', 'horarios']),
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
                'message' => 'Error al actualizar el grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $usuario = Auth::guard('api')->user();
            $grupo = Grupo::find($id);

            if (!$grupo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Grupo no encontrado.',
                ], 404);
            }
            if ($usuario->rol === 'docente' && (int) $grupo->id_docente !== (int) $usuario->docente?->id_docente) {
                return response()->json(['status' => 'error', 'message' => 'Solo puedes cancelar tus grupos.'], 403);
            }

            $grupo->estado = 'cancelado';
            $grupo->save();

            return response()->json([
                'status'  => 'success',
                'message' => 'Grupo cancelado exitosamente.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al cancelar el grupo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
