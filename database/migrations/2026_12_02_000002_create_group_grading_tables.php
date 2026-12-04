<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluacion_grupo', function (Blueprint $table) {
            $table->increments('id_evaluacion_grupo');
            $table->unsignedInteger('id_grupo')->index();
            $table->unsignedInteger('id_usuario_creador');
            $table->string('nombre', 80);
            $table->string('tipo', 20);
            $table->decimal('ponderacion', 5, 2);
            $table->date('fecha')->nullable();
            $table->string('estado', 20)->default('borrador');
            $table->unsignedInteger('id_usuario_publicador')->nullable();
            $table->timestamp('fecha_publicacion')->nullable();
            $table->timestamps();
        });

        Schema::create('calificacion_grupo', function (Blueprint $table) {
            $table->increments('id_calificacion_grupo');
            $table->unsignedInteger('id_evaluacion_grupo');
            $table->unsignedInteger('id_matricula');
            $table->decimal('nota', 5, 2);
            $table->unsignedInteger('id_usuario_registro');
            $table->timestamps();
            $table->unique(['id_evaluacion_grupo', 'id_matricula'], 'uq_calificacion_grupo_matricula');
        });

        Schema::create('calificacion_grupo_historial', function (Blueprint $table) {
            $table->increments('id_historial');
            $table->unsignedInteger('id_calificacion_grupo')->index();
            $table->unsignedInteger('id_usuario');
            $table->decimal('nota_anterior', 5, 2)->nullable();
            $table->decimal('nota_nueva', 5, 2);
            $table->text('motivo');
            $table->timestamp('fecha_cambio')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calificacion_grupo_historial');
        Schema::dropIfExists('calificacion_grupo');
        Schema::dropIfExists('evaluacion_grupo');
    }
};
