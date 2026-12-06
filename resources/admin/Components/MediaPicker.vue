<template>
  <dialog ref="dialog" class="media-dialog media-picker" aria-labelledby="picker-title" @close="onClose">
    <header class="dialog-header">
      <h2 id="picker-title">{{ title }}</h2>
      <button type="button" class="icon-button" aria-label="Close" @click="dialog.close()"><Icon name="close" /></button>
    </header>

    <form class="toolbar picker-search" role="search" @submit.prevent="load(1)">
      <label class="visually-hidden" for="picker-search">Search media</label>
      <input id="picker-search" v-model="query" type="search" placeholder="Search by name or alt text">
      <button type="submit" class="button">Search</button>
    </form>

    <UploadZone v-if="rules" :rules="rules" @uploaded="uploaded" />

    <p v-if="error" class="alert alert-error" role="alert">{{ error }}</p>
    <div class="picker-body">
      <div v-if="items.length" class="media-grid">
        <MediaTile v-for="item in items" :key="item.id" :media="item" :selected="chosen?.id === item.id"
                   @pick="chosen = item; alt = item.alt" @dblclick="chosen = item; alt = item.alt; confirm()" />
      </div>
      <p v-else-if="!loading" class="empty">{{ query ? 'Nothing matches.' : 'No files yet. Upload one above.' }}</p>
      <div v-if="page < lastPage" class="load-more">
        <button type="button" class="button" :disabled="loading" @click="load(page + 1)">Load more</button>
      </div>
    </div>

    <footer class="dialog-footer">
      <div v-if="chosen?.kind === 'image' && withAlt" class="picker-alt">
        <label class="field-label" for="picker-alt">Alt text</label>
        <input id="picker-alt" v-model="alt" type="text" maxlength="255" placeholder="Describe the image">
      </div>
      <span v-else-if="chosen" class="hint">{{ chosen.name }}</span>
      <span v-else class="hint">Choose a file, or upload one.</span>
      <div class="dialog-actions">
        <button v-if="allowUrl" type="button" class="button" @click="useUrl">Use an address instead</button>
        <button type="button" class="button" @click="dialog.close()">Cancel</button>
        <button type="button" class="button button-primary" :disabled="!chosen" @click="confirm">{{ confirmLabel }}</button>
      </div>
    </footer>
  </dialog>
</template>

<script setup>
import { ref } from 'vue';
import Icon from './Icon.vue';
import MediaTile from './MediaTile.vue';
import UploadZone from './UploadZone.vue';
import { getJson } from '../lib/upload.js';

const props = defineProps({
  // "image" lists only images; "all" lists every file.
  kind: { type: String, default: 'image' },
  title: { type: String, default: 'Choose an image' },
  confirmLabel: { type: String, default: 'Insert' },
  // Ask for alt text (for images placed in content).
  withAlt: { type: Boolean, default: true },
  allowUrl: { type: Boolean, default: false },
});
const emit = defineEmits(['select', 'url']);

const dialog = ref(null);
const items = ref([]);
const rules = ref(null);
const query = ref('');
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const error = ref(null);
const chosen = ref(null);
const alt = ref('');

async function load(target) {
  loading.value = true;
  error.value = null;
  try {
    const params = new URLSearchParams({ type: props.kind, q: query.value.trim(), page: String(target) });
    const data = await getJson(`/admin/media/library?${params}`);
    items.value = target === 1 ? data.items : [...items.value, ...data.items];
    page.value = data.pagination.page;
    lastPage.value = data.pagination.last_page;
    rules.value = data.upload;
  } catch {
    error.value = 'The media library could not be loaded. Try again.';
  } finally {
    loading.value = false;
  }
}

function open() {
  chosen.value = null;
  alt.value = '';
  dialog.value.showModal();
  load(1);
}

function uploaded(media) {
  if (props.kind !== 'all' && media.kind !== props.kind) return;
  items.value = [media, ...items.value.filter((item) => item.id !== media.id)];
  chosen.value = media;
  alt.value = media.alt;
}

function confirm() {
  if (!chosen.value) return;
  emit('select', { ...chosen.value, alt: alt.value.trim() });
  dialog.value.close();
}

function useUrl() {
  dialog.value.close();
  emit('url');
}

function onClose() {
  error.value = null;
}

defineExpose({ open });
</script>
