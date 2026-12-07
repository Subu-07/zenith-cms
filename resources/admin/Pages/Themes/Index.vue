<template>
  <AdminLayout title="Themes">
    <template #actions>
      <a href="/" target="_blank" rel="noopener" class="button"><Icon name="external" /> View site</a>
    </template>

    <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

    <div class="theme-grid">
      <article v-for="theme in themes" :key="theme.name" class="card theme-card" :class="{ active: theme.active }">
        <img v-if="theme.screenshot" :src="theme.screenshot" alt="" class="theme-shot">
        <div v-else class="theme-shot theme-placeholder" :class="`theme-placeholder-${theme.name}`" aria-hidden="true">
          <span class="ph-bar" /><span class="ph-title" /><span class="ph-line" /><span class="ph-line short" />
        </div>

        <div class="theme-body">
          <h3>
            {{ theme.title }}
            <span v-if="theme.active" class="badge badge-published">Active</span>
          </h3>
          <p class="hint">
            {{ [theme.version && `Version ${theme.version}`, theme.author && `by ${theme.author}`].filter(Boolean).join(' ') }}
          </p>
          <p v-if="theme.description">{{ theme.description }}</p>
          <p v-if="theme.parent" class="hint">Builds on {{ theme.parent }}.</p>
          <p v-for="error in theme.errors" :key="error" class="error">{{ error }}</p>
        </div>

        <div class="theme-actions">
          <button v-if="!theme.active" type="button" class="button button-primary" :disabled="form.processing || theme.errors.length > 0"
                  @click="activate(theme)">
            Activate
          </button>
          <span v-else class="hint">Your site uses this theme.</span>
        </div>
      </article>
    </div>

    <p class="hint install-hint">
      Find themes in the <a href="/admin/marketplace">Marketplace</a>, or copy a theme's folder into <code>themes/</code>. A theme has a <code>theme.json</code>,
      Twig templates in <code>templates/</code> and files such as CSS in <code>assets/</code>.
    </p>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../../Layouts/AdminLayout.vue';
import Icon from '../../Components/Icon.vue';
import { useForm } from '../../lib/form.js';

defineOptions({ inheritAttrs: false });
defineProps({ themes: Array });

const form = useForm({});

function activate(theme) {
  form.post(`/admin/themes/${theme.name}/activate`, { data: {} });
}
</script>
