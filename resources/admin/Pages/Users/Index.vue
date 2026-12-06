<template>
  <AdminLayout title="Users">
    <template #actions>
      <ZiraLink href="/admin/users/create" class="button button-primary"><Icon name="plus" /> Add user</ZiraLink>
    </template>

    <form class="toolbar" role="search" @submit.prevent="search">
      <label class="visually-hidden" for="user-search">Search users</label>
      <input id="user-search" v-model="query" type="search" placeholder="Search by name or email">
      <button type="submit" class="button">Search</button>
    </form>

    <p v-if="remove.message" class="alert alert-error" role="alert">{{ remove.message }}</p>

    <div class="card table-card">
      <table class="table">
        <thead>
          <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last sign-in</th><th><span class="visually-hidden">Actions</span></th></tr>
        </thead>
        <tbody>
          <tr v-for="user in users" :key="user.id">
            <td><ZiraLink :href="`/admin/users/${user.id}/edit`">{{ user.name }}</ZiraLink></td>
            <td>{{ user.email }}</td>
            <td>{{ user.role?.label ?? '—' }}</td>
            <td><span class="badge" :class="`badge-${user.status}`">{{ user.status }}</span></td>
            <td>{{ formatDate(user.last_login_at) }}</td>
            <td class="actions"><div class="row-actions">
              <ZiraLink :href="`/admin/users/${user.id}/edit`" class="button button-small">Edit</ZiraLink>
              <button v-if="user.id !== auth.user.id" type="button" class="button button-small button-danger"
                      :disabled="remove.processing" @click="destroy(user)">Delete</button>
              </div>
            </td>
          </tr>
          <tr v-if="users.length === 0">
            <td colspan="6" class="empty">No users found.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="pagination.last_page > 1" class="pagination" aria-label="Pages">
      <ZiraLink v-if="pagination.page > 1" :href="pageUrl(pagination.page - 1)" class="button button-small">Previous</ZiraLink>
      <span>Page {{ pagination.page }} of {{ pagination.last_page }} · {{ pagination.total }} users</span>
      <ZiraLink v-if="pagination.page < pagination.last_page" :href="pageUrl(pagination.page + 1)" class="button button-small">Next</ZiraLink>
    </nav>
  </AdminLayout>
</template>

<script setup>
import { ref } from 'vue';
import { useZiraVisit } from '../../../../vendor/ziraphp/impulse/resources/js/index.js';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import Icon from '../../Components/Icon.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({ auth: Object, users: Array, pagination: Object, search: String });

const visit = useZiraVisit();
const query = ref(props.search ?? '');
const remove = useForm();

function pageUrl(page) {
  const params = new URLSearchParams();
  if (props.search) params.set('q', props.search);
  if (page > 1) params.set('page', String(page));
  const qs = params.toString();
  return qs ? `/admin/users?${qs}` : '/admin/users';
}

function search() {
  const q = query.value.trim();
  visit(q ? `/admin/users?q=${encodeURIComponent(q)}` : '/admin/users');
}

function destroy(user) {
  if (window.confirm(`Delete ${user.name}? This cannot be undone.`)) {
    remove.post(`/admin/users/${user.id}/delete`, { data: {} });
  }
}

function formatDate(value) {
  return value ? new Date(value).toLocaleString() : 'Never';
}
</script>
