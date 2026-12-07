<template>
  <AdminLayout title="Settings">
    <form class="card form" novalidate @submit.prevent="submit">
      <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

      <FormField id="name" label="Site name" :error="form.errors.name" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.name" type="text" maxlength="100" :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="tagline" label="Tagline" :error="form.errors.tagline" hint="A short line about the site. Themes show it next to the name, and it describes the home page to search engines.">
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.tagline" type="text" maxlength="200" :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="posts_per_page" label="Posts per page" :error="form.errors.posts_per_page" hint="How many posts the blog and archive pages list (1–100).">
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.posts_per_page" type="number" min="1" max="100" class="input-narrow" :aria-describedby="describedby">
        </template>
      </FormField>

      <div class="form-actions">
        <button type="submit" class="button button-primary" :disabled="form.processing">Save settings</button>
      </div>
    </form>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../../Layouts/AdminLayout.vue';
import FormField from '../../Components/FormField.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ settings: Object });

const form = useForm({ ...props.settings });

function submit() {
  form.post('/admin/settings');
}
</script>
