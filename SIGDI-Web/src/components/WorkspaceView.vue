<script setup>
defineProps({
  user: { type: Object, required: true },
  menu: { type: Array, required: true },
  mod: { type: Object, default: null },
  rows: { type: Array, required: true },
  visible: { type: Array, required: true },
  summary: { type: Object, default: null },
  query: { type: String, required: true },
  busy: { type: Boolean, required: true },
  error: { type: String, default: '' },
  realtimeStatus: { type: String, required: true },
  title: { type: Function, required: true },
  allowed: { type: Function, required: true },
  canCreate: { type: Boolean, required: true },
  canEdit: { type: Function, required: true },
  canDelete: { type: Boolean, required: true },
});
const emit = defineEmits([
  'update:query',
  'select-module',
  'logout',
  'refresh',
  'create',
  'detail',
  'edit',
  'action',
  'remove',
]);

function reviewStatus(status) {
  return {
    pendiente: 'Pendiente de revisión',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
  }[status] || status;
}
</script>

<template>
  <div class="shell">
    <aside>
      <h2>SIGDI</h2>
      <p>{{ user.nombre }}<br><small>{{ user.rol }}</small></p>
      <button
        v-for="item in menu"
        :key="item.path"
        :class="{ active: mod === item }"
        :disabled="busy"
        @click="emit('select-module', item)"
      >
        {{ item.label }}
      </button>
      <button :disabled="busy" @click="emit('logout')">Cerrar sesión</button>
    </aside>

    <main>
      <header>
        <div>
          <small>GESTIÓN ACADÉMICA</small>
          <h1>{{ mod?.label || 'Panel principal' }}</h1>
        </div>
        <span class="status" :class="{ online: realtimeStatus === 'connected' }">
          {{ realtimeStatus === 'connected' ? 'En tiempo real' : 'Tiempo real desconectado' }}
        </span>
      </header>
      <p v-if="error" class="error">{{ error }}</p>
      <p v-if="busy">Consultando servidor…</p>

      <section v-if="!mod">
        <h2>Bienvenido, {{ user.nombre }}</h2>
        <div v-if="summary" class="metrics">
          <article v-for="(value, key) in summary.totales" :key="key">
            <strong>{{ value }}</strong>
            <p>{{ key.replaceAll('_', ' ') }}</p>
          </article>
        </div>
        <p>Selecciona un módulo del menú.</p>
      </section>

      <section v-else>
        <slot v-if="['catalogo', 'docencia', 'mis_asistencias', 'calificaciones'].includes(mod.key)" />
        <template v-else>
        <div class="tools">
          <input
            :value="query"
            placeholder="Buscar registros"
            @input="emit('update:query', $event.target.value)"
          >
          <button :disabled="busy" @click="emit('refresh')">Actualizar</button>
          <button v-if="canCreate" :disabled="busy" @click="emit('create')">+ Nuevo</button>
        </div>
        <p class="muted">{{ rows.length }} registros</p>
        <article v-for="(record, index) in visible" :key="index" class="record">
          <div>
            <h3>{{ title(record) }}</h3>
            <p>
              {{ record.codigo_institucional
                || (record.estado_revision ? `Revisión: ${reviewStatus(record.estado_revision)}` : '')
                || record.nivel_mcer || record.fecha_inicio
                || record.estado || record.carrera || '' }}
            </p>
          </div>
          <div class="actions">
            <button @click="emit('detail', record)">Ver</button>
            <button v-if="canEdit(record)" :disabled="busy" @click="emit('edit', record)">Editar</button>
            <button
              v-for="item in mod.actions.filter((action) => allowed(action, record))"
              :key="item.suffix"
              :disabled="busy"
              @click="emit('action', { record, action: item })"
            >
              {{ item.label }}
            </button>
            <button v-if="canDelete" :disabled="busy" @click="emit('remove', record)">
              Desactivar
            </button>
          </div>
        </article>
        <p v-if="!visible.length && !busy">Sin registros.</p>
        </template>
      </section>
    </main>
  </div>
</template>
