<template>
  <AdminLayout title="Plugins">
    <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

    <div class="card table-card">
      <table class="table plugin-table">
        <thead>
          <tr>
            <th>Plugin</th>
            <th>Status</th>
            <th><span class="visually-hidden">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="plugin in plugins" :key="plugin.name">
            <td>
              <strong>{{ plugin.title }}</strong>
              <span class="hint plugin-version">{{ [plugin.version && `${plugin.version}`, plugin.author && `by ${plugin.author}`].filter(Boolean).join(' ') }}</span>
              <p v-if="plugin.description" class="plugin-description">{{ plugin.description }}</p>
              <p v-for="error in plugin.errors" :key="error" class="error">{{ error }}</p>
              <p v-if="plugin.failure" class="error">It failed to load: {{ plugin.failure }}</p>
              <p v-if="plugin.locked" class="hint">Enabled in the configuration (<code>zenith.plugins.always_enabled</code>).</p>
            </td>
            <td><span class="badge" :class="`badge-${status(plugin).key}`">{{ status(plugin).label }}</span></td>
            <td class="actions">
              <button v-if="plugin.enabled && !plugin.locked" type="button" class="button button-small" :disabled="form.processing"
                      @click="toggle(plugin, 'disable')">
                Disable
              </button>
              <button v-else-if="!plugin.enabled && plugin.errors.length === 0" type="button" class="button button-small button-primary"
                      :disabled="form.processing" @click="toggle(plugin, 'enable')">
                Enable
              </button>
            </td>
          </tr>
          <tr v-if="plugins.length === 0">
            <td colspan="3" class="empty">No plugins are installed.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <p class="hint install-hint">
      Find plugins in the <a href="/admin/marketplace">Marketplace</a>, or copy a plugin's folder into <code>plugins/</code>; then enable it here.
      Plugins run code on your server: install only plugins you trust.
    </p>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../../Layouts/AdminLayout.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
defineProps({ plugins: Array });

const form = useForm({});

function status(plugin) {
  if (plugin.errors.length) return { key: 'disabled', label: 'Cannot load' };
  if (plugin.failure) return { key: 'failed', label: 'Failed' };
  if (plugin.enabled) return { key: 'published', label: 'Active' };
  return { key: 'draft', label: 'Inactive' };
}

function toggle(plugin, action) {
  form.post(`/admin/plugins/${plugin.name}/${action}`, { data: {} });
}
</script>
