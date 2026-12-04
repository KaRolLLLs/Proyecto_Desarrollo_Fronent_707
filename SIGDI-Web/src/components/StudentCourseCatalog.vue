<script setup>
const props = defineProps({
  groups: { type: Array, required: true },
  requests: { type: Array, required: true },
  enrollments: { type: Array, required: true },
  busy: { type: Boolean, required: true },
});
const emit = defineEmits(['refresh', 'join']);
const days = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

function requestFor(group) {
  return props.requests.find((request) =>
    Number(request.id_grupo) === Number(group.id_grupo)
    && request.tipo?.nombre === 'Inscripción a grupo'
    && ['pendiente', 'en_revision'].includes(request.estado),
  );
}

function latestRequest(group) {
  return props.requests.find((request) =>
    Number(request.id_grupo) === Number(group.id_grupo)
    && request.tipo?.nombre === 'Inscripción a grupo',
  );
}

function enrolledIn(group) {
  return props.enrollments.some((enrollment) =>
    Number(enrollment.id_grupo) === Number(group.id_grupo)
    && ['activa', 'aprobada'].includes(enrollment.estado),
  );
}

function teacherName(group) {
  return group.docente?.usuario?.nombre || 'Por asignar';
}
</script>

<template>
  <div class="catalog-page">
    <div class="tools">
      <p class="muted">Solicita un lugar en un grupo disponible. La inscripción requiere aprobación administrativa.</p>
      <button class="secondary" :disabled="busy" @click="emit('refresh')">Actualizar</button>
    </div>
    <p v-if="!groups.length" class="empty-state">No hay grupos abiertos disponibles por el momento.</p>
    <section class="course-grid">
      <article v-for="group in groups" :key="group.id_grupo" class="course-card">
        <div class="course-title">
          <div>
            <p class="eyebrow">{{ group.curso?.nivel_mcer || 'Curso' }}</p>
            <h2>{{ group.curso?.nombre || 'Curso sin nombre' }}</h2>
          </div>
          <span class="group-key">{{ group.clave }}</span>
        </div>
        <dl class="course-facts">
          <div><dt>Periodo</dt><dd>{{ group.periodo?.nombre || 'No especificado' }}</dd></div>
          <div><dt>Docente</dt><dd>{{ teacherName(group) }}</dd></div>
          <div><dt>Aula</dt><dd>{{ group.aula || 'Por asignar' }}</dd></div>
          <div><dt>Cupo</dt><dd>{{ group.inscritos || 0 }} / {{ group.cupo_max }} inscritos · {{ group.lugares_disponibles }} lugares</dd></div>
        </dl>
        <div v-if="group.horarios?.length" class="schedule-list">
          <strong>Horario</strong>
          <span v-for="(schedule, index) in group.horarios" :key="index">
            {{ days[schedule.dia_semana] || 'Día' }} · {{ schedule.hora_inicio?.slice(0, 5) }}–{{ schedule.hora_fin?.slice(0, 5) }}
          </span>
        </div>
        <p v-else class="muted">Horario por confirmar</p>
        <div class="course-footer">
          <span v-if="enrolledIn(group)" class="enrollment-state">Ya estás inscrito</span>
          <span v-else-if="requestFor(group)" class="pending-state">Solicitud {{ requestFor(group).estado }}</span>
          <span v-else-if="group.lugares_disponibles < 1" class="pending-state">Sin cupo</span>
          <template v-else>
            <span v-if="latestRequest(group)?.estado === 'rechazado'" class="pending-state">Solicitud anterior rechazada</span>
            <button :disabled="busy" @click="emit('join', group)">
              {{ latestRequest(group)?.estado === 'rechazado' ? 'Solicitar nuevamente' : 'Solicitar inscripción' }}
            </button>
          </template>
        </div>
      </article>
    </section>
  </div>
</template>
