<script setup>
import { computed, ref } from 'vue';
import modules from './modules.json';
import AuthView from './components/AuthView.vue';
import WorkspaceView from './components/WorkspaceView.vue';
import RecordDialog from './components/RecordDialog.vue';
import DetailDialog from './components/DetailDialog.vue';
import StudentCourseCatalog from './components/StudentCourseCatalog.vue';
import StudentAttendanceView from './components/StudentAttendanceView.vue';
import StudentGradesView from './components/StudentGradesView.vue';
import TeachingWorkspace from './components/TeachingWorkspace.vue';
import { createRealtimeConnection } from './realtime';

const token = ref('');
const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || '').replace(/\/$/, '');
const user = ref(null);
const error = ref('');
const busy = ref(false);
const mod = ref(null);
const rows = ref([]);
const editing = ref(null);
const fields = ref([]);
const action = ref(null);
const detail = ref(null);
const summary = ref(null);
const query = ref('');
const authMode = ref('login');
const realtimeStatus = ref('offline');
const catalogRequests = ref([]);
const catalogEnrollments = ref([]);
const teachingRevision = ref(0);
const studentGradeSummaries = ref([]);
let echo;
let pendingModuleRefresh = false;
let pendingDashboardRefresh = false;

const menu = computed(() => modules.filter((item) => item.roles.includes(user.value?.rol)));
const canCreate = computed(() => {
  if (!mod.value?.fields.length) return false;
  if (['administrador', 'coordinador'].includes(user.value?.rol)) return true;
  if (user.value?.rol === 'docente') {
    return ['cursos', 'grupos', 'matriculas', 'solicitudes'].includes(mod.value.key);
  }
  return user.value?.rol === 'estudiante' && mod.value.key === 'solicitudes';
});
function canEdit(record) {
  if (!mod.value?.edit) return false;
  if (['administrador', 'coordinador'].includes(user.value?.rol)) return true;
  if (user.value?.rol === 'docente' && mod.value.key === 'grupos') return true;
  return user.value?.rol === 'docente'
    && mod.value.key === 'cursos'
    && ['pendiente', 'rechazado'].includes(record.estado_revision);
}
const canDelete = computed(() => ['administrador', 'coordinador'].includes(user.value?.rol)
  && Boolean(mod.value?.delete));
const visible = computed(() => rows.value.filter((row) =>
  JSON.stringify(row).toLowerCase().includes(query.value.toLowerCase()),
));

