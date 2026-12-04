<?php

namespace App\Http\Controllers;

use App\Models\Estudiante;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Exception;

class EstudianteController extends Controller
{
    public function disponibles()
    {
        try {
            $estudiantes = Estudiante::with('usuario:id_usuario,nombre,estado')
                ->whereHas('usuario', fn ($query) => $query->where('estado', true))
                ->orderBy('id_estudiante')
                ->get();

            return response()->json([
                'status' => 'success',
                'estudiantes' => $estudiantes,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al consultar alumnos disponibles.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function index()
    {
        try {
            $estudiantes = Estudiante::with('usuario')->orderBy('id_estudiante', 'desc')->get();

            return response()->json([
                'status'      => 'success',
                'estudiantes' => $estudiantes,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar estudiantes.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'nombre'               => 'required|string|max:120',
                'correo'               => 'required|email|max:120|unique:usuario,correo',
                'contrasena'           => 'required|string|min:6',
                'codigo_institucional' => 'required|string|max:20|unique:estudiante,codigo_institucional',
                'nivel_actual'         => 'nullable|string|max:10',
                'carrera'              => 'required|string|max:100',
            ]);

            $usuario = Usuario::create([
                'nombre'          => $request->nombre,
                'correo'          => $request->correo,
                'contrasena_hash' => Hash::make($request->contrasena),
                'rol'             => 'estudiante',
                'estado'          => true,
            ]);

            $estudiante = Estudiante::create([
                'id_usuario'           => $usuario->id_usuario,
                'codigo_institucional' => strtoupper($request->codigo_institucional),
                'nivel_actual'         => $request->nivel_actual ?? 'A1',
                'carrera'              => $request->carrera,
            ]);

            DB::commit();

            return response()->json([
                'status'     => 'success',
                'message'    => 'Estudiante registrado exitosamente.',
                'estudiante' => $estudiante->load('usuario'),
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al registrar estudiante.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $estudiante = Estudiante::with([
                'usuario',
                'matriculas.grupo.curso',
                'matriculas.grupo.periodo',
                'matriculas.grupo.docente.usuario',
                'matriculas.evaluaciones.calificacion',
            ])->find($id);

            if (!$estudiante) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Estudiante no encontrado.',
                ], 404);
            }

            return response()->json([
                'status'     => 'success',
                'estudiante' => $estudiante,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener estudiante.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $estudiante = Estudiante::with('usuario')->find($id);

            if (!$estudiante) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Estudiante no encontrado.',
                ], 404);
            }

            $request->validate([
                'nombre'               => 'required|string|max:120',
                'correo'               => 'required|email|max:120|unique:usuario,correo,' . $estudiante->id_usuario . ',id_usuario',
                'codigo_institucional' => 'required|string|max:20|unique:estudiante,codigo_institucional,' . $id . ',id_estudiante',
                'nivel_actual'         => 'nullable|string|max:10',
                'carrera'              => 'required|string|max:100',
                'estado'               => 'boolean',
            ]);

            $estudiante->usuario->update([
                'nombre' => $request->nombre,
                'correo' => $request->correo,
                'estado' => $request->estado ?? $estudiante->usuario->estado,
            ]);

            if (!empty($request->contrasena)) {
                $estudiante->usuario->contrasena_hash = Hash::make($request->contrasena);
                $estudiante->usuario->save();
            }

            $estudiante->update([
                'codigo_institucional' => strtoupper($request->codigo_institucional),
                'nivel_actual'         => $request->nivel_actual ?? $estudiante->nivel_actual,
                'carrera'              => $request->carrera,
            ]);

            DB::commit();

            return response()->json([
                'status'     => 'success',
                'message'    => 'Datos del estudiante actualizados.',
                'estudiante' => $estudiante->fresh('usuario'),
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al actualizar estudiante.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
