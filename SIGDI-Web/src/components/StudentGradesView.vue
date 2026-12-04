<script setup>
defineProps({
  grades: { type: Array, required: true },
  summaries: { type: Array, required: true },
});

function gradeName(grade) {
  return grade.nombre_evaluacion || grade.nombre || grade.evaluacion || 'Evaluación';
}

function scalarDetails(grade) {
  return Object.entries(grade).filter(([key, value]) => (
    !/^id_/.test(key)
    && !['nombre', 'nombre_evaluacion', 'evaluacion', 'fuente'].includes(key)
    && (value === null || ['string', 'number', 'boolean'].includes(typeof value))
  ));
}

function label(key) {
  return key.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
</script>

<template>
  <div class="student-grades">
    <section class="teaching-section">
      <h2>Promedio por curso</h2>
      <p class="muted">
        El avance muestra los puntos ponderados de evaluaciones publicadas.
        La nota final solo se muestra al completar el 100% de la ponderación.
      </p>
      <div v-if="summaries.length" class="grade-list">
        <article v-for="summary in summaries" :key="summary.id_matricula" class="grade-card">
          <h3>{{ summary.curso }} · {{ summary.grupo }}</h3>
          <p>
            Avance: {{ summary.puntos_ponderados }} puntos de la nota final
            ({{ summary.ponderacion_publicada }}% publicado de {{ summary.ponderacion_total }}% definido).
          </p>
          <strong v-if="summary.completo">Nota final: {{ summary.nota_final }} / 100</strong>
          <span v-else class="muted">Nota final pendiente de completar/publicar.</span>
        </article>
      </div>
      <p v-else class="empty-state">Aún no tienes evaluaciones grupales registradas.</p>
    </section>

    <section class="teaching-section">
      <h2>Evaluaciones publicadas</h2>
      <article v-for="(grade, index) in grades" :key="grade.id_calificacion || index" class="grade-card">
        <h3>{{ gradeName(grade) }}</h3>
        <div class="grade-details">
          <p v-for="[key, value] in scalarDetails(grade)" :key="key">
            <strong>{{ label(key) }}:</strong> {{ value ?? '—' }}
          </p>
        </div>
      </article>
      <p v-if="!grades.length" class="empty-state">Todavía no hay calificaciones publicadas.</p>
    </section>
  </div>
</template>
