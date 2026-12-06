<template>
  <button type="button" class="media-tile" :class="{ selected }" :aria-pressed="selected" @click="$emit('pick', media)">
    <img v-if="media.thumb" :src="media.thumb" :alt="media.alt" loading="lazy">
    <span v-else class="media-file">
      <Icon name="file" />
      <span class="media-ext">{{ media.extension }}</span>
    </span>
    <span class="media-name">{{ media.name }}</span>
  </button>
</template>

<script setup>
import Icon from './Icon.vue';

defineProps({
  media: { type: Object, required: true },
  selected: { type: Boolean, default: false },
});
defineEmits(['pick']);
</script>
