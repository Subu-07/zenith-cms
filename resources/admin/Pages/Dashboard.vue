<template>
  <AdminLayout title="Dashboard">
    <section class="welcome card">
      <h2>Welcome, {{ auth.user.name }}</h2>
      <p class="muted">You are signed in as {{ auth.user.role?.label ?? 'a user' }}.</p>
      <div class="quick-actions">
        <ZiraLink v-if="content.posts" href="/admin/posts/create" class="button button-primary"><Icon name="plus" /> Write a post</ZiraLink>
        <ZiraLink v-if="content.pages" href="/admin/pages/create" class="button"><Icon name="plus" /> New page</ZiraLink>
        <a href="/" target="_blank" rel="noopener" class="button"><Icon name="external" /> View site</a>
      </div>
    </section>

    <div class="grid">
      <section v-if="content.posts" class="card stat">
        <p class="stat-label">Posts</p>
        <p class="stat-value">{{ content.posts.published }}</p>
        <p class="muted">published · {{ content.posts.drafts }} draft{{ content.posts.drafts === 1 ? '' : 's' }}</p>
        <ZiraLink href="/admin/posts">Manage posts</ZiraLink>
      </section>

      <section v-if="content.pages" class="card stat">
        <p class="stat-label">Pages</p>
        <p class="stat-value">{{ content.pages.published }}</p>
        <p class="muted">published · {{ content.pages.drafts }} draft{{ content.pages.drafts === 1 ? '' : 's' }}</p>
        <ZiraLink href="/admin/pages">Manage pages</ZiraLink>
      </section>

      <section v-if="stats" class="card stat">
        <p class="stat-label">Users</p>
        <p class="stat-value">{{ stats.users }}</p>
        <p class="muted">{{ stats.active_users }} active</p>
        <ZiraLink href="/admin/users">Manage users</ZiraLink>
      </section>

      <section class="card">
        <h3>Your drafts</h3>
        <ul v-if="drafts.length" class="plain-list">
          <li v-for="draft in drafts" :key="draft.id">
            <ZiraLink :href="`/admin/${draft.section}/${draft.id}/edit`">{{ draft.title }}</ZiraLink>
            <span class="hint"> · {{ formatDate(draft.updated_at) }}</span>
          </li>
        </ul>
        <p v-else class="muted">No drafts. Everything you wrote is published.</p>
      </section>

      <section class="card">
        <h3>System</h3>
        <dl class="details">
          <dt>Zenith</dt><dd>{{ app.version }}</dd>
          <dt>PHP</dt><dd>{{ system.php }}</dd>
          <dt>Database</dt><dd>{{ system.database }}</dd>
        </dl>
      </section>
    </div>
  </AdminLayout>
</template>

<script setup>
import AdminLayout from '../Layouts/AdminLayout.vue';
import Icon from '../Components/Icon.vue';
import { formatDate } from '../lib/dates.js';

defineOptions({ inheritAttrs: false });
defineProps({ app: Object, auth: Object, content: Object, drafts: Array, stats: Object, system: Object });
</script>
