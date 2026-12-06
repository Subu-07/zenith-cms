<template>
  <AdminLayout :title="labels.plural">
    <template #actions>
      <ZiraLink v-if="can_create" :href="`/admin/${section}/create`" class="button button-primary">
        <Icon name="plus" /> New {{ labels.singular.toLowerCase() }}
      </ZiraLink>
    </template>

    <div class="filters">
      <nav class="tabs" aria-label="Filter by state">
        <ZiraLink v-for="tab in tabs" :key="tab.key" :href="url({ state: tab.key, page: 1 })"
                  class="tab" :class="{ active: state === tab.key }" :aria-current="state === tab.key ? 'page' : undefined">
          {{ tab.label }} <span class="count">{{ counts[tab.key] }}</span>
        </ZiraLink>
      </nav>
      <form class="toolbar" role="search" @submit.prevent="visit(url({ q: query.trim(), page: 1 }))">
        <label class="visually-hidden" for="content-search">Search {{ labels.plural.toLowerCase() }}</label>
        <input id="content-search" v-model="query" type="search" :placeholder="`Search ${labels.plural.toLowerCase()}`">
        <button type="submit" class="button">Search</button>
      </form>
    </div>

    <div class="card table-card">
      <table class="table">
        <thead>
          <tr>
            <th>Title</th>
            <th v-if="type === 'post'">Categories</th>
            <th>Author</th>
            <th>Status</th>
            <th>Date</th>
            <th><span class="visually-hidden">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in items" :key="item.id">
            <td class="title-cell">
              <ZiraLink v-if="item.can_edit" :href="`/admin/${section}/${item.id}/edit`">{{ item.title }}</ZiraLink>
              <span v-else>{{ item.title }}</span>
            </td>
            <td v-if="type === 'post'" class="muted-cell">{{ item.categories.join(', ') || '—' }}</td>
            <td>{{ item.author ?? '—' }}</td>
            <td><span class="badge" :class="`badge-${item.state}`">{{ item.state }}</span></td>
            <td class="muted-cell">{{ dateLabel(item) }}</td>
            <td class="actions">
              <div class="row-actions">
                <a v-if="item.state === 'published'" :href="item.url" target="_blank" rel="noopener" class="button button-small">View</a>
                <a v-else-if="item.can_edit" :href="`/admin/${section}/${item.id}/preview`" target="_blank" rel="noopener" class="button button-small">Preview</a>
              </div>
            </td>
          </tr>
          <tr v-if="items.length === 0">
            <td :colspan="type === 'post' ? 6 : 5" class="empty">
              {{ search || state !== 'all' ? 'Nothing matches.' : `No ${labels.plural.toLowerCase()} yet.` }}
              <ZiraLink v-if="can_create && !search && state === 'all'" :href="`/admin/${section}/create`">Create the first one</ZiraLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <nav v-if="pagination.last_page > 1" class="pagination" aria-label="Pages">
      <ZiraLink v-if="pagination.page > 1" :href="url({ page: pagination.page - 1 })" class="button button-small">Previous</ZiraLink>
      <span>Page {{ pagination.page }} of {{ pagination.last_page }} · {{ pagination.total }} total</span>
      <ZiraLink v-if="pagination.page < pagination.last_page" :href="url({ page: pagination.page + 1 })" class="button button-small">Next</ZiraLink>
    </nav>
  </AdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useZiraVisit } from '../../../../vendor/ziraphp/impulse/resources/js/index.js';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import Icon from '../../Components/Icon.vue';
import { formatDate } from '../../lib/dates.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  section: String, type: String, items: Array, counts: Object, state: String,
  search: String, pagination: Object, can_create: Boolean,
});

const visit = useZiraVisit();
const query = ref(props.search ?? '');
const labels = computed(() => (props.type === 'page' ? { singular: 'Page', plural: 'Pages' } : { singular: 'Post', plural: 'Posts' }));
const tabs = [
  { key: 'all', label: 'All' },
  { key: 'published', label: 'Published' },
  { key: 'scheduled', label: 'Scheduled' },
  { key: 'draft', label: 'Drafts' },
];

function url(changes) {
  const next = { state: props.state, q: props.search, page: props.pagination.page, ...changes };
  const params = new URLSearchParams();
  if (next.state && next.state !== 'all') params.set('state', next.state);
  if (next.q) params.set('q', next.q);
  if (next.page > 1) params.set('page', String(next.page));
  const qs = params.toString();
  return `/admin/${props.section}${qs ? `?${qs}` : ''}`;
}

function dateLabel(item) {
  if (item.state === 'draft') return `Edited ${formatDate(item.updated_at)}`;
  if (item.state === 'scheduled') return `Goes live ${formatDate(item.published_at)}`;
  return formatDate(item.published_at);
}
</script>
