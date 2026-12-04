<?php

namespace App\Http\Controllers;

use App\Models\Curso;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\Grupo;
use App\Models\Periodo;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Exception;

class DashboardController extends Controller
{
    public function resumen()
    {
        try {
            $totalEstudiantes = Estudiante::count();
            $totalDocentes    = Docente::count();
            $totalCursos      = Curso::where('activo', true)->count();
            $totalGrupos      = Grupo::where('estado', 'abierto')->count();
            $periodoVigente   = Periodo::where('activo', true)->first();

            // Vista de ocupación de grupos
            $ocupacionGrupos = DB::table('v_ocupacion_grupos')->get();

            // Vista de resumen de solicitudes
            $resumenSolicitudes = DB::table('v_solicitudes_resumen')->get();

            // Últimas 5 solicitudes recibidas
            $ultimasSolicitudes = Solicitud::with(['tipo', 'solicitante'])
                ->orderBy('fecha_creacion', 'desc')
                ->take(5)
                ->get();

            return response()->json([
                'status' => 'success',
                'totales' => [
                    'estudiantes'    => $totalEstudiantes,
                    'docentes'       => $totalDocentes,
                    'cursos'         => $totalCursos,
                    'grupos_abiertos'=> $totalGrupos,
                ],
                'periodo_activo'      => $periodoVigente,
                'ocupacion_grupos'    => $ocupacionGrupos,
                'resumen_solicitudes' => $resumenSolicitudes,
                'ultimas_solicitudes' => $ultimasSolicitudes,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al cargar datos del dashboard.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