async function api(path, method = 'GET', body) {
  const response = await fetch(`${apiBaseUrl}/api/${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token.value ? { Authorization: `Bearer ${token.value}` } : {}),
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  });

  let data;
  try {
    data = await response.json();
  } catch {
    throw Error('Respuesta no JSON. Comprueba que la API de Laravel esté disponible.');
  }

  if (!response.ok || data.status === 'error') {
    if (response.status === 401 && token.value) {
      disconnectRealtime();
      token.value = '';
      user.value = null;
    }
    const validationDetails = Object.entries(data.errors || {})
      .flatMap(([field, messages]) => messages.map((message) => `${field}: ${message}`))
      .join(' ');
    throw Error(validationDetails
      ? `${data.message || 'Error de validación.'} ${validationDetails}`
      : data.message || `HTTP ${response.status}`);
  }

  return data;
}

async function run(callback) {
  if (busy.value) return;
  busy.value = true;
  error.value = '';
  try {
    await callback();
  } catch (exception) {
    error.value = exception.message;
  } finally {
    busy.value = false;
    flushRealtimeUpdates();
  }
}

function disconnectRealtime() {
  if (echo) {
    echo.disconnect();
    echo = null;
  }
  realtimeStatus.value = 'offline';
}

function flushRealtimeUpdates() {
  if (busy.value || editing.value) return;

  const reloadModule = pendingModuleRefresh && Boolean(mod.value);
  const reloadDashboard = pendingDashboardRefresh && Boolean(summary.value);
  if (!reloadModule && !reloadDashboard) return;

  pendingModuleRefresh = false;
  if (reloadDashboard) pendingDashboardRefresh = false;

  run(async () => {
    const updates = [];
    if (reloadModule) updates.push(load());
    if (reloadDashboard) {
      updates.push(api('dashboard/resumen').then((data) => {
        summary.value = data;
      }));
    }
    await Promise.all(updates);
  });
}

function refreshForRealtime(moduleKey) {
  if (moduleKey === 'dashboard') {
    pendingDashboardRefresh = true;
  } else if (
    mod.value?.key === moduleKey
    || (mod.value?.key === 'catalogo' && ['grupos', 'solicitudes', 'matriculas', 'cursos'].includes(moduleKey))
    || (mod.value?.key === 'docencia' && ['grupos', 'matriculas'].includes(moduleKey))
    || (mod.value?.key === 'mis_asistencias' && moduleKey === 'matriculas')
  ) {
    pendingModuleRefresh = true;
  }
  if (mod.value?.key === 'docencia' && ['calificaciones', 'matriculas', 'grupos'].includes(moduleKey)) {
    teachingRevision.value += 1;
  }
  flushRealtimeUpdates();
}

function connectRealtime() {
  disconnectRealtime();
  echo = createRealtimeConnection(token.value);
  echo.connector.pusher.connection.bind('state_change', ({ current }) => {
    realtimeStatus.value = current === 'connected'
      ? 'connected'
      : ['connecting', 'initialized'].includes(current) ? 'connecting' : 'offline';
  });

  const channels = new Set(menu.value.flatMap((item) => item.realtimeChannels || [item.key]));
  if (['administrador', 'coordinador'].includes(user.value.rol)) {
    channels.add('dashboard');
  }
  for (const moduleKey of channels) {
    echo.private(`records.${moduleKey}`).listen('.records.changed', (event) => {
      refreshForRealtime(event.module);
    });
  }
}

function login(credentials) {
  run(async () => {
    const data = await api('auth/login', 'POST', credentials);
    token.value = data.token;
    user.value = data.usuario;
    connectRealtime();
    mod.value = null;
    rows.value = [];
    summary.value = null;
    studentGradeSummaries.value = [];
    if (['administrador', 'coordinador'].includes(user.value.rol)) {
      summary.value = await api('dashboard/resumen');
    }
  });
}

function register(registration) {
  run(async () => {
    await api('auth/register', 'POST', registration);
    authMode.value = 'login';
    error.value = '';
    alert('Cuenta creada. Ya puedes iniciar sesión.');
  });
}

function logout() {
  run(async () => {
    try {
      await api('auth/logout', 'POST');
    } finally {
      disconnectRealtime();
      token.value = '';
      user.value = null;
      rows.value = [];
      editing.value = null;
      detail.value = null;
      mod.value = null;
      summary.value = null;
    }
  });
}

async function load() {
  if (!mod.value) return;
  const selectedModule = mod.value;
  const data = await api(selectedModule.path);
  if (mod.value === selectedModule) {
    const responseKey = selectedModule.responseKey || selectedModule.key;
    rows.value = Array.isArray(data[responseKey]) ? data[responseKey] : [];
    if (selectedModule.key === 'calificaciones') {
      studentGradeSummaries.value = data.promedios || [];
    }
    if (selectedModule.key === 'catalogo') {
      const [requests, enrollments] = await Promise.all([
        api('solicitudes'),
        api('matriculas'),
      ]);
      if (mod.value === selectedModule) {
        catalogRequests.value = requests.solicitudes || [];
        catalogEnrollments.value = enrollments.matriculas || [];
      }
    }
  }
}

function chooseModule(selectedModule) {
  mod.value = selectedModule;
  rows.value = [];
  studentGradeSummaries.value = [];
  editing.value = null;
  detail.value = null;
  query.value = '';
  run(load);
}

function value(record, key) {
  return record?.[key] ?? record?.usuario?.[key] ?? '';
}

function title(record) {
  return value(record, 'nombre')
    || record.clave
    || record.asunto
    || record.titulo
    || record.folio
    || `Registro #${record[mod.value.id] ?? ''}`;
}

function open(record = null, selectedAction = null) {
  if (selectedAction?.suffix === 'dar-de-baja') {
    const alumno = record.estudiante?.usuario?.nombre
      || record.estudiante?.codigo_institucional
      || `matrícula #${record.id_matricula}`;
    const grupo = record.grupo?.clave ? ` del grupo ${record.grupo.clave}` : '';
    if (!confirm(`¿Dar de baja a ${alumno}${grupo}?`)) return;
    run(async () => {
      await api(`matriculas/${record.id_matricula}/estado`, 'PUT', { estado: 'baja' });
      await load();
    });
    return;
  }

  editing.value = record || {};
  action.value = selectedAction;
  fields.value = (selectedAction ? selectedAction.fields : mod.value.fields)
    .filter((field) => field.mode === 'both' || field.mode === (record ? 'edit' : 'create'));
  if (user.value.rol === 'docente' && mod.value.key === 'grupos') {
    fields.value = fields.value.filter((field) => field.key !== 'id_docente');
  }
  if (user.value.rol === 'docente' && mod.value.key === 'cursos') {
    fields.value = fields.value.filter((field) => field.key !== 'activo');
  }
  if (user.value.rol === 'docente' && selectedAction?.suffix === 'estado') {
    fields.value = fields.value.map((field) => ({
      ...field,
      type: 'select',
      options: ['baja'],
    }));
  }
}

function save(form) {
  run(async () => {
    const selectedModule = mod.value;
    const record = editing.value;
    const selectedAction = action.value;
    const payload = {};

    for (const field of fields.value) {
      let value = form[field.key];
      if (field.required && (value === '' || value == null)) {
        throw Error(`Completa ${field.key}`);
      }
      if (field.type === 'number') value = value === '' ? null : Number(value);
      if (field.type === 'json' && typeof value === 'string') {
        if (!value) continue;
        value = JSON.parse(value);
      }
      payload[field.key] = value === '' ? null : value;
    }

    const id = record[selectedModule.id];
    const path = selectedModule.path
      + (id ? `/${id}` : '')
      + (selectedAction ? `/${selectedAction.suffix}` : '');
    await api(path, id ? 'PUT' : 'POST', payload);
    editing.value = null;
    await load();
  });
}

function remove(record) {
  if (!confirm('¿Desactivar este curso?')) return;
  run(async () => {
    await api(`${mod.value.path}/${record[mod.value.id]}`, 'DELETE');
    await load();
  });
}

function allowed(selectedAction, record) {
  if (selectedAction.suffix === 'dar-de-baja') {
    return user.value.rol === 'administrador' && record.estado === 'activa';
  }
  if (selectedAction.suffix === 'revisar') {
    return ['administrador', 'coordinador'].includes(user.value.rol)
      && record.estado_revision === 'pendiente';
  }
  if (selectedAction.suffix === 'atender') {
    return ['administrador', 'coordinador'].includes(user.value.rol);
  }
  if (selectedAction.suffix === 'estado' && user.value.rol === 'docente') {
    return true;
  }
  return ['administrador', 'coordinador'].includes(user.value.rol);
}

function requestEnrollment(group) {
  run(async () => {
    await api('matriculas/solicitar', 'POST', { id_grupo: group.id_grupo });
    await load();
  });
}

</script>

<template>
  <AuthView
    v-if="!user"
    :busy="busy"
    :error="error"
    :mode="authMode"
    @update:mode="authMode = $event"
    @login="login"
    @register="register"
  />
  <WorkspaceView
    v-else
    :user="user"
    :menu="menu"
    :mod="mod"
    :rows="rows"
    :visible="visible"
    :summary="summary"
    :query="query"
    :busy="busy"
    :error="error"
    :realtime-status="realtimeStatus"
    :title="title"
    :allowed="allowed"
    :can-create="canCreate"
    :can-edit="canEdit"
    :can-delete="canDelete"
    @update:query="query = $event"
    @select-module="chooseModule"
    @logout="logout"
    @refresh="run(load)"
    @create="open()"
    @detail="detail = $event"
    @edit="open($event)"
    @action="open($event.record, $event.action)"
    @remove="remove"
  >
    <StudentCourseCatalog
      v-if="mod?.key === 'catalogo'"
      :groups="rows"
      :requests="catalogRequests"
      :enrollments="catalogEnrollments"
      :busy="busy"
      @refresh="run(load)"
      @join="requestEnrollment"
    />
    <TeachingWorkspace
      v-else-if="mod?.key === 'docencia'"
      :groups="rows"
      :api="api"
      :revision="teachingRevision"
      @refresh="run(load)"
    />
    <StudentAttendanceView
      v-else-if="mod?.key === 'mis_asistencias'"
      :enrollments="rows"
      :busy="busy"
      @refresh="run(load)"
    />
    <StudentGradesView
      v-else-if="mod?.key === 'calificaciones'"
      :grades="rows"
      :summaries="studentGradeSummaries"
    />
  </WorkspaceView>
  <RecordDialog
    v-if="editing"
    :editing="editing"
    :module="mod"
    :fields="fields"
    :action="action"
    :api="api"
    :user="user"
    :busy="busy"
    :error="error"
    @close="editing = null"
    @save="save"
  />
  <DetailDialog
    v-if="detail"
    :detail="detail"
    :module="mod"
    :title="title(detail)"
    @close="detail = null"
  />
</template>
