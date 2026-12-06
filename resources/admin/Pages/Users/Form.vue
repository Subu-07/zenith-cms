<template>
  <AdminLayout :title="user ? `Edit ${user.name}` : 'Add user'">
    <form class="card form" novalidate @submit.prevent="submit">
      <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>
      <p v-if="form.errors.user" class="alert alert-error" role="alert">{{ form.errors.user }}</p>

      <FormField id="name" label="Name" :error="form.errors.name" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.name" type="text" maxlength="100" required :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="email" label="Email address" :error="form.errors.email" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.email" type="email" required autocomplete="off" :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="password" :label="user ? 'New password' : 'Password'" :error="form.errors.password" :required="!user"
                 :hint="user ? 'Leave empty to keep the current password.' : 'At least 10 characters.'">
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.password" type="password" autocomplete="new-password" :aria-describedby="describedby">
        </template>
      </FormField>

      <div class="field-row">
        <FormField id="role_id" label="Role" :error="form.errors.role_id" required>
          <template #default="{ id, describedby }">
            <select :id="id" v-model="form.data.role_id" :aria-describedby="describedby">
              <option v-for="role in roles" :key="role.id" :value="role.id">{{ role.label }}</option>
            </select>
          </template>
        </FormField>

        <FormField id="status" label="Status" :error="form.errors.status">
          <template #default="{ id, describedby }">
            <select :id="id" v-model="form.data.status" :aria-describedby="describedby">
              <option v-for="status in statuses" :key="status" :value="status">{{ status }}</option>
            </select>
          </template>
        </FormField>
      </div>

      <div class="form-actions">
        <button type="submit" class="button button-primary" :disabled="form.processing">
          {{ user ? 'Save changes' : 'Add user' }}
        </button>
        <ZiraLink href="/admin/users" class="button">Cancel</ZiraLink>
      </div>
    </form>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../../Layouts/AdminLayout.vue';
import FormField from '../../Components/FormField.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ user: Object, roles: Array, statuses: Array });

const form = useForm({
  name: props.user?.name ?? '',
  email: props.user?.email ?? '',
  password: '',
  role_id: props.user?.role?.id ?? props.roles.at(-1)?.id ?? '',
  status: props.user?.status ?? 'active',
});

function submit() {
  form.post(props.user ? `/admin/users/${props.user.id}` : '/admin/users');
}
</script>
