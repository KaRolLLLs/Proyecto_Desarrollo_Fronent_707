<?php

namespace Database\Seeders;

use App\Models\TipoSolicitud;
use Illuminate\Database\Seeder;

class EnrollmentRequestTypeSeeder extends Seeder
{
    public function run(): void
    {
        TipoSolicitud::firstOrCreate(
            ['nombre' => 'Inscripción a grupo'],
            [
                'descripcion' => 'Solicitud de un alumno para inscribirse a un grupo disponible.',
                'requiere_adjunto' => false,
                'activo' => true,
            ],
        );
    }
}
