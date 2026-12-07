<template>
  <AdminLayout title="Marketplace">
    <template #actions>
      <button type="button" class="button" :disabled="form.processing" @click="refresh"><Icon name="refresh" /> Check for updates</button>
    </template>

    <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>
    <p v-if="error" class="alert alert-error" role="alert">
      The marketplace could not be reached: {{ error }}
      <template v-if="items.length">Showing the list from {{ fetchedLabel }}.</template>
    </p>
    <p v-if="!canInstall" class="alert">
      Installing from the marketplace is switched off on this site (<code>zenith.marketplace.install</code>).
      To add a theme or plugin, download it and copy its folder into <code>themes/</code> or <code>plugins/</code>.
    </p>

    <div class="filters marketplace-filters">
      <div v-if="types.length > 1" class="tabs" role="tablist">
        <button v-for="tab in tabs" :key="tab.key" type="button" role="tab" class="tab" :class="{ active: active === tab.key }"
                :aria-selected="active === tab.key" @click="active = tab.key">
          {{ tab.label }} <span class="count">{{ tab.count }}</span>
        </button>
      </div>
      <input v-model="search" type="search" class="marketplace-search" placeholder="Search themes and plugins" aria-label="Search the marketplace">
    </div>

    <div class="marketplace-grid">
      <article v-for="item in shown" :key="`${item.type}/${item.name}`" class="card marketplace-card">
        <img v-if="item.screenshot" :src="item.screenshot" alt="" class="marketplace-shot" loading="lazy" referrerpolicy="no-referrer">
        <div class="marketplace-body">
          <p class="marketplace-type"><Icon :name="item.type" /> {{ item.type === 'theme' ? 'Theme' : 'Plugin' }}</p>
          <h3>
            {{ item.title }}
            <span v-if="badge(item)" class="badge" :class="`badge-${badge(item).key}`">{{ badge(item).label }}</span>
          </h3>
          <p class="hint">
            {{ [`Version ${item.version}`, item.author && `by ${item.author}`, item.license].filter(Boolean).join(' · ') }}
          </p>
          <p v-if="item.description">{{ item.description }}</p>
          <p v-if="item.tags.length" class="marketplace-tags">
            <span v-for="tag in item.tags" :key="tag" class="tag">{{ tag }}</span>
          </p>
          <p v-if="item.status === 'update'" class="hint">Installed: {{ item.installedVersion }}.</p>
          <p v-if="item.status === 'manual'" class="hint">
            A {{ item.type }} folder named <code>{{ item.name }}</code> (version {{ item.installedVersion }}) was copied in by hand,
            so the marketplace leaves it alone.
          </p>
          <p v-if="!item.compatible" class="error">Needs Zenith CMS {{ item.zenith }} or newer (this site runs {{ zenithVersion }}).</p>
        </div>

        <div class="marketplace-actions">
          <template v-if="canInstall">
            <button v-if="item.status === 'available'" type="button" class="button button-primary"
                    :disabled="form.processing || !item.compatible" @click="install(item)">
              <Icon name="download" /> Install
            </button>
            <button v-if="item.status === 'update'" type="button" class="button button-primary"
                    :disabled="form.processing || !item.compatible" @click="install(item)">
              <Icon name="download" /> Update to {{ item.version }}
            </button>
            <button v-if="item.removable" type="button" class="button button-danger" :disabled="form.processing" @click="remove(item)">
              Remove
            </button>
            <a v-if="item.status === 'installed' || item.status === 'update'" :href="item.type === 'theme' ? '/admin/themes' : '/admin/plugins'"
               class="button-link">{{ item.type === 'theme' ? 'Themes' : 'Plugins' }} page</a>
          </template>
          <a v-if="item.homepage" :href="item.homepage" target="_blank" rel="noopener noreferrer" class="button-link">
            Details <Icon name="external" />
          </a>
        </div>
      </article>
    </div>

    <p v-if="shown.length === 0" class="empty card">
      {{ items.length === 0 ? 'The marketplace has nothing to show yet.' : 'Nothing matches your search.' }}
    </p>

    <p class="hint install-hint">
      Themes and plugins in the marketplace are made by their authors and reviewed when they are listed.
      Every download is checked against the checksum in the marketplace list before it is unpacked.
      Plugins run code on your server: install only plugins you trust. New plugins are installed switched off.
      <a href="https://subu-07.github.io/zenith-cms/marketplace" target="_blank" rel="noopener">List your own</a>.
    </p>
  </AdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import Icon from '../../Components/Icon.vue';
import { useForm } from '../../lib/form.js';
import { formatDate } from '../../lib/dates.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  items: Array,
  types: Array,
  canInstall: Boolean,
  error: String,
  fetchedAt: String,
  zenithVersion: String,
});

const form = useForm({});
const search = ref('');
const active = ref('all');

const tabs = computed(() => [
  { key: 'all', label: 'All', count: props.items.length },
  { key: 'theme', label: 'Themes', count: props.items.filter((item) => item.type === 'theme').length },
  { key: 'plugin', label: 'Plugins', count: props.items.filter((item) => item.type === 'plugin').length },
  { key: 'installed', label: 'Installed', count: props.items.filter((item) => ['installed', 'update'].includes(item.status)).length },
]);

const shown = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
  return props.items.filter((item) => {
    if (active.value === 'installed' && !['installed', 'update'].includes(item.status)) return false;
    if (['theme', 'plugin'].includes(active.value) && item.type !== active.value) return false;
    const text = [item.title, item.name, item.description, item.author, ...item.tags].join(' ').toLowerCase();
    return words.every((word) => text.includes(word));
  });
});

const fetchedLabel = computed(() => (props.fetchedAt ? formatDate(props.fetchedAt) : 'earlier'));

function badge(item) {
  if (item.status === 'installed') return { key: 'published', label: 'Installed' };
  if (item.status === 'update') return { key: 'scheduled', label: 'Update available' };
  if (item.status === 'manual') return { key: 'draft', label: 'Copied in by hand' };
  return null;
}

function install(item) {
  if (item.type === 'plugin' && item.status === 'available'
      && !window.confirm(`Install "${item.title}" by ${item.author || 'its author'}?\n\nPlugins run code on your server. Install only plugins you trust. It is installed switched off: enable it on the Plugins page.`)) {
    return;
  }
  form.post(`/admin/marketplace/${item.type}/${item.name}/install`, { data: {} });
}

function remove(item) {
  if (!window.confirm(`Remove "${item.title}"? Its folder is deleted from the server.`)) return;
  form.post(`/admin/marketplace/${item.type}/${item.name}/remove`, { data: {} });
}

function refresh() {
  form.post('/admin/marketplace/refresh', { data: {} });
}
</script>
