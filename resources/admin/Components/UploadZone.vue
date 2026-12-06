<template>
  <div class="upload-zone" :class="{ dragging }" @dragenter.prevent="dragging = true" @dragover.prevent="dragging = true"
       @dragleave.self="dragging = false" @drop.prevent="drop">
    <Icon name="upload" />
    <p>
      Drop files here or
      <button type="button" class="link-button" @click="input.click()">choose files</button>
    </p>
    <p class="hint">{{ rules.extensions.join(', ') }} · up to {{ rules.max_size_label }} each</p>
    <input ref="input" type="file" class="visually-hidden" multiple :accept="rules.accept" tabindex="-1" @change="choose">

    <ul v-if="queue.length" class="upload-list" aria-live="polite">
      <li v-for="item in queue" :key="item.key" :class="{ failed: item.error }">
        <span class="upload-name">{{ item.name }}</span>
        <span v-if="item.error" class="error">{{ item.error }}</span>
        <span v-else-if="item.done" class="upload-done">Uploaded</span>
        <progress v-else :value="item.progress" max="1" :aria-label="`Uploading ${item.name}`" />
      </li>
    </ul>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useZiraPage } from '../../../vendor/ziraphp/impulse/resources/js/index.js';
import Icon from './Icon.vue';
import { formatBytes, uploadFile } from '../lib/upload.js';

const props = defineProps({
  // { max_size, max_size_label, accept, extensions } from the server.
  rules: { type: Object, required: true },
});
const emit = defineEmits(['uploaded', 'finished']);

const page = useZiraPage();
const input = ref(null);
const dragging = ref(false);
const queue = ref([]);
let counter = 0;

function choose(event) {
  upload([...event.target.files]);
  event.target.value = '';
}

function drop(event) {
  dragging.value = false;
  upload([...(event.dataTransfer?.files ?? [])]);
}

async function upload(files) {
  if (files.length === 0) return;
  // Finished uploads from an earlier batch make way; failures stay visible.
  queue.value = queue.value.filter((item) => item.error);
  const items = files.map((file) => ({ key: ++counter, name: file.name, file, progress: 0, done: false, error: null }));
  queue.value.push(...items);

  let uploaded = 0;
  // One at a time, so a slow connection is not shared between many files.
  for (const item of items) {
    const current = queue.value.find((q) => q.key === item.key);
    if (item.file.size > props.rules.max_size) {
      current.error = `Larger than ${props.rules.max_size_label} (${formatBytes(item.file.size)}).`;
      continue;
    }
    const result = await uploadFile(item.file, {
      csrf: page.value.props.csrf,
      onProgress: (fraction) => { current.progress = fraction; },
    });
    if (result.error) {
      current.error = result.error;
    } else {
      current.done = true;
      uploaded++;
      emit('uploaded', result.media);
    }
  }
  emit('finished', uploaded);
}
</script>
