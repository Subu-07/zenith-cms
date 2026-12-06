<template>
  <AdminLayout title="Categories & tags">
    <nav class="tabs" aria-label="Taxonomy">
      <ZiraLink href="/admin/taxonomy" class="tab" :class="{ active: tab === 'category' }">Categories</ZiraLink>
      <ZiraLink href="/admin/taxonomy?tab=tag" class="tab" :class="{ active: tab === 'tag' }">Tags</ZiraLink>
    </nav>

    <div class="taxonomy-layout">
      <form class="card form" novalidate @submit.prevent="save">
        <h3>{{ editing ? `Edit “${editing.name}”` : `Add ${noun}` }}</h3>
        <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

        <FormField id="term-name" label="Name" :error="form.errors.name" required>
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.name" type="text" maxlength="100" :aria-describedby="describedby">
          </template>
        </FormField>
        <FormField id="term-slug" label="Slug" :error="form.errors.slug" :hint="`Used in the address: /${tab}/your-slug. Leave empty to make one from the name.`">
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.slug" type="text" maxlength="120" :aria-describedby="describedby">
          </template>
        </FormField>
        <FormField id="term-description" label="Description" :error="form.errors.description" hint="Shown on the archive page.">
          <template #default="{ id, describedby }">
            <textarea :id="id" v-model="form.data.description" rows="3" maxlength="1000" :aria-describedby="describedby" />
          </template>
        </FormField>
        <div class="form-actions">
          <button type="submit" class="button button-primary" :disabled="form.processing">{{ editing ? 'Save' : `Add ${noun}` }}</button>
          <button v-if="editing" type="button" class="button" @click="startAdd">Cancel</button>
        </div>
      </form>

      <div class="card table-card">
        <p v-if="remove.message" class="alert alert-error" role="alert">{{ remove.message }}</p>
        <table class="table">
          <thead><tr><th>Name</th><th>Slug</th><th>Posts</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
          <tbody>
            <tr v-for="term in terms" :key="term.id">
              <td>{{ term.name }}</td>
              <td class="muted-cell">{{ term.slug }}</td>
              <td>{{ term.count }}</td>
              <td class="actions">
                <div class="row-actions">
                  <a :href="term.url" target="_blank" rel="noopener" class="button button-small">View</a>
                  <button type="button" class="button button-small" @click="startEdit(term)">Edit</button>
                  <button type="button" class="button button-small button-danger" :disabled="remove.processing" @click="destroy(term)">Delete</button>
                </div>
              </td>
            </tr>
            <tr v-if="terms.length === 0"><td colspan="4" class="empty">No {{ noun }}s yet.</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </AdminLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import FormField from '../../Components/FormField.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ tab: String, terms: Array });

const noun = computed(() => (props.tab === 'tag' ? 'tag' : 'category'));
const form = useForm({ name: '', slug: '', description: '' });
const remove = useForm();
const editing = ref(null);

function startAdd() {
  editing.value = null;
  form.data = { name: '', slug: '', description: '' };
  form.errors = {};
  form.message = null;
}
function startEdit(term) {
  editing.value = term;
  form.data = { name: term.name, slug: term.slug, description: term.description };
  form.errors = {};
  form.message = null;
}
// After a save or a tab change the server sends a fresh list.
watch(() => [props.tab, props.terms], startAdd);

function save() {
  if (editing.value) form.post(`/admin/taxonomy/${editing.value.id}`);
  else form.post('/admin/taxonomy', { data: { ...form.data, taxonomy: props.tab } });
}

function destroy(term) {
  const note = term.count ? ` It is used by ${term.count} post${term.count === 1 ? '' : 's'}; they will keep existing.` : '';
  if (window.confirm(`Delete “${term.name}”?${note}`)) remove.post(`/admin/taxonomy/${term.id}/delete`, { data: {} });
}
</script>
