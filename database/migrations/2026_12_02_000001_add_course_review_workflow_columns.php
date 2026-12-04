<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('curso', function (Blueprint $table) {
            $table->string('estado_revision', 20)->default('aprobado');
            $table->unsignedInteger('id_usuario_creador')->nullable()->index();
            $table->unsignedInteger('id_usuario_revisor')->nullable();
            $table->text('comentario_revision')->nullable();
            $table->timestamp('fecha_revision')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('curso', function (Blueprint $table) {
            $table->dropIndex(['id_usuario_creador']);
            $table->dropColumn([
                'estado_revision',
                'id_usuario_creador',
                'id_usuario_revisor',
                'comentario_revision',
                'fecha_revision',
            ]);
        });
    }
};
