<script setup>
defineOptions({ name: 'DetailValue' });

const hiddenFields = new Set(['contrasena', 'contrasena_hash', 'password', 'token']);

defineProps({
  value: { type: [String, Number, Boolean, Array, Object], default: null },
  labelFor: { type: Function, required: true },
});

function entries(value) {
  return Object.entries(value).filter(([key, item]) =>
    !hiddenFields.has(key.toLowerCase()) && item !== null && item !== '',
  );
}

function display(value) {
  if (typeof value === 'boolean') return value ? 'Sí' : 'No';
  return value == null || value === '' ? 'Sin información' : String(value);
}
</script>

<template>
  <span v-if="value == null || value === ''" class="detail-empty">Sin información</span>
  <span v-else-if="typeof value === 'boolean'" class="detail-badge" :class="{ positive: value }">
    {{ display(value) }}
  </span>
  <ul v-else-if="Array.isArray(value)" class="detail-list">
    <li v-for="(item, index) in value" :key="index" class="detail-list-item">
      <dl v-if="item && typeof item === 'object'" class="detail-nested-fields">
        <div v-for="[key, nestedValue] in entries(item)" :key="key">
          <dt>{{ labelFor(key) }}</dt>
          <dd><DetailValue :value="nestedValue" :label-for="labelFor" /></dd>
        </div>
      </dl>
      <span v-else>{{ display(item) }}</span>
    </li>
  </ul>
  <dl v-else-if="value && typeof value === 'object'" class="detail-nested-fields">
    <div v-for="[key, nestedValue] in entries(value)" :key="key">
      <dt>{{ labelFor(key) }}</dt>
      <dd><DetailValue :value="nestedValue" :label-for="labelFor" /></dd>
    </div>
  </dl>
  <span v-else>{{ display(value) }}</span>
</template>
