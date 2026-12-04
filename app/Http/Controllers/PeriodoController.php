<?php

namespace App\Http\Controllers;

use App\Models\Periodo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Exception;

class PeriodoController extends Controller
{
    public function index()
    {
        try {
            $periodos = Periodo::orderBy('fecha_inicio', 'desc')->get();

            return response()->json([
                'status'   => 'success',
                'periodos' => $periodos,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener periodos.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function activos()
    {
        return response()->json([
            'status' => 'success',
            'periodos' => Periodo::where('activo', true)->orderByDesc('fecha_inicio')->get(),
        ]);
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'nombre'       => 'required|string|max:50|unique:periodo,nombre',
                'fecha_inicio' => 'required|date',
                'fecha_fin'    => 'required|date|after:fecha_inicio',
                'activo'       => 'boolean',
            ]);

            // Si se marca como activo, desactivar los demás
            if ($request->activo) {
                Periodo::where('activo', true)->update(['activo' => false]);
            }

            $periodo = Periodo::create([
                'nombre'       => $request->nombre,
                'fecha_inicio' => $request->fecha_inicio,
                'fecha_fin'    => $request->fecha_fin,
                'activo'       => $request->activo ?? false,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Periodo creado exitosamente.',
                'periodo' => $periodo,
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al crear periodo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $periodo = Periodo::with('grupos.curso')->find($id);

            if (!$periodo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Periodo no encontrado.',
                ], 404);
            }

            return response()->json([
                'status'  => 'success',
                'periodo' => $periodo,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener periodo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $periodo = Periodo::find($id);

            if (!$periodo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Periodo no encontrado.',
                ], 404);
            }

            $request->validate([
                'nombre'       => 'required|string|max:50|unique:periodo,nombre,' . $id . ',id_periodo',
                'fecha_inicio' => 'required|date',
                'fecha_fin'    => 'required|date|after:fecha_inicio',
                'activo'       => 'boolean',
            ]);

            if ($request->activo) {
                Periodo::where('id_periodo', '!=', $id)->update(['activo' => false]);
            }

            $periodo->update([
                'nombre'       => $request->nombre,
                'fecha_inicio' => $request->fecha_inicio,
                'fecha_fin'    => $request->fecha_fin,
                'activo'       => $request->activo ?? $periodo->activo,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Periodo actualizado exitosamente.',
                'periodo' => $periodo,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al actualizar periodo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function activar($id)
    {
        try {
            $periodo = Periodo::find($id);

            if (!$periodo) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Periodo no encontrado.',
                ], 404);
            }

            Periodo::where('activo', true)->update(['activo' => false]);
            $periodo->activo = true;
            $periodo->save();

            return response()->json([
                'status'  => 'success',
                'message' => 'Periodo activado como periodo vigente.',
                'periodo' => $periodo,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al activar periodo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
