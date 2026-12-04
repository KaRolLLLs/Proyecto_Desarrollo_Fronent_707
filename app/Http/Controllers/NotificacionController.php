<?php

namespace App\Http\Controllers;

use App\Events\RecordsChanged;
use App\Models\Notificacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Exception;

class NotificacionController extends Controller
{
    public function index()
    {
        try {
            $usuario = Auth::guard('api')->user();

            $notificaciones = Notificacion::where('id_usuario', $usuario->id_usuario)
                ->orderBy('fecha_creacion', 'desc')
                ->take(30)
                ->get();

            $noLeidas = Notificacion::where('id_usuario', $usuario->id_usuario)
                ->where('leida', false)
                ->count();

            return response()->json([
                'status'         => 'success',
                'no_leidas'      => $noLeidas,
                'notificaciones' => $notificaciones,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener notificaciones.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function marcarLeida($id)
    {
        try {
            $usuario = Auth::guard('api')->user();

            $notificacion = Notificacion::where('id_notificacion', $id)
                ->where('id_usuario', $usuario->id_usuario)
                ->first();

            if (!$notificacion) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Notificación no encontrada.',
                ], 404);
            }

            $notificacion->leida = true;
            $notificacion->save();

            return response()->json([
                'status'  => 'success',
                'message' => 'Notificación marcada como leída.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al marcar notificación.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function marcarTodasLeidas()
    {
        try {
            $usuario = Auth::guard('api')->user();

            Notificacion::where('id_usuario', $usuario->id_usuario)
                ->where('leida', false)
                ->update(['leida' => true]);
            RecordsChanged::dispatch('notificaciones');

            return response()->json([
                'status'  => 'success',
                'message' => 'Todas las notificaciones fueron marcadas como leídas.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al actualizar notificaciones.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
