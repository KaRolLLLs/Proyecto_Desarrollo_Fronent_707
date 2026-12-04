<script setup>
import { reactive, ref, watch } from 'vue';

const props = defineProps({
  editing: { type: Object, required: true },
  module: { type: Object, required: true },
  fields: { type: Array, required: true },
  action: { type: Object, default: null },
  api: { type: Function, required: true },
  user: { type: Object, required: true },
  busy: { type: Boolean, required: true },
  error: { type: String, default: '' },
});
const emit = defineEmits(['close', 'save']);
const form = reactive({});
const choices = reactive({});
const choicesError = ref('');
const days = [
  { value: 1, label: 'Lunes' },
  { value: 2, label: 'Martes' },
  { value: 3, label: 'Miércoles' },
  { value: 4, label: 'Jueves' },
  { value: 5, label: 'Viernes' },
  { value: 6, label: 'Sábado' },
  { value: 7, label: 'Domingo' },
];

function value(record, key) {
  return record?.[key] ?? record?.usuario?.[key] ?? '';
}

watch(
  () => [props.editing, props.fields],
  async () => {
    for (const key of Object.keys(form)) delete form[key];
    for (const key of Object.keys(choices)) delete choices[key];
    choicesError.value = '';
    for (const field of props.fields) {
      let fieldValue = value(props.editing, field.key);
      if (field.type === 'bool') {
        fieldValue = props.editing[props.module.id]
          ? Boolean(fieldValue)
          : field.key === 'activo' && props.module.key === 'cursos';
      } else if (field.type === 'json') {
        fieldValue = props.editing[props.module.id] && fieldValue
          ? fieldValue.map((schedule) => ({
            dia_semana: schedule.dia_semana,
            hora_inicio: String(schedule.hora_inicio || '').slice(0, 5),
            hora_fin: String(schedule.hora_fin || '').slice(0, 5),
          }))
          : [];
      } else if (field.type === 'date') {
        fieldValue = String(fieldValue).slice(0, 10);
      }
      form[field.key] = fieldValue;
    }
    await loadChoices(props.fields);
  },
  { immediate: true },
);

async function loadChoices(fields) {
  const needed = new Set(fields.map((field) => field.key));
  const requests = [];
  if (needed.has('id_curso') || needed.has('id_curso_prerrequisito')) {
    requests.push(props.api('cursos').then((data) => {
      choices.cursos = (data.cursos || []).filter((course) =>
        Boolean(course.activo) && course.estado_revision === 'aprobado',
      );
    }));
  }
  if (needed.has('id_periodo')) {
    requests.push(props.api('periodos/activos').then((data) => {
      choices.periodos = data.periodos || [];
    }));
  }
  if (needed.has('id_docente')) {
    requests.push(props.api('docentes').then((data) => {
      choices.docentes = data.docentes || [];
    }));
  }
  if (needed.has('id_estudiante')) {
    requests.push(props.api('estudiantes/disponibles').then((data) => {
      choices.estudiantes = data.estudiantes || [];
    }));
  }
  if (needed.has('id_grupo')) {
    requests.push(props.api('grupos').then((data) => {
      choices.grupos = data.grupos || [];
    }));
  }
  if (needed.has('id_tipo_solicitud')) {
    requests.push(props.api('solicitudes/tipos').then((data) => {
      choices.tipos = data.tipos || [];
    }));
  }
  try {
    await Promise.all(requests);
  } catch (error) {
    choicesError.value = error.message;
  }
}

function choicesFor(field) {
  if (field.key === 'id_curso' || field.key === 'id_curso_prerrequisito') return choices.cursos || [];
  if (field.key === 'id_periodo') return choices.periodos || [];
  if (field.key === 'id_docente') return choices.docentes || [];
  if (field.key === 'id_estudiante') return choices.estudiantes || [];
  if (field.key === 'id_grupo') return choices.grupos || [];
  if (field.key === 'id_tipo_solicitud') return choices.tipos || [];
  return [];
}

function optionValue(field, option) {
  const keys = {
    id_curso: 'id_curso',
    id_curso_prerrequisito: 'id_curso',
    id_periodo: 'id_periodo',
    id_docente: 'id_docente',
    id_estudiante: 'id_estudiante',
    id_grupo: 'id_grupo',
    id_tipo_solicitud: 'id_tipo_solicitud',
  };
  return option[keys[field.key]];
}

function optionLabel(field, option) {
  if (field.key === 'id_curso' || field.key === 'id_curso_prerrequisito') return option.nombre;
  if (field.key === 'id_periodo') return option.nombre;
  if (field.key === 'id_docente' || field.key === 'id_estudiante') {
    return option.usuario?.nombre || option.nombre || `Registro #${optionValue(field, option)}`;
  }
  if (field.key === 'id_grupo') {
    return `${option.clave} · ${option.curso?.nombre || 'Curso'} · ${option.periodo?.nombre || 'Periodo'}`;
  }
  return option.nombre;
}

function addSchedule() {
  form.horarios.push({ dia_semana: 1, hora_inicio: '', hora_fin: '' });
}
</script>

<template>
  <div class="overlay">
    <form class="dialog" @submit.prevent="emit('save', { ...form })">
      <h2>{{ action?.label || (editing[module.id] ? 'Editar' : 'Nuevo registro') }}</h2>
      <p v-if="error" class="error">{{ error }}</p>
      <p v-if="choicesError" class="error">{{ choicesError }}</p>
      <label v-for="field in fields" :key="field.key">
        {{ field.key.replaceAll('_', ' ') }}
        <input
          v-if="field.type === 'bool'"
          v-model="form[field.key]"
          type="checkbox"
        >
        <select
          v-else-if="field.type === 'select' || field.type.includes('|') || ['id_curso', 'id_curso_prerrequisito', 'id_periodo', 'id_docente', 'id_estudiante', 'id_grupo', 'id_tipo_solicitud'].includes(field.key)"
          v-model="form[field.key]"
          :required="field.required"
        >
          <option disabled value="">Seleccionar</option>
          <option
            v-for="option in (field.options || (field.type.includes('|') ? field.type.split('|') : choicesFor(field)))"
            :key="typeof option === 'object' ? optionValue(field, option) : option"
            :value="typeof option === 'object' ? optionValue(field, option) : option"
          >
            {{ typeof option === 'object' ? optionLabel(field, option) : option }}
          </option>
        </select>
        <textarea
          v-else-if="field.type === 'textarea'"
          v-model="form[field.key]"
          :required="field.required"
        />
        <div v-else-if="field.type === 'json'" class="schedule-editor">
          <div v-for="(schedule, index) in form[field.key]" :key="index" class="schedule-row">
            <select v-model="schedule.dia_semana" aria-label="Día de la semana">
              <option v-for="day in days" :key="day.value" :value="day.value">{{ day.label }}</option>
            </select>
            <input v-model="schedule.hora_inicio" type="time" aria-label="Hora de inicio" required>
            <input v-model="schedule.hora_fin" type="time" aria-label="Hora de fin" required>
            <button type="button" class="secondary remove-slot" @click="form[field.key].splice(index, 1)">Quitar</button>
          </div>
          <button type="button" class="secondary" @click="addSchedule">Añadir horario</button>
        </div>
        <input
          v-else
          v-model="form[field.key]"
          :type="field.type"
          :required="field.required"
        >
      </label>
      <div class="actions">
        <button type="button" :disabled="busy" @click="emit('close')">Cancelar</button>
        <button :disabled="busy">Guardar</button>
      </div>
    </form>
  </div>
</template>
