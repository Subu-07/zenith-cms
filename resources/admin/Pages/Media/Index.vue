<template>
  <AdminLayout title="Media">
    <div class="filters">
      <nav class="tabs" aria-label="Filter by type">
        <ZiraLink v-for="tab in tabs" :key="tab.key" :href="url({ type: tab.key, page: 1 })"
                  class="tab" :class="{ active: kind === tab.key }" :aria-current="kind === tab.key ? 'page' : undefined">
          {{ tab.label }} <span class="count">{{ counts[tab.key] }}</span>
        </ZiraLink>
      </nav>
      <form class="toolbar" role="search" @submit.prevent="visit(url({ q: query.trim(), page: 1 }))">
        <label class="visually-hidden" for="media-search">Search media</label>
        <input id="media-search" v-model="query" type="search" placeholder="Search by name or alt text">
        <button type="submit" class="button">Search</button>
      </form>
    </div>

    <UploadZone :rules="upload" @finished="refresh" />

    <div v-if="items.length" class="media-grid">
      <MediaTile v-for="item in items" :key="item.id" :media="item" :selected="selected?.id === item.id" @pick="open" />
    </div>
    <p v-else class="card empty">{{ search || kind !== 'all' ? 'Nothing matches.' : 'No files yet. Upload your first one above.' }}</p>

    <nav v-if="pagination.last_page > 1" class="pagination" aria-label="Pages">
      <ZiraLink v-if="pagination.page > 1" :href="url({ page: pagination.page - 1 })" class="button button-small">Previous</ZiraLink>
      <span>Page {{ pagination.page }} of {{ pagination.last_page }} · {{ pagination.total }} files</span>
      <ZiraLink v-if="pagination.page < pagination.last_page" :href="url({ page: pagination.page + 1 })" class="button button-small">Next</ZiraLink>
    </nav>

    <dialog ref="dialog" class="media-dialog" aria-labelledby="media-dialog-title" @close="selected = null">
      <template v-if="selected">
        <header class="dialog-header">
          <h2 id="media-dialog-title">{{ selected.name }}</h2>
          <button type="button" class="icon-button" aria-label="Close" @click="dialog.close()"><Icon name="close" /></button>
        </header>

        <div class="media-details">
          <div class="media-preview">
            <img v-if="selected.kind === 'image'" :src="selected.sizes.medium?.url ?? selected.url" :alt="selected.alt">
            <video v-else-if="selected.kind === 'video'" :src="selected.url" controls preload="metadata" />
            <audio v-else-if="selected.kind === 'audio'" :src="selected.url" controls preload="metadata" />
            <a v-else :href="selected.url" target="_blank" rel="noopener" class="media-file large">
              <Icon name="file" /><span class="media-ext">{{ selected.extension }}</span>
            </a>
          </div>

          <div class="media-info">
            <dl class="details">
              <dt>Type</dt><dd>{{ selected.mime_type }}</dd>
              <dt>Size</dt><dd>{{ formatBytes(selected.size) }}</dd>
              <template v-if="selected.width"><dt>Dimensions</dt><dd>{{ selected.width }} × {{ selected.height }} pixels</dd></template>
              <dt>Uploaded</dt><dd>{{ formatDate(selected.created_at) }}{{ selected.uploaded_by ? ` by ${selected.uploaded_by}` : '' }}</dd>
              <dt>Used in</dt>
              <dd>{{ usage === null ? '…' : usage === 0 ? 'Not used in any post or page' : `${usage} ${usage === 1 ? 'post or page' : 'posts and pages'}` }}</dd>
            </dl>

            <div class="field">
              <label class="field-label" for="media-url">File address</label>
              <div class="copy-row">
                <input id="media-url" :value="absolute(selected.url)" type="text" readonly @focus="$event.target.select()">
                <button type="button" class="button" @click="copy(selected.url)"><Icon name="copy" /> {{ copied ? 'Copied' : 'Copy' }}</button>
              </div>
              <p v-if="Object.keys(selected.sizes).length" class="hint">
                Smaller copies:
                <a v-for="(size, name) in selected.sizes" :key="name" :href="size.url" target="_blank" rel="noopener" class="size-link">{{ name }} ({{ size.width }}×{{ size.height }})</a>
              </p>
            </div>

            <form v-if="selected.can_change" class="form" novalidate @submit.prevent="saveAlt">
              <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>
              <FormField v-if="selected.kind === 'image'" id="media-alt" label="Alt text" :error="form.errors.alt"
                         hint="Describes the image for people who cannot see it. Used when the image is inserted.">
                <template #default="{ id, describedby }">
                  <textarea :id="id" v-model="form.data.alt" rows="2" maxlength="255" :aria-describedby="describedby" />
                </template>
              </FormField>
              <div class="form-actions">
                <button v-if="selected.kind === 'image'" type="submit" class="button button-primary" :disabled="form.processing">Save</button>
                <a :href="selected.url" target="_blank" rel="noopener" class="button"><Icon name="external" /> Open</a>
                <button type="button" class="button button-danger" :disabled="remove.processing" @click="destroy">
                  <Icon name="trash" /> Delete
                </button>
              </div>
            </form>
            <p v-else class="hint">Only the person who uploaded this file, or an editor, can change it.</p>
          </div>
        </div>
      </template>
    </dialog>
  </AdminLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useZiraVisit } from '../../../../vendor/ziraphp/impulse/resources/js/index.js';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import FormField from '../../Components/FormField.vue';
