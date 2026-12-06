<template>
  <div class="field" :class="{ 'has-error': error }">
    <label :for="id">{{ label }}<span v-if="required" class="required" aria-hidden="true"> *</span></label>
    <slot :id="id" :describedby="error ? `${id}-error` : (hint ? `${id}-hint` : undefined)" />
    <p v-if="hint && !error" :id="`${id}-hint`" class="hint">{{ hint }}</p>
    <p v-if="error" :id="`${id}-error`" class="error" role="alert">{{ error }}</p>
  </div>
</template>

<script setup>
defineProps({
  id: { type: String, required: true },
  label: { type: String, required: true },
  error: { type: String, default: null },
  hint: { type: String, default: null },
  required: { type: Boolean, default: false },
});
</script>
