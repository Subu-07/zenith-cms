<template>
  <AdminLayout title="Dashboard">
    <section class="welcome card">
      <h2>Welcome, {{ auth.user.name }}</h2>
      <p class="muted">You are signed in as {{ auth.user.role?.label ?? 'a user' }}.</p>
    </section>

    <div class="grid">
      <section v-if="stats" class="card stat">
        <p class="stat-label">Users</p>
        <p class="stat-value">{{ stats.users }}</p>
        <p class="muted">{{ stats.active_users }} active</p>
        <ZiraLink href="/admin/users">Manage users</ZiraLink>
      </section>

      <section class="card">
        <h3>Coming next</h3>
        <ul class="checklist">
          <li>Posts and pages with drafts, revisions and SEO fields</li>
          <li>Media library with image thumbnails</li>
          <li>Themes and plugins</li>
          <li>Content API</li>
        </ul>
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

defineOptions({ inheritAttrs: false });
defineProps({ app: Object, auth: Object, stats: Object, system: Object });
</script>
