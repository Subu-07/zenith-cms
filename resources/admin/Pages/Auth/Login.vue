<template>
  <div class="auth-page">
    <form class="auth-card" novalidate @submit.prevent="form.post('/admin/login')">
      <div class="brand auth-brand">
        <span class="brand-mark" aria-hidden="true">Z</span>
        <span class="brand-name">{{ app?.name ?? 'Zenith CMS' }}</span>
      </div>
      <h1>Sign in</h1>

      <p v-if="form.message && !form.errors.email" class="alert alert-error" role="alert">{{ form.message }}</p>

      <FormField id="email" label="Email address" :error="form.errors.email">
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.email" type="email" autocomplete="username" required autofocus
                 :aria-describedby="describedby" :aria-invalid="!!form.errors.email">
        </template>
      </FormField>

      <FormField id="password" label="Password" :error="form.errors.password">
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.password" type="password" autocomplete="current-password" required
                 :aria-describedby="describedby" :aria-invalid="!!form.errors.password">
        </template>
      </FormField>

      <button type="submit" class="button button-primary button-block" :disabled="form.processing">
        {{ form.processing ? 'Signing in…' : 'Sign in' }}
      </button>
    </form>
  </div>
</template>

<script setup>
import FormField from '../../Components/FormField.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
defineProps({ app: Object });

const form = useForm({ email: '', password: '' });
</script>
