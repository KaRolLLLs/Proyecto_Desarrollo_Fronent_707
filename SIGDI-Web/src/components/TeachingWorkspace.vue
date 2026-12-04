<script setup>
import { reactive, ref, watch } from 'vue';

const props = defineProps({
  groups: { type: Array, required: true },
  api: { type: Function, required: true },
  revision: { type: Number, required: true },
});
const emit = defineEmits(['refresh']);
const selectedGroupId = ref('');
const selectedDate = ref(todayLocal());
const attendance = ref([]);
const enrollments = ref([]);
const evaluations = ref([]);
const averages = ref([]);
const totalWeight = ref(0);
const busy = ref(false);
const error = ref('');
const attendanceError = ref('');
const gradeError = ref('');
const attendanceSaved = ref(false);
const attendanceLoading = ref(false);
const evaluation = reactive({
  nombre: '',
  tipo: 'actividad',
  ponderacion: 0,
  fecha: todayLocal(),
});
const gradeInputs = reactive({});
const correctionReasons = reactive({});
let attendanceLoadSequence = 0;
let gradesLoadSequence = 0;

function todayLocal() {
  const date = new Date();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${date.getFullYear()}-${month}-${day}`;
}

watch(
  () => props.groups,
  (groups) => {
    if (!groups.some((group) => String(group.id_grupo) === selectedGroupId.value)) {
      selectedGroupId.value = groups.length ? String(groups[0].id_grupo) : '';
    }
  },
  { immediate: true },
);

watch(
  () => [selectedGroupId.value, selectedDate.value, props.revision],
  loadAttendance,
  { immediate: true },
);

watch(
  () => [selectedGroupId.value, selectedDate.value],
  () => {
    attendanceSaved.value = false;
  },
);

watch(
  () => [selectedGroupId.value, props.revision],
  loadGrades,
  { immediate: true },
);

async function loadAttendance() {
  const sequence = ++attendanceLoadSequence;
  if (!selectedGroupId.value) {
    attendance.value = [];
    attendanceError.value = '';
    attendanceLoading.value = false;
    return;
  }
  attendanceLoading.value = true;
  attendanceError.value = '';
  try {
    const result = await props.api(
      `academico/grupos/${selectedGroupId.value}/asistencias?fecha=${selectedDate.value}`,
    );
    if (sequence !== attendanceLoadSequence) return;
    attendance.value = result.asistencias || [];
  } catch (exception) {
    if (sequence === attendanceLoadSequence) attendanceError.value = exception.message;
  } finally {
    if (sequence === attendanceLoadSequence) attendanceLoading.value = false;
  }
}

async function loadGrades() {
  const sequence = ++gradesLoadSequence;
  if (!selectedGroupId.value) {
    enrollments.value = [];
    evaluations.value = [];
    averages.value = [];
    totalWeight.value = 0;
    gradeError.value = '';
    return;
  }
  gradeError.value = '';
  try {
    const result = await props.api(
      `academico/grupos/${selectedGroupId.value}/calificaciones`,
    );
    if (sequence !== gradesLoadSequence) return;
    enrollments.value = result.matriculas || [];
    evaluations.value = result.evaluaciones || [];
    averages.value = result.promedios || [];
    totalWeight.value = Number(result.ponderacion_total || 0);
    for (const item of evaluations.value) {
      for (const score of item.calificaciones || []) {
        gradeInputs[gradeKey(item.id_evaluacion_grupo, score.id_matricula)] = score.nota;
      }
    }
  } catch (exception) {
    if (sequence === gradesLoadSequence) gradeError.value = exception.message;
  }
}

async function saveAttendance() {
  if (busy.value || !attendance.value.length) return;
  busy.value = true;
  error.value = '';
  attendanceSaved.value = false;
  try {
    await props.api('academico/asistencias', 'POST', {
      id_grupo: Number(selectedGroupId.value),
      fecha: selectedDate.value,
      asistencias: attendance.value.map(({ id_matricula, estado_asistencia }) => ({
        id_matricula,
        estado: estado_asistencia,
      })),
    });
    attendanceSaved.value = true;
    await loadAttendance();
  } catch (exception) {
    error.value = exception.message;
  } finally {
    busy.value = false;
  }
}

async function createEvaluation() {
  if (busy.value || !evaluation.nombre.trim()) return;
  busy.value = true;
  error.value = '';
  try {
    await props.api('academico/evaluaciones-grupo', 'POST', {
      id_grupo: Number(selectedGroupId.value),
      nombre: evaluation.nombre.trim(),
      tipo: evaluation.tipo,
      ponderacion: Number(evaluation.ponderacion),
      fecha: evaluation.fecha || null,
    });
    evaluation.nombre = '';
    evaluation.ponderacion = 0;
    await loadGrades();
  } catch (exception) {
    error.value = exception.message;
  } finally {
    busy.value = false;
  }
}

function gradeKey(evaluationId, enrollmentId) {
  return `${evaluationId}-${enrollmentId}`;
}

function currentGrade(evaluationItem, enrollment) {
  return evaluationItem.calificaciones?.find(
    (item) => Number(item.id_matricula) === Number(enrollment.id_matricula),
  );
}

function studentName(enrollment) {
  return enrollment.estudiante?.usuario?.nombre
    || enrollment.estudiante?.codigo_institucional
    || `Matrícula ${enrollment.id_matricula}`;
}

function weightedAverage(enrollment) {
  return averages.value.find(
    (item) => Number(item.id_matricula) === Number(enrollment.id_matricula),
  );
}

async function saveGrade(evaluationItem, enrollment) {
  const key = gradeKey(evaluationItem.id_evaluacion_grupo, enrollment.id_matricula);
  const value = gradeInputs[key];
  if (busy.value || value === '' || value === undefined || value === null) return;
  const reason = correctionReasons[key]?.trim() || '';
  if (evaluationItem.estado === 'publicada' && !reason) {
    error.value = 'Indica el motivo para corregir una calificación publicada.';
    return;
  }
  busy.value = true;
  error.value = '';
  try {
    await props.api(
      `academico/evaluaciones-grupo/${evaluationItem.id_evaluacion_grupo}/matriculas/${enrollment.id_matricula}/calificacion`,
      'PUT',
      {
        nota: Number(value),
        ...(evaluationItem.estado === 'publicada' ? { motivo: reason } : {}),
      },
    );
    correctionReasons[key] = '';
    await loadGrades();
  } catch (exception) {
    error.value = exception.message;
  } finally {
    busy.value = false;
  }
}

async function publishEvaluation(evaluationItem) {
  busy.value = true;
  error.value = '';
  try {
    await props.api(
      `academico/evaluaciones-grupo/${evaluationItem.id_evaluacion_grupo}/publicar`,
      'PUT',
    );
    await loadGrades();
  } catch (exception) {
    error.value = exception.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="teaching-page">
    <div class="tools">
      <button class="secondary" @click="emit('refresh')">Actualizar grupos</button>
    </div>

    <p v-if="error" class="error">{{ error }}</p>
    <div v-if="groups.length" class="teaching-filters">
      <label>
        Grupo
        <select v-model="selectedGroupId" :disabled="busy">
          <option v-for="group in groups" :key="group.id_grupo" :value="String(group.id_grupo)">
            {{ group.clave }} · {{ group.curso?.nombre || 'Curso' }} · {{ group.periodo?.nombre || 'Periodo' }}
          </option>
        </select>
      </label>
      <label>
        Fecha de asistencia
        <input v-model="selectedDate" type="date" :disabled="busy" required>
      </label>
    </div>
    <p v-else class="empty-state">No tienes grupos asignados. Crea o solicita un grupo para comenzar.</p>

    <template v-if="selectedGroupId">
      <section class="teaching-section">
        <div class="section-heading">
          <div>
            <h2>Asistencia</h2>
            <p class="muted">{{ attendance.length }} alumnos con matrícula activa</p>
          </div>
          <button :disabled="busy || attendanceLoading || !attendance.length" @click="saveAttendance">
            {{ busy ? 'Guardando…' : attendanceSaved ? 'Asistencia guardada' : 'Guardar asistencia' }}
          </button>
        </div>
        <p v-if="attendanceError" class="error">{{ attendanceError }}</p>
        <p v-if="attendanceSaved" class="attendance-success">Asistencia guardada para {{ selectedDate }}.</p>
        <p v-if="attendanceLoading" class="muted">Cargando lista de asistencia…</p>
        <div v-if="attendance.length" class="table-wrap">
          <table>
            <thead><tr><th>Alumno</th><th>Código</th><th>Estado</th></tr></thead>
            <tbody>
              <tr v-for="student in attendance" :key="student.id_matricula">
                <td>{{ student.nombre }}</td>
                <td>{{ student.codigo_institucional || '—' }}</td>
                <td>
                  <select
                    v-model="student.estado_asistencia"
                    :disabled="busy || attendanceLoading"
                    @change="attendanceSaved = false"
                  >
                    <option value="presente">Presente</option>
                    <option value="falta">Falta</option>
                    <option value="retardo">Retardo</option>
                    <option value="justificada">Justificada</option>
                  </select>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else-if="!attendanceLoading" class="empty-state">Este grupo aún no tiene alumnos inscritos.</p>
      </section>

      <section class="teaching-section">
        <div class="section-heading">
          <div>
            <h2>Calificaciones</h2>
            <p class="muted">
              Ponderación definida: {{ totalWeight.toFixed(2) }}% de 100%.
              El promedio final aparece cuando todas las evaluaciones están publicadas y suman 100%.
            </p>
          </div>
        </div>
        <p v-if="gradeError" class="error">{{ gradeError }}</p>

        <form class="grade-setup" @submit.prevent="createEvaluation">
          <label>
            Nombre de la evaluación
            <input v-model="evaluation.nombre" maxlength="80" placeholder="Ej. Examen parcial" required>
          </label>
          <label>Tipo
            <select v-model="evaluation.tipo">
              <option value="parcial">Parcial</option>
              <option value="final">Final</option>
              <option value="actividad">Actividad</option>
              <option value="otro">Otro</option>
            </select>
          </label>
          <label>Ponderación (%)
            <input v-model.number="evaluation.ponderacion" type="number" min="0.01" max="100" step="0.01" required>
          </label>
          <label>Fecha<input v-model="evaluation.fecha" type="date"></label>
          <button :disabled="busy || !evaluation.nombre.trim()">
            Crear evaluación para el grupo
          </button>
        </form>

        <div v-if="evaluations.length" class="grade-list">
          <article v-for="item in evaluations" :key="item.id_evaluacion_grupo" class="grade-card">
            <div class="section-heading">
              <div>
                <h3>{{ item.nombre }} · {{ item.ponderacion }}%</h3>
                <p class="muted">{{ item.tipo }} · {{ item.fecha || 'Sin fecha' }}</p>
              </div>
              <div>
                <span class="enrollment-state">{{ item.estado === 'publicada' ? 'Publicada' : 'Borrador' }}</span>
                <button
                  v-if="item.estado === 'borrador'"
                  :disabled="busy || !enrollments.length"
                  @click="publishEvaluation(item)"
                >
                  Publicar a todo el grupo
                </button>
              </div>
            </div>
            <div v-if="enrollments.length" class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>Alumno</th>
                    <th>Calificación (0–100)</th>
                    <th v-if="item.estado === 'publicada'">Motivo de corrección</th>
                    <th>Acción</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="enrollment in enrollments" :key="enrollment.id_matricula">
                    <td>
                      {{ studentName(enrollment) }}
                      <small v-if="weightedAverage(enrollment)" class="muted">
                        Parcial: {{ weightedAverage(enrollment).puntos_ponderados }} pts
                        ({{ weightedAverage(enrollment).ponderacion_publicada }}%)
                        <template v-if="weightedAverage(enrollment).completo">
                          · Final: {{ weightedAverage(enrollment).nota_final }}
                        </template>
                      </small>
                    </td>
                    <td>
                      <input
                        v-model="gradeInputs[gradeKey(item.id_evaluacion_grupo, enrollment.id_matricula)]"
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        :aria-label="`Calificación de ${studentName(enrollment)}`"
                      >
                    </td>
                    <td v-if="item.estado === 'publicada'">
                      <input
                        v-model="correctionReasons[gradeKey(item.id_evaluacion_grupo, enrollment.id_matricula)]"
                        maxlength="500"
                        placeholder="Motivo obligatorio"
                      >
                    </td>
                    <td>
                      <button
                        :disabled="busy"
                        @click="saveGrade(item, enrollment)"
                      >
                        {{ item.estado === 'publicada' ? 'Corregir nota' : 'Guardar nota' }}
                      </button>
                      <span v-if="currentGrade(item, enrollment)" class="muted">
                        Actual: {{ currentGrade(item, enrollment).nota }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="empty-state">No hay alumnos activos en este grupo.</p>
          </article>
        </div>
        <p v-else class="empty-state">Crea la primera evaluación compartida para este grupo.</p>

        <details
          v-for="enrollment in enrollments.filter((item) => item.evaluaciones?.length)"
          :key="`legacy-${enrollment.id_matricula}`"
          class="grade-card"
        >
          <summary>Calificaciones anteriores · {{ studentName(enrollment) }}</summary>
          <ul class="evaluation-list">
            <li v-for="oldEvaluation in enrollment.evaluaciones" :key="oldEvaluation.id_evaluacion">
              <span>
                {{ oldEvaluation.nombre }} · {{ oldEvaluation.calificacion?.nota ?? 'Sin nota' }}
                ({{ oldEvaluation.ponderacion }}%)
              </span>
              <span v-if="oldEvaluation.calificacion?.publicada" class="enrollment-state">Publicada</span>
            </li>
          </ul>
        </details>
      </section>
    </template>
  </div>
</template>
