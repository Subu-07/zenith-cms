<template>
  <div class="market">
    <div class="market-bar">
      <div class="market-tabs" role="tablist">
        <button v-for="tab in tabs" :key="tab.key" type="button" role="tab" :aria-selected="type === tab.key"
                :class="{ active: type === tab.key }" @click="type = tab.key">
          {{ tab.label }} <span>{{ tab.count }}</span>
        </button>
      </div>
      <input v-model="search" type="search" placeholder="Search themes and plugins" aria-label="Search the marketplace">
    </div>

    <p v-if="state === 'loading'" class="market-note">Loading the marketplace…</p>
    <p v-else-if="state === 'error'" class="market-note">
      The marketplace list could not be loaded. See it on
      <a :href="REPO">GitHub</a>.
    </p>
    <p v-else-if="shown.length === 0" class="market-note">Nothing matches your search.</p>

    <div class="market-grid">
      <article v-for="item in shown" :key="`${item.type}/${item.name}`" class="market-card">
        <img v-if="item.screenshot" :src="item.screenshot" alt="" loading="lazy" referrerpolicy="no-referrer">
        <p class="market-type">{{ item.type === 'theme' ? 'Theme' : 'Plugin' }}</p>
        <h3>{{ item.title }}</h3>
        <p class="market-meta">{{ [`v${item.version}`, item.author && `by ${item.author}`, item.license].filter(Boolean).join(' · ') }}</p>
        <p class="market-description">{{ item.description }}</p>
        <p v-if="item.tags?.length" class="market-tags"><span v-for="tag in item.tags" :key="tag">{{ tag }}</span></p>
        <p class="market-links">
          <a v-if="item.homepage" :href="item.homepage" target="_blank" rel="noopener noreferrer">Details</a>
          <a :href="item.download" rel="nofollow">Download zip</a>
          <span class="market-meta">Zenith {{ item.zenith }}+</span>
        </p>
      </article>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';

const REGISTRY = 'https://subu-07.github.io/zenith-marketplace/registry.json';
const REPO = 'https://github.com/Subu-07/zenith-marketplace';

const items = ref([]);
const state = ref('loading');
const search = ref('');
const type = ref('all');

// Loaded in the browser, so the page always shows the current list.
onMounted(async () => {
  try {
    const response = await fetch(REGISTRY, { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    const data = await response.json();
    items.value = (Array.isArray(data.items) ? data.items : [])
      .filter((item) => item && typeof item.title === 'string' && ['theme', 'plugin'].includes(item.type))
      .sort((a, b) => a.title.localeCompare(b.title));
    state.value = 'ready';
  } catch {
    state.value = 'error';
  }
});

const tabs = computed(() => [
  { key: 'all', label: 'All', count: items.value.length },
  { key: 'theme', label: 'Themes', count: items.value.filter((item) => item.type === 'theme').length },
  { key: 'plugin', label: 'Plugins', count: items.value.filter((item) => item.type === 'plugin').length },
]);

const shown = computed(() => {
  const words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
  return items.value.filter((item) => {
    if (type.value !== 'all' && item.type !== type.value) return false;
    const text = [item.title, item.name, item.description, item.author, ...(item.tags ?? [])].join(' ').toLowerCase();
    return words.every((word) => text.includes(word));
  });
});
</script>

<style scoped>
.market { margin: 24px 0 8px; }
.market-bar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.market-tabs { display: flex; gap: 4px; }
.market-tabs button { padding: 4px 12px; border: 1px solid var(--vp-c-divider); border-radius: 999px; font-size: 14px; color: var(--vp-c-text-2); }
.market-tabs button.active { border-color: var(--vp-c-brand-1); color: var(--vp-c-brand-1); }
.market-tabs span { margin-left: 4px; opacity: .7; }
.market-bar input { min-width: 220px; padding: 6px 12px; border: 1px solid var(--vp-c-divider); border-radius: 8px; background: var(--vp-c-bg-soft); font-size: 14px; }
.market-note { color: var(--vp-c-text-2); }
.market-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; }
.market-card { display: flex; flex-direction: column; padding: 16px 18px; border: 1px solid var(--vp-c-divider); border-radius: 12px; background: var(--vp-c-bg-soft); }
.market-card img { width: calc(100% + 36px); margin: -16px -18px 12px; aspect-ratio: 16 / 10; object-fit: cover; border-radius: 12px 12px 0 0; }
.market-card h3 { margin: 0; padding: 0; border: 0; font-size: 18px; }
.market-card p { margin: 6px 0 0; line-height: 1.5; }
.market-type { font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--vp-c-brand-1); }
.market-meta { font-size: 13px; color: var(--vp-c-text-2); }
.market-description { flex: 1; font-size: 14px; }
.market-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.market-tags span { padding: 0 8px; border-radius: 999px; background: var(--vp-c-default-soft); font-size: 12px; color: var(--vp-c-text-2); }
.market-links { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; font-size: 14px; }
</style>
