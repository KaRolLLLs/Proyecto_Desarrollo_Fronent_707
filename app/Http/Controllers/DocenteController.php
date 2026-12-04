<?php

namespace App\Http\Controllers;

use App\Models\Docente;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Exception;

class DocenteController extends Controller
{
    public function index()
    {
        try {
            $docentes = Docente::with(['usuario', 'grupos.curso', 'grupos.periodo'])->orderBy('id_docente', 'desc')->get();

            return response()->json([
                'status'   => 'success',
                'docentes' => $docentes,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al listar docentes.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        DB::beginTransaction();
        try {
            $request->validate([
                'nombre'          => 'required|string|max:120',
                'correo'          => 'required|email|max:120|unique:usuario,correo',
                'contrasena'      => 'required|string|min:6',
                'especialidad'    => 'nullable|string|max:100',
                'certificaciones' => 'nullable|string|max:150',
            ]);

            $usuario = Usuario::create([
                'nombre'          => $request->nombre,
                'correo'          => $request->correo,
                'contrasena_hash' => Hash::make($request->contrasena),
                'rol'             => 'docente',
                'estado'          => true,
            ]);

            $docente = Docente::create([
                'id_usuario'      => $usuario->id_usuario,
                'especialidad'    => $request->especialidad,
                'certificaciones' => $request->certificaciones,
            ]);

            DB::commit();

            return response()->json([
                'status'  => 'success',
                'message' => 'Docente registrado exitosamente.',
                'docente' => $docente->load('usuario'),
            ], 201);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al registrar docente.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $docente = Docente::with([
                'usuario',
                'grupos.curso',
                'grupos.periodo',
                'grupos.horarios',
            ])->find($id);

            if (!$docente) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Docente no encontrado.',
                ], 404);
            }

            return response()->json([
                'status'  => 'success',
                'docente' => $docente,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener docente.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $docente = Docente::with('usuario')->find($id);

            if (!$docente) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Docente no encontrado.',
                ], 404);
            }

            $request->validate([
                'nombre'          => 'required|string|max:120',
                'correo'          => 'required|email|max:120|unique:usuario,correo,' . $docente->id_usuario . ',id_usuario',
                'especialidad'    => 'nullable|string|max:100',
                'certificaciones' => 'nullable|string|max:150',
                'estado'          => 'boolean',
            ]);

            $docente->usuario->update([
                'nombre' => $request->nombre,
                'correo' => $request->correo,
                'estado' => $request->estado ?? $docente->usuario->estado,
            ]);

            if (!empty($request->contrasena)) {
                $docente->usuario->contrasena_hash = Hash::make($request->contrasena);
                $docente->usuario->save();
            }

            $docente->update([
                'especialidad'    => $request->especialidad,
                'certificaciones' => $request->certificaciones,
            ]);

            DB::commit();

            return response()->json([
                'status'  => 'success',
                'message' => 'Datos del docente actualizados.',
                'docente' => $docente->fresh('usuario'),
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al actualizar docente.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
