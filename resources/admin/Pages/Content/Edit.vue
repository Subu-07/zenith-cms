<template>
  <AdminLayout :title="post ? `Edit ${labels.singular.toLowerCase()}` : `New ${labels.singular.toLowerCase()}`">
    <template #actions>
      <ZiraLink :href="`/admin/${section}`" class="button">All {{ labels.plural.toLowerCase() }}</ZiraLink>
    </template>

    <form class="editor-layout" novalidate @submit.prevent="save()">
      <div class="editor-main">
        <p v-if="form.message" class="alert alert-error" role="alert">{{ form.message }}</p>

        <div class="field" :class="{ 'has-error': form.errors.title }">
          <label for="title" class="visually-hidden">Title</label>
          <input id="title" v-model="form.data.title" class="title-input" type="text" maxlength="200"
                 placeholder="Title" :aria-invalid="!!form.errors.title" @input="autoSlug">
          <p v-if="form.errors.title" class="error" role="alert">{{ form.errors.title }}</p>
        </div>

        <FormField id="slug" label="Address" :error="form.errors.slug" hint="Lowercase letters, digits and hyphens.">
          <template #default="{ id, describedby }">
            <div class="slug-field">
              <span class="slug-prefix">{{ type === 'page' ? '/' : '/blog/' }}</span>
              <input :id="id" v-model="form.data.slug" type="text" maxlength="200" :aria-describedby="describedby"
                     @input="slugTouched = true">
            </div>
          </template>
        </FormField>

        <div class="field">
          <span class="field-label" id="body-label">Content</span>
          <RichEditor v-model="form.data.body" label="Content" />
        </div>

        <FormField id="excerpt" label="Excerpt" :error="form.errors.excerpt"
                   hint="Shown in post lists and search results. Leave empty to use the start of the content.">
          <template #default="{ id, describedby }">
            <textarea :id="id" v-model="form.data.excerpt" rows="3" maxlength="1000" :aria-describedby="describedby" />
          </template>
        </FormField>

        <section class="card seo-box" aria-labelledby="seo-heading">
          <h3 id="seo-heading">Search engines and sharing</h3>
          <FormField id="seo_title" label="SEO title" :error="form.errors.seo_title" :hint="`${form.data.seo_title.length}/60 recommended. Defaults to the title.`">
            <template #default="{ id, describedby }">
              <input :id="id" v-model="form.data.seo_title" type="text" maxlength="200" :placeholder="form.data.title" :aria-describedby="describedby">
            </template>
          </FormField>
          <FormField id="seo_description" label="Meta description" :error="form.errors.seo_description" :hint="`${form.data.seo_description.length}/160 recommended. Defaults to the excerpt.`">
            <template #default="{ id, describedby }">
              <textarea :id="id" v-model="form.data.seo_description" rows="2" maxlength="300" :aria-describedby="describedby" />
            </template>
          </FormField>
        </section>
      </div>

      <aside class="editor-side">
        <section class="card side-box" aria-labelledby="publish-heading">
          <h3 id="publish-heading">Publish</h3>
          <p v-if="post" class="muted">Currently: <span class="badge" :class="`badge-${post.state}`">{{ post.state }}</span></p>

          <FormField id="status" label="Status" :error="form.errors.status">
            <template #default="{ id, describedby }">
              <select :id="id" v-model="form.data.status" :disabled="!can_publish" :aria-describedby="describedby">
                <option value="draft">Draft</option>
                <option value="published">Published</option>
              </select>
            </template>
          </FormField>
          <p v-if="!can_publish" class="hint">An editor will publish this for you.</p>

          <FormField v-if="form.data.status === 'published'" id="published_at" label="Publish date" :error="form.errors.published_at"
                     hint="A future date schedules it. Empty means now.">
            <template #default="{ id, describedby }">
              <input :id="id" v-model="publishedAt" type="datetime-local" :aria-describedby="describedby">
            </template>
          </FormField>

          <div class="side-actions">
            <button type="submit" class="button button-primary" :disabled="form.processing">
              {{ form.processing ? 'Saving…' : saveLabel }}
            </button>
            <a v-if="post" :href="`/admin/${section}/${post.id}/preview`" target="_blank" rel="noopener" class="button"><Icon name="eye" /> Preview</a>
          </div>
          <a v-if="post && post.state === 'published'" :href="post.url" target="_blank" rel="noopener" class="side-link">View on site</a>
          <button v-if="post && can_delete" type="button" class="link-danger" :disabled="remove.processing" @click="destroy">
            Delete {{ labels.singular.toLowerCase() }}
          </button>
        </section>

        <section v-if="type === 'post'" class="card side-box" aria-labelledby="categories-heading">
          <h3 id="categories-heading">Categories</h3>
          <div v-if="categories.length" class="checkbox-list">
            <label v-for="category in categories" :key="category.id" class="checkbox">
              <input v-model="form.data.categories" type="checkbox" :value="category.id"> {{ category.name }}
            </label>
          </div>
          <p v-else class="hint">No categories yet. <ZiraLink v-if="canManageTaxonomy" href="/admin/taxonomy">Add some</ZiraLink></p>
        </section>

        <section v-if="type === 'post'" class="card side-box" aria-labelledby="tags-heading">
          <h3 id="tags-heading">Tags</h3>
          <label for="tags" class="visually-hidden">Tags</label>
          <input id="tags" v-model="tagsText" type="text" placeholder="news, release, php">
          <p class="hint">Separate tags with commas. New tags are created for you.</p>
        </section>

        <section class="card side-box" aria-labelledby="image-heading">
          <h3 id="image-heading">Featured image</h3>
          <FormField id="featured_image" label="Image address" :error="form.errors.featured_image" hint="Choose from the library, or enter an https:// address.">
            <template #default="{ id, describedby }">
              <input :id="id" v-model="form.data.featured_image" type="text" maxlength="500" :aria-describedby="describedby">
            </template>
          </FormField>
          <img v-if="imagePreview" :src="imagePreview" alt="" class="image-preview">
          <div class="side-actions">
            <button type="button" class="button button-small" @click="featuredPicker.open()"><Icon name="media" /> Choose from library</button>
            <button v-if="form.data.featured_image" type="button" class="button button-small" @click="form.data.featured_image = ''">Remove</button>
          </div>
          <MediaPicker ref="featuredPicker" title="Choose a featured image" confirm-label="Use this image" :with-alt="false"
                       @select="form.data.featured_image = $event.sizes?.medium?.url ?? $event.url" />
        </section>

        <section v-if="post && revisions.length" class="card side-box" aria-labelledby="revisions-heading">
          <h3 id="revisions-heading"><Icon name="history" /> Revisions</h3>
          <p v-if="restore.message" class="error" role="alert">{{ restore.message }}</p>
          <ul class="revision-list">
            <li v-for="revision in revisions" :key="revision.id">
              <div>
                <span class="revision-date">{{ formatDate(revision.created_at) }}</span>
                <span class="hint">{{ revision.author ?? 'Unknown' }} · {{ revision.title }}</span>
              </div>
              <button type="button" class="button button-small" :disabled="restore.processing" @click="restoreRevision(revision)">Restore</button>
            </li>
          </ul>
        </section>
      </aside>
    </form>
  </AdminLayout>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useZiraPage } from '../../../../vendor/ziraphp/impulse/resources/js/index.js';
