<script setup>
import DetailValue from './DetailValue.vue';

defineProps({
  detail: { type: Object, required: true },
  module: { type: Object, default: null },
  title: { type: String, required: true },
});
const emit = defineEmits(['close']);

const hiddenFields = new Set(['contrasena', 'contrasena_hash', 'password', 'token']);

function labelFor(key) {
  const labels = {
    activo: 'Estado',
    aula: 'Aula',
    carrera: 'Carrera',
    certificaciones: 'Certificaciones',
    clave: 'Clave',
    comentario_revision: 'Comentario de revisión',
    codigo_institucional: 'Código institucional',
    creador: 'Creado por',
    correo: 'Correo',
    cupo_max: 'Cupo máximo',
    descripcion: 'Descripción',
    especialidad: 'Especialidad',
    estado: 'Estado',
    estado_revision: 'Estado de revisión',
    fecha_fin: 'Fecha de fin',
    fecha_inicio: 'Fecha de inicio',
    fecha_revision: 'Fecha de revisión',
    horarios: 'Horarios',
    id_docente: 'ID de docente',
    id_estudiante: 'ID de estudiante',
    id_grupo: 'ID de grupo',
    id_matricula: 'ID de matrícula',
    id_periodo: 'ID de periodo',
    id_solicitud: 'ID de solicitud',
    id_usuario_creador: 'ID del docente creador',
    id_usuario_revisor: 'ID del revisor',
    nivel_actual: 'Nivel actual',
    nivel_mcer: 'Nivel MCER',
    nombre: 'Nombre',
    rol: 'Rol',
    revisor: 'Revisado por',
    usuario: 'Cuenta',
  };
  return labels[key] || key.replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase());
}

function visibleEntries(value) {
  return Object.entries(value).filter(([key, item]) =>
    !hiddenFields.has(key.toLowerCase()) && item !== null && item !== '',
  );
}
</script>

<template>
  <div class="overlay">
    <section class="dialog detail-dialog">
      <header class="detail-header">
        <div>
          <small>{{ module?.label || 'DETALLE DEL REGISTRO' }}</small>
          <h2>{{ title }}</h2>
        </div>
        <button class="secondary" @click="emit('close')">Cerrar</button>
      </header>
      <dl class="detail-fields">
        <div v-for="[key, value] in visibleEntries(detail)" :key="key" class="detail-field">
          <dt>{{ labelFor(key) }}</dt>
          <dd><DetailValue :value="value" :label-for="labelFor" /></dd>
        </div>
      </dl>
    </section>
  </div>
</template>
