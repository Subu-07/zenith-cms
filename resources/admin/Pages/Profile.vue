<template>
  <AdminLayout title="Your profile">
    <form class="card form" novalidate @submit.prevent="submit">
      <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

      <FormField id="name" label="Name" :error="form.errors.name" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.name" type="text" maxlength="100" autocomplete="name" :aria-describedby="describedby">
        </template>
      </FormField>

      <FormField id="email" label="Email address" :error="form.errors.email" required>
        <template #default="{ id, describedby }">
          <input :id="id" v-model="form.data.email" type="email" autocomplete="email" :aria-describedby="describedby">
        </template>
      </FormField>

      <fieldset class="fieldset">
        <legend>Change password</legend>
        <FormField id="password" label="New password" :error="form.errors.password" hint="Leave empty to keep your current password.">
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.password" type="password" autocomplete="new-password" :aria-describedby="describedby">
          </template>
        </FormField>
        <FormField v-if="form.data.password" id="current_password" label="Current password" :error="form.errors.current_password" required>
          <template #default="{ id, describedby }">
            <input :id="id" v-model="form.data.current_password" type="password" autocomplete="current-password" :aria-describedby="describedby">
          </template>
        </FormField>
      </fieldset>

      <p class="muted">Role: {{ user.role?.label ?? '—' }}</p>

      <div class="form-actions">
        <button type="submit" class="button button-primary" :disabled="form.processing">Save profile</button>
      </div>
    </form>

    <section class="card form token-section" aria-labelledby="tokens-heading">
      <h2 id="tokens-heading">API tokens</h2>
      <p class="muted">
        A token lets another site or app read the content API at <code>/api/v1</code> as you,
        including drafts you may edit. Send it as <code>Authorization: Bearer &lt;token&gt;</code>.
      </p>

      <div v-if="newToken" class="alert alert-success new-token" role="status">
        <p><strong>Copy your new token now.</strong> It is not shown again.</p>
        <div class="new-token-row">
          <input :value="newToken" type="text" readonly aria-label="New API token" @focus="$event.target.select()">
          <button type="button" class="button button-small" @click="copy">{{ copied ? 'Copied' : 'Copy' }}</button>
        </div>
      </div>

      <form class="token-form" novalidate @submit.prevent="createToken">
        <p v-if="tokenForm.message" class="alert alert-error" role="alert">{{ tokenForm.message }}</p>
        <FormField id="token_name" label="Token name" :error="tokenForm.errors.name" hint="Where it is used, such as “Marketing site”.">
          <template #default="{ id, describedby }">
            <input :id="id" v-model="tokenForm.data.name" type="text" maxlength="100" :aria-describedby="describedby">
          </template>
        </FormField>
        <div class="form-actions">
          <button type="submit" class="button" :disabled="tokenForm.processing || tokens.length >= maxTokens">Create token</button>
        </div>
      </form>

      <p v-if="revoke.message" class="alert alert-error" role="alert">{{ revoke.message }}</p>
      <table v-if="tokens.length" class="table">
        <thead><tr><th>Name</th><th>Starts with</th><th>Last used</th><th>Created</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
          <tr v-for="token in tokens" :key="token.id">
            <td>{{ token.name }}</td>
            <td class="muted-cell"><code>{{ token.prefix }}…</code></td>
            <td>{{ token.last_used_at ? formatDate(token.last_used_at) : 'Never' }}</td>
            <td>{{ formatDate(token.created_at, false) }}</td>
            <td class="actions">
              <button type="button" class="button button-small button-danger" :disabled="revoke.processing" @click="revokeToken(token)">Revoke</button>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-else class="muted">You have no tokens.</p>
    </section>
  </AdminLayout>
</template>

<script setup>
import { ref } from 'vue';
import AdminLayout from '../Layouts/AdminLayout.vue';
import FormField from '../Components/FormField.vue';
import { useForm } from '../lib/form.js';
import { formatDate } from '../lib/dates.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  user: Object,
  tokens: { type: Array, default: () => [] },
  newToken: { type: String, default: null },
  maxTokens: { type: Number, default: 20 },
});

const form = useForm({ name: props.user.name, email: props.user.email, password: '', current_password: '' });
const tokenForm = useForm({ name: '' });
const revoke = useForm({});
const copied = ref(false);

function submit() {
  form.post('/admin/profile', {
    onSuccess: () => { form.data.password = ''; form.data.current_password = ''; },
  });
}

function createToken() {
  tokenForm.post('/admin/profile/tokens', { onSuccess: () => { tokenForm.data.name = ''; } });
}

function revokeToken(token) {
  if (window.confirm(`Revoke “${token.name}”? Apps that use it stop working.`)) {
    revoke.post(`/admin/profile/tokens/${token.id}/revoke`, { data: {} });
  }
}

async function copy() {
  try {
    await navigator.clipboard.writeText(props.newToken);
    copied.value = true;
  } catch {
    copied.value = false;
  }
}
</script>
