<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Notificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Exception;

class CursoController extends Controller
{
    public function index()
    {
        try {
            $usuario = Auth::guard('api')->user();
            $query = Curso::with([
                'prerrequisito',
                'creador:id_usuario,nombre',
                'revisor:id_usuario,nombre',
            ])
                ->orderBy('id_curso');

            if ($usuario->rol === 'estudiante') {
                $query->where('activo', true)->where('estado_revision', 'aprobado');
            } elseif ($usuario->rol === 'docente') {
                $query->where(function ($courses) use ($usuario) {
                    $courses->where(function ($approved) {
                        $approved->where('activo', true)->where('estado_revision', 'aprobado');
                    })->orWhere('id_usuario_creador', $usuario->id_usuario);
                });
            }
            $cursos = $query->get();

            return response()->json([
                'status' => 'success',
                'cursos' => $cursos,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar los cursos.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'nombre'                 => 'required|string|max:100|unique:curso,nombre',
                'nivel_mcer'             => 'required|string|max:5',
                'descripcion'            => 'nullable|string',
                'id_curso_prerrequisito' => 'nullable|integer|exists:curso,id_curso',
                'activo'                 => 'boolean',
            ]);

            $usuario = Auth::guard('api')->user();
            $esDocente = $usuario->rol === 'docente';
            $activo = $esDocente ? false : $request->boolean('activo', true);
            $curso = Curso::create([
                'nombre'                 => $request->nombre,
                'nivel_mcer'             => strtoupper($request->nivel_mcer),
                'descripcion'            => $request->descripcion,
                'id_curso_prerrequisito' => $request->id_curso_prerrequisito,
                'activo'                 => $activo,
                'estado_revision'        => $activo ? 'aprobado' : 'pendiente',
                'id_usuario_creador'     => $usuario->id_usuario,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => $esDocente
                    ? 'Curso creado y enviado a revisión administrativa.'
                    : 'Curso creado exitosamente.',
                'curso'   => $curso->load([
                    'prerrequisito',
                    'creador:id_usuario,nombre',
                ]),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al crear el curso.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $usuario = Auth::guard('api')->user();
            $curso = Curso::with([
                'prerrequisito',
                'grupos.periodo',
                'grupos.docente.usuario',
                'creador:id_usuario,nombre',
                'revisor:id_usuario,nombre',
            ])->find($id);
            if ($curso && $usuario->rol === 'estudiante' && (!$curso->activo || $curso->estado_revision !== 'aprobado')) {
                $curso = null;
            }
            if ($curso && $usuario->rol === 'docente'
                && (int) $curso->id_usuario_creador !== (int) $usuario->id_usuario
                && (!$curso->activo || $curso->estado_revision !== 'aprobado')) {
                $curso = null;
            }
            if (!$curso) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Curso no encontrado.',
                ], 404);
            }

            return response()->json([
                'status' => 'success',
                'curso'  => $curso,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener el curso.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $curso = Curso::find($id);
            $usuario = Auth::guard('api')->user();

            if (!$curso) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Curso no encontrado.',
                ], 404);
            }

            if ($usuario->rol === 'docente') {
                if ((int) $curso->id_usuario_creador !== (int) $usuario->id_usuario) {
                    return response()->json(['status' => 'error', 'message' => 'Solo puedes modificar cursos que tú creaste.'], 403);
                }
                if (!in_array($curso->estado_revision, ['pendiente', 'rechazado'], true)) {
                    return response()->json(['status' => 'error', 'message' => 'Un curso aprobado no puede editarse desde este flujo.'], 422);
                }
            }

            $request->validate([
                'nombre'                 => 'required|string|max:100|unique:curso,nombre,' . $id . ',id_curso',
                'nivel_mcer'             => 'required|string|max:5',
                'descripcion'            => 'nullable|string',
                'id_curso_prerrequisito' => 'nullable|integer|exists:curso,id_curso',
            ]);

