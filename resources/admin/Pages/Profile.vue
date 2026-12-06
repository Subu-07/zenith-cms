<template>
  <AdminLayout title="Your profile">
    <form class="card form" novalidate @submit.prevent="submit">
      <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

      <FormField id="name" label="Name" :error="form.errors.name" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.name" type="text" maxlength="100" autocomplete="name" :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="email" label="Email address" :error="form.errors.email" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.email" type="email" autocomplete="email" :aria-describedby="describedby">
        </template>
      </FormField>

      <fieldset class="fieldset">
        <legend>Change password</legend>
        <FormField id="password" label="New password" :error="form.errors.password" hint="Leave empty to keep your current password.">
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.password" type="password" autocomplete="new-password" :aria-describedby="describedby">
          </template>
        </FormField>
        <FormField v-if="form.data.password" id="current_password" label="Current password" :error="form.errors.current_password" required>
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.current_password" type="password" autocomplete="current-password" :aria-describedby="describedby">
          </template>
        </FormField>
      </fieldset>

      <p class="muted">Role: {{ user.role?.label ?? '—' }}</p>

      <div class="form-actions">
        <button type="submit" class="button button-primary" :disabled="form.processing">Save profile</button>
      </div>
    </form>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../Layouts/AdminLayout.vue';
import FormField from '../Components/FormField.vue';
import { useForm } from '../lib/form.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ user: Object });

const form = useForm({ name: props.user.name, email: props.user.email, password: '', current_password: '' });

function submit() {
  form.post('/admin/profile', {
    onSuccess: () => { form.data.password = ''; form.data.current_password = ''; },
  });
}
</script>