import AdminLayout from '../../Layouts/AdminLayout.vue';
import FormField from '../../Components/FormField.vue';
import Icon from '../../Components/Icon.vue';
import MediaPicker from '../../Components/MediaPicker.vue';
import RichEditor from '../../Components/RichEditor.vue';
import { useForm } from '../../lib/form.js';
import { formatDate, fromLocalInput, toLocalInput } from '../../lib/dates.js';

defineOptions({ inheritAttrs: false });
const props = defineProps({
  section: String, type: String, post: Object, revisions: Array,
  categories: Array, can_publish: Boolean, can_delete: Boolean,
});

const page = useZiraPage();
const canManageTaxonomy = computed(() => {
  const permissions = page.value.props.auth?.permissions ?? [];
  return permissions.includes('*') || permissions.includes('taxonomy.manage');
});
const labels = computed(() => (props.type === 'page' ? { singular: 'Page', plural: 'Pages' } : { singular: 'Post', plural: 'Posts' }));

const form = useForm({});
const remove = useForm();
const restore = useForm();
const publishedAt = ref('');
const tagsText = ref('');
const featuredPicker = ref(null);
const slugTouched = ref(false);

// The same component stays mounted when saving redirects back to this page,
// so reload the fields whenever the server sends the post again.
function load(post) {
  form.data = {
    title: post?.title ?? '',
    slug: post?.slug ?? '',
    body: post?.body ?? '',
    excerpt: post?.excerpt ?? '',
    status: post?.status ?? 'draft',
    featured_image: post?.featured_image ?? '',
    seo_title: post?.seo_title ?? '',
    seo_description: post?.seo_description ?? '',
    categories: [...(post?.categories ?? [])],
  };
  form.errors = {};
  publishedAt.value = toLocalInput(post?.published_at);
  tagsText.value = (post?.tags ?? []).join(', ');
  slugTouched.value = !!post;
}
watch(() => props.post, load, { immediate: true });

const saveLabel = computed(() => {
  if (form.data.status === 'draft') return 'Save draft';
  const local = publishedAt.value ? new Date(publishedAt.value) : null;
  if (local && local > new Date()) return 'Schedule';
  return props.post?.state === 'published' ? 'Update' : 'Publish';
});

const imagePreview = computed(() => {
  const src = form.data.featured_image.trim();
  return src.startsWith('https://') || (src.startsWith('/') && !src.startsWith('//')) ? src : null;
});

function slugify(text) {
  return text.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase()
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 120);
}

function autoSlug() {
  if (!slugTouched.value) form.data.slug = slugify(form.data.title);
}

function save() {
  const tags = tagsText.value.split(',').map((tag) => tag.trim()).filter(Boolean);
  form.post(props.post ? `/admin/${props.section}/${props.post.id}` : `/admin/${props.section}`, {
    data: {
      ...form.data,
      published_at: form.data.status === 'published' ? fromLocalInput(publishedAt.value) : '',
      tags: props.type === 'post' ? tags : [],
    },
  });
}

function destroy() {
  if (window.confirm(`Delete "${props.post.title}"? This cannot be undone.`)) {
    remove.post(`/admin/${props.section}/${props.post.id}/delete`, { data: {} });
  }
}

function restoreRevision(revision) {
  if (window.confirm('Replace the current title, excerpt and content with this version? The current version is kept as a revision.')) {
    restore.post(`/admin/${props.section}/${props.post.id}/revisions/${revision.id}/restore`, { data: {} });
  }
}
</script>
