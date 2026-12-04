<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Models\Estudiante;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class AuthController extends Controller
{
    public function registerEstudiante(Request $request)
    {
        DB::beginTransaction();

        try {
            $request->validate([
                'nombre' => 'required|string|max:120',
                'correo' => 'required|email|max:120|unique:usuario,correo',
                'contrasena' => 'required|string|min:6|confirmed',
                'codigo_institucional' => 'required|string|max:20|unique:estudiante,codigo_institucional',
                'nivel_actual' => 'nullable|string|max:10',
                'carrera' => 'required|string|max:100',
            ], [
                'nombre.required' => 'El nombre es obligatorio.',
                'correo.required' => 'El correo es obligatorio.',
                'correo.email' => 'Ingresa un correo válido.',
                'correo.unique' => 'Este correo ya está registrado.',
                'contrasena.required' => 'La contraseña es obligatoria.',
                'contrasena.min' => 'La contraseña debe tener al menos 6 caracteres.',
                'contrasena.confirmed' => 'Las contraseñas no coinciden.',
                'codigo_institucional.required' => 'El código institucional es obligatorio.',
                'codigo_institucional.unique' => 'Este código institucional ya está registrado.',
                'carrera.required' => 'La carrera es obligatoria.',
            ]);

            $usuario = Usuario::create([
                'nombre' => $request->nombre,
                'correo' => $request->correo,
                'contrasena_hash' => Hash::make($request->contrasena),
                'rol' => 'estudiante',
                'estado' => true,
            ]);

            Estudiante::create([
                'id_usuario' => $usuario->id_usuario,
                'codigo_institucional' => strtoupper($request->codigo_institucional),
                'nivel_actual' => $request->nivel_actual ?: 'A1',
                'carrera' => $request->carrera,
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Cuenta de estudiante creada exitosamente.',
            ], 201);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Revisa los datos del registro.',
                'errors' => $e->validator->errors(),
            ], 422);
        } catch (Exception $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'No fue posible crear la cuenta.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Inicio de sesión para usuarios del sistema de inglés.
     */
    public function login(Request $request)
    {
        try {
            $request->validate([
                'correo'     => 'required|email',
                'contrasena' => 'required|string',
            ], [
                'correo.required'     => 'El correo institucional es obligatorio.',
                'correo.email'        => 'Debe ingresar un correo válido.',
                'contrasena.required' => 'La contraseña es obligatoria.',
            ]);

            // Buscar usuario en la base de datos
            $usuario = Usuario::where('correo', $request->correo)->first();

            if (!$usuario || !Hash::check($request->contrasena, $usuario->contrasena_hash)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Credenciales inválidas. Verifique su correo o contraseña.',
                ], 401);
            }

            if (!$usuario->estado) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Esta cuenta se encuentra inactiva. Contacte a la coordinación.',
                ], 403);
            }

            // Generar token JWT con el guard api
            $token = Auth::guard('api')->login($usuario);

            // Registrar fecha de último acceso
            $usuario->ultimo_acceso = now();
            $usuario->intentos_fallidos = 0;
            $usuario->save();

            return response()->json([
                'status'     => 'success',
                'message'    => 'Inicio de sesión exitoso.',
                'token'      => $token,
                'token_type' => 'bearer',
                'expires_in' => Auth::guard('api')->factory()->getTTL() * 60,
                'usuario'    => [
                    'id_usuario' => $usuario->id_usuario,
                    'nombre'     => $usuario->nombre,
                    'correo'     => $usuario->correo,
                    'rol'        => $usuario->rol,
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Errores de validación.',
                'errors'  => $e->validator->errors(),
            ], 422);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Ocurrió un error al procesar el inicio de sesión.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Obtener los datos del usuario autenticado actual con su perfil específico.
     */
    public function me()
    {
        try {
            $usuario = Auth::guard('api')->user();

            if (!$usuario) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Usuario no autenticado.',
                ], 401);
            }

            // Cargar datos complementarios si es estudiante o docente
            if ($usuario->rol === 'estudiante') {
                $usuario->load('estudiante');
            } elseif ($usuario->rol === 'docente') {
                $usuario->load('docente');
            }

            return response()->json([
                'status'  => 'success',
                'usuario' => $usuario,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al obtener la información del usuario.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Renovar el token JWT antes de que expire.
     */
    public function refresh()
    {
        try {
            $nuevoToken = Auth::guard('api')->refresh();

            return response()->json([
                'status'     => 'success',
                'token'      => $nuevoToken,
                'token_type' => 'bearer',
                'expires_in' => Auth::guard('api')->factory()->getTTL() * 60,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'No se pudo renovar la sesión.',
                'error'   => $e->getMessage(),
            ], 401);
        }
    }

    /**
     * Cerrar la sesión e invalidar el token actual.
     */
    public function logout()
    {
        try {
            Auth::guard('api')->logout();

            return response()->json([
                'status'  => 'success',
                'message' => 'Sesión cerrada exitosamente.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Error al cerrar sesión.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }
}