            $updates = [
                'nombre'                 => $request->nombre,
                'nivel_mcer'             => strtoupper($request->nivel_mcer),
                'descripcion'            => $request->descripcion,
                'id_curso_prerrequisito' => $request->id_curso_prerrequisito,
            ];
            if ($usuario->rol === 'docente' && $curso->estado_revision === 'rechazado') {
                $updates += [
                    'estado_revision' => 'pendiente',
                    'comentario_revision' => null,
                    'id_usuario_revisor' => null,
                    'fecha_revision' => null,
                    'activo' => false,
                ];
            }
            $curso->update($updates);

            return response()->json([
                'status'  => 'success',
                'message' => $usuario->rol === 'docente' && $curso->wasChanged('estado_revision')
                    ? 'Curso corregido y enviado nuevamente a revisión.'
                    : 'Curso actualizado exitosamente.',
                'curso'   => $curso->load([
                    'prerrequisito',
                    'creador:id_usuario,nombre',
                    'revisor:id_usuario,nombre',
                ]),
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Errores de validación.',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al actualizar el curso.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function revisar(Request $request, $id)
    {
        $comentario = trim((string) $request->input('comentario', ''));
        $request->merge(['comentario' => $comentario === '' ? null : $comentario]);
        $request->validate([
            'estado' => 'required|in:aprobado,rechazado',
            'comentario' => 'nullable|string|max:150',
        ]);
        if ($request->input('estado') === 'rechazado' && !$request->filled('comentario')) {
            throw ValidationException::withMessages([
                'comentario' => 'Indica el motivo del rechazo para que el docente pueda corregir el curso.',
            ]);
        }

        DB::beginTransaction();
        try {
            $curso = Curso::lockForUpdate()->find($id);
            if (!$curso) {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Curso no encontrado.'], 404);
            }
            if ($curso->estado_revision !== 'pendiente') {
                DB::rollBack();
                return response()->json(['status' => 'error', 'message' => 'Solo se pueden revisar cursos pendientes.'], 422);
            }

            $usuario = Auth::guard('api')->user();
            $curso->estado_revision = $request->estado;
            $curso->comentario_revision = $request->comentario;
            $curso->id_usuario_revisor = $usuario->id_usuario;
            $curso->fecha_revision = now();
            $curso->activo = $request->estado === 'aprobado';
            $curso->save();

            if ($curso->id_usuario_creador
                && (int) $curso->id_usuario_creador !== (int) $usuario->id_usuario) {
                Notificacion::create([
                    'id_usuario' => $curso->id_usuario_creador,
                    'tipo' => 'aviso',
                    'titulo' => Str::limit(
                        ($curso->estado_revision === 'aprobado' ? 'Curso aprobado: ' : 'Curso requiere correcciones: ')
                        . $curso->nombre,
                        120,
                    ),
                    'mensaje' => Str::limit(
                        $curso->estado_revision === 'aprobado'
                            ? 'Administración aprobó el curso ' . $curso->nombre . '. Ya puedes crear grupos con él.'
                            : 'Administración rechazó el curso ' . $curso->nombre . '. Motivo: ' . $curso->comentario_revision,
                        255,
                    ),
                    'leida' => false,
                    'fecha_creacion' => now(),
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $curso->estado_revision === 'aprobado'
                    ? 'Curso aprobado y habilitado.'
                    : 'Curso rechazado. Se notificó al docente con el motivo.',
                'curso' => $curso->load([
                    'creador:id_usuario,nombre',
                    'revisor:id_usuario,nombre',
                    'prerrequisito',
                ]),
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
                'message' => 'Error al revisar el curso.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $curso = Curso::find($id);

            if (!$curso) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Curso no encontrado.',
                ], 404);
            }

            // Desactivación lógica para no romper relaciones existentes
            $curso->activo = false;
            $curso->save();

            return response()->json([
                'status'  => 'success',
                'message' => 'Curso desactivado correctamente.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al desactivar el curso.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