import Icon from '../../Components/Icon.vue';
import MediaTile from '../../Components/MediaTile.vue';
import UploadZone from '../../Components/UploadZone.vue';
import { useForm } from '../../lib/form.js';
import { formatDate } from '../../lib/dates.js';
import { formatBytes, getJson } from '../../lib/upload.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  items: Array, counts: Object, kind: String, search: String, pagination: Object, upload: Object,
});

const visit = useZiraVisit();
const query = ref(props.search ?? '');
const dialog = ref(null);
const selected = ref(null);
const usage = ref(null);
const copied = ref(false);
const form = useForm({ alt: '' });
const remove = useForm({});

const tabs = computed(() => [
  { key: 'all', label: 'All' },
  { key: 'image', label: 'Images' },
  { key: 'document', label: 'Documents' },
  ...(props.counts.audio ? [{ key: 'audio', label: 'Audio' }] : []),
  ...(props.counts.video ? [{ key: 'video', label: 'Video' }] : []),
]);

function url(changes) {
  const params = new URLSearchParams({ type: props.kind, q: props.search, page: String(props.pagination.page) });
  for (const [key, value] of Object.entries(changes)) params.set(key, String(value));
  for (const [key, value] of [...params]) {
    if (value === '' || (key === 'type' && value === 'all') || (key === 'page' && value === '1')) params.delete(key);
  }
  const search = params.toString();
  return search ? `/admin/media?${search}` : '/admin/media';
}

const here = () => window.location.pathname + window.location.search;

function refresh(uploaded) {
  if (uploaded > 0) visit(url({ page: 1 }), { preserveScroll: true });
}

async function open(item) {
  selected.value = item;
  usage.value = null;
  copied.value = false;
  form.data.alt = item.alt;
  form.errors = {};
  form.message = null;
  dialog.value.showModal();
  try {
    const { media } = await getJson(`/admin/media/${item.id}`);
    if (selected.value?.id === media.id) {
      selected.value = media;
      usage.value = media.usage;
    }
  } catch {
    usage.value = null;
  }
}

const absolute = (path) => new URL(path, window.location.origin).href;

async function copy(path) {
  try {
    await navigator.clipboard.writeText(absolute(path));
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    document.getElementById('media-url')?.select();
  }
}

function saveAlt() {
  form.post(`/admin/media/${selected.value.id}`, {
    data: { alt: form.data.alt, back: here() },
    onSuccess: () => dialog.value.close(),
  });
}

function destroy() {
  const item = selected.value;
  const where = usage.value ? ` It is used in ${usage.value} ${usage.value === 1 ? 'post or page, which will show a broken link' : 'posts and pages, which will show broken links'}.` : '';
  if (!window.confirm(`Delete “${item.name}”?${where} This cannot be undone.`)) return;
  remove.post(`/admin/media/${item.id}/delete`, {
    data: { back: here() },
    onSuccess: () => dialog.value.close(),
  });
}
</script>
