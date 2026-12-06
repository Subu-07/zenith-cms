<template>
  <div class="admin" :class="{ 'nav-open': navOpen }">
    <aside class="sidebar">
      <div class="brand">
        <span class="brand-mark" aria-hidden="true">Z</span>
        <span class="brand-name">{{ shared.app?.name ?? 'Zenith CMS' }}</span>
      </div>
      <nav aria-label="Admin">
        <ZiraLink v-for="item in shared.menu" :key="item.key" :href="item.href"
                  class="nav-link" :class="{ active: isActive(item.href) }"
                  :aria-current="isActive(item.href) ? 'page' : undefined" @click="navOpen = false">
          <Icon :name="item.icon" /> {{ item.label }}
        </ZiraLink>
      </nav>
      <div class="sidebar-footer">
        <a href="/" target="_blank" rel="noopener" class="nav-link"><Icon name="external" /> View site</a>
        <span class="version">v{{ shared.app?.version }}</span>
      </div>
    </aside>

    <div class="main">
      <header class="topbar">
        <button type="button" class="icon-button nav-toggle" aria-label="Menu" @click="navOpen = !navOpen">
          <Icon name="menu" />
        </button>
        <h1 class="page-title">{{ title }}</h1>
        <div class="topbar-actions">
          <slot name="actions" />
          <ZiraLink href="/admin/profile" class="user-link">
            <Icon name="user" /> {{ shared.auth?.user?.name }}
          </ZiraLink>
          <button type="button" class="icon-button" title="Sign out" aria-label="Sign out"
                  :disabled="logout.processing" @click="logout.post('/admin/logout')">
            <Icon name="logout" />
          </button>
        </div>
      </header>

      <div v-if="flash" class="flash" :class="`flash-${flash.type}`" role="status">
        <span>{{ flash.message }}</span>
        <button type="button" class="flash-close" aria-label="Dismiss" @click="flash = null">&times;</button>
      </div>

      <main class="content">
        <slot />
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useZiraPage } from '../../../vendor/ziraphp/impulse/resources/js/index.js';
import Icon from '../Components/Icon.vue';
import { useForm } from '../lib/form.js';

defineProps({ title: { type: String, required: true } });

const page = useZiraPage();
const shared = computed(() => page.value.props);
const navOpen = ref(false);
const logout = useForm();

const flash = ref(page.value.props.flash);
let flashTimer;
watch(() => page.value.props.flash, (value) => { flash.value = value; }, { immediate: false });
watch(flash, (value) => {
  clearTimeout(flashTimer);
  if (value?.type === 'success') flashTimer = setTimeout(() => { flash.value = null; }, 5000);
}, { immediate: true });

function isActive(href) {
  const path = new URL(page.value.url, window.location.origin).pathname;
  return href === '/admin' ? path === '/admin' : path === href || path.startsWith(`${href}/`);
}
</script>
