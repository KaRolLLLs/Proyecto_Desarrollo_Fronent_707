<script setup>
import { reactive, ref, watch } from 'vue';

const props = defineProps({
  busy: { type: Boolean, required: true },
  error: { type: String, default: '' },
  mode: { type: String, required: true },
});
const emit = defineEmits(['login', 'register', 'update:mode']);

const email = ref('');
const password = ref('');
const registration = reactive({
  nombre: '',
  correo: '',
  contrasena: '',
  contrasena_confirmation: '',
  codigo_institucional: '',
  nivel_actual: 'A1',
  carrera: '',
});

watch(() => props.mode, (mode) => {
  if (mode === 'login') {
    Object.assign(registration, {
      nombre: '',
      correo: '',
      contrasena: '',
      contrasena_confirmation: '',
      codigo_institucional: '',
      nivel_actual: 'A1',
      carrera: '',
    });
  }
});

function submitLogin() {
  emit('login', { correo: email.value, contrasena: password.value });
}

function submitRegistration() {
  emit('register', { ...registration });
}
</script>

<template>
  <div class="login">
    <form v-if="mode === 'login'" @submit.prevent="submitLogin">
      <span class="brand">SIGDI</span>
      <h1>Sistema de inglés</h1>
      <p>Accede con tu cuenta institucional.</p>
      <label>Correo<input v-model="email" type="email" required></label>
      <label>Contraseña<input v-model="password" type="password" required></label>
      <button :disabled="busy">Ingresar</button>
      <button type="button" class="secondary" @click="emit('update:mode', 'register')">
        Crear cuenta de estudiante
      </button>
      <p v-if="error" class="error">{{ error }}</p>
    </form>

    <form v-else @submit.prevent="submitRegistration">
      <span class="brand">SIGDI</span>
      <h1>Crear cuenta</h1>
      <p>Registro para estudiantes.</p>
      <label>Nombre completo<input v-model="registration.nombre" required></label>
      <label>Correo institucional<input v-model="registration.correo" type="email" required></label>
      <label>Código institucional<input v-model="registration.codigo_institucional" required></label>
      <label>Carrera<input v-model="registration.carrera" required></label>
      <label>
        Nivel actual
        <select v-model="registration.nivel_actual">
          <option>A1</option>
          <option>A2</option>
          <option>B1</option>
          <option>B2</option>
          <option>C1</option>
          <option>C2</option>
        </select>
      </label>
      <label>
        Contraseña
        <input v-model="registration.contrasena" type="password" minlength="6" required>
      </label>
      <label>
        Confirmar contraseña
        <input
          v-model="registration.contrasena_confirmation"
          type="password"
          minlength="6"
          required
        >
      </label>
      <button :disabled="busy">Registrar cuenta</button>
      <button type="button" class="secondary" @click="emit('update:mode', 'login')">
        Volver al inicio de sesión
      </button>
      <p v-if="error" class="error">{{ error }}</p>
    </form>
  </div>
</template>
