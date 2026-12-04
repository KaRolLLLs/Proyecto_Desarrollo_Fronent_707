<script setup>
defineProps({
  enrollments: { type: Array, required: true },
  busy: { type: Boolean, required: true },
});
const emit = defineEmits(['refresh']);

const attendanceStates = [
  { key: 'presente', label: 'Presentes' },
  { key: 'falta', label: 'Faltas' },
  { key: 'retardo', label: 'Retardos' },
  { key: 'justificada', label: 'Justificadas' },
];

function countFor(enrollment, status) {
  return (enrollment.asistencias || []).filter((item) => item.estado === status).length;
}

function formatDate(value) {
  const [year, month, day] = String(value).slice(0, 10).split('-').map(Number);
  if (!year || !month || !day) return 'Fecha no disponible';
  return new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(new Date(year, month - 1, day));
}

function statusLabel(status) {
  return {
    presente: 'Presente',
    falta: 'Falta',
    retardo: 'Retardo',
    justificada: 'Justificada',
  }[status] || status;
}
</script>

<template>
  <div class="student-attendance">
    <div class="tools">
      <p class="muted">Consulta el registro de asistencia de tus grupos.</p>
      <button class="secondary" :disabled="busy" @click="emit('refresh')">Actualizar</button>
    </div>

    <p v-if="!enrollments.length" class="empty-state">
      Aún no tienes grupos con registros de asistencia.
    </p>

    <article v-for="enrollment in enrollments" :key="enrollment.id_matricula" class="attendance-course">
      <header class="attendance-course-header">
        <div>
          <p class="eyebrow">{{ enrollment.grupo?.clave || 'Grupo' }}</p>
          <h2>{{ enrollment.grupo?.curso?.nombre || 'Curso' }}</h2>
          <p class="muted">{{ enrollment.grupo?.periodo?.nombre || '' }}</p>
        </div>
        <span class="group-key">{{ enrollment.estado }}</span>
      </header>

      <div class="attendance-totals">
        <div v-for="item in attendanceStates" :key="item.key">
          <strong>{{ countFor(enrollment, item.key) }}</strong>
          <span>{{ item.label }}</span>
        </div>
      </div>

      <div v-if="enrollment.asistencias?.length" class="attendance-history">
        <h3>Historial por fecha</h3>
        <ul>
          <li v-for="record in enrollment.asistencias" :key="record.id_asistencia">
            <time :datetime="String(record.fecha).slice(0, 10)">{{ formatDate(record.fecha) }}</time>
            <span class="attendance-badge" :class="`attendance-${record.estado}`">
              {{ statusLabel(record.estado) }}
            </span>
          </li>
        </ul>
      </div>
      <p v-else class="muted">Todavía no hay asistencias registradas en este grupo.</p>
    </article>
  </div>
</template>
