<template>
  <div class="rich-editor" :class="{ focused: editor?.isFocused }">
    <div v-if="editor" class="toolbar-row" role="toolbar" aria-label="Formatting">
      <select class="block-select" :value="blockType" aria-label="Text style" @change="setBlock($event.target.value)">
        <option value="p">Paragraph</option>
        <option value="h2">Heading 2</option>
        <option value="h3">Heading 3</option>
        <option value="h4">Heading 4</option>
        <option value="pre">Code block</option>
      </select>
      <span class="divider" />
      <button v-for="b in marks" :key="b.name" type="button" class="tool" :class="{ active: editor.isActive(b.name) }"
              :title="b.label" :aria-label="b.label" :aria-pressed="editor.isActive(b.name)" @click="b.run()">
        <Icon :name="b.icon" />
      </button>
      <button type="button" class="tool" :class="{ active: editor.isActive('link') }" title="Link" aria-label="Link" @click="editLink">
        <Icon name="link" />
      </button>
      <span class="divider" />
      <button v-for="b in blocks" :key="b.name" type="button" class="tool" :class="{ active: editor.isActive(b.name) }"
              :title="b.label" :aria-label="b.label" @click="b.run()">
        <Icon :name="b.icon" />
      </button>
      <button type="button" class="tool" title="Image" aria-label="Insert image" @click="insertImage"><Icon name="image" /></button>
      <button type="button" class="tool" title="Divider" aria-label="Insert divider" @click="chain().setHorizontalRule().run()"><Icon name="rule" /></button>
      <span class="divider" />
      <button type="button" class="tool" title="Undo" aria-label="Undo" :disabled="!editor.can().undo()" @click="chain().undo().run()"><Icon name="undo" /></button>
      <button type="button" class="tool" title="Redo" aria-label="Redo" :disabled="!editor.can().redo()" @click="chain().redo().run()"><Icon name="redo" /></button>
    </div>
    <EditorContent :editor="editor" class="editor-content" />
    <MediaPicker ref="picker" allow-url @select="placeImage" @url="imageFromUrl" />
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useEditor, EditorContent } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import Icon from './Icon.vue';
import MediaPicker from './MediaPicker.vue';

const props = defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, default: 'Content' },
});
const emit = defineEmits(['update:modelValue']);

const editor = useEditor({
  content: props.modelValue,
  extensions: [
    StarterKit.configure({
      heading: { levels: [2, 3, 4] },
      link: { openOnClick: false, autolink: true, protocols: ['mailto', 'tel'], HTMLAttributes: { rel: 'noopener noreferrer', target: null } },
    }),
    Image,
  ],
  editorProps: {
    attributes: { class: 'prose', 'aria-label': props.label, 'aria-multiline': 'true', role: 'textbox' },
  },
  onUpdate: ({ editor: e }) => emit('update:modelValue', e.isEmpty ? '' : e.getHTML()),
});

// Replace the content when the parent loads another post.
watch(() => props.modelValue, (value) => {
  const e = editor.value;
  if (e && value !== (e.isEmpty ? '' : e.getHTML())) e.commands.setContent(value || '', { emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

const chain = () => editor.value.chain().focus();

const marks = [
  { name: 'bold', label: 'Bold', icon: 'bold', run: () => chain().toggleBold().run() },
  { name: 'italic', label: 'Italic', icon: 'italic', run: () => chain().toggleItalic().run() },
  { name: 'strike', label: 'Strikethrough', icon: 'strike', run: () => chain().toggleStrike().run() },
  { name: 'code', label: 'Inline code', icon: 'code', run: () => chain().toggleCode().run() },
];
const blocks = [
  { name: 'bulletList', label: 'Bulleted list', icon: 'list', run: () => chain().toggleBulletList().run() },
  { name: 'orderedList', label: 'Numbered list', icon: 'ordered', run: () => chain().toggleOrderedList().run() },
  { name: 'blockquote', label: 'Quote', icon: 'quote', run: () => chain().toggleBlockquote().run() },
];

const blockType = computed(() => {
  const e = editor.value;
  if (!e) return 'p';
  for (const level of [2, 3, 4]) if (e.isActive('heading', { level })) return `h${level}`;
  return e.isActive('codeBlock') ? 'pre' : 'p';
});

function setBlock(value) {
  if (value === 'p') chain().setParagraph().run();
  else if (value === 'pre') chain().toggleCodeBlock().run();
  else chain().toggleHeading({ level: Number(value.slice(1)) }).run();
}

function editLink() {
  const current = editor.value.getAttributes('link').href ?? '';
  const href = window.prompt('Link address (leave empty to remove the link)', current || 'https://');
  if (href === null) return;
  if (href.trim() === '' || href.trim() === 'https://') {
    chain().extendMarkRange('link').unsetLink().run();
    return;
  }
  chain().extendMarkRange('link').setLink({ href: href.trim() }).run();
}

const picker = ref(null);

function insertImage() {
  picker.value.open();
}

// Content images use the medium copy when there is one: the original may be a large photo.
function placeImage(media) {
  const src = media.sizes?.medium?.url ?? media.url;
  chain().setImage({ src, alt: media.alt }).run();
}

function imageFromUrl() {
  const src = window.prompt('Image address (https://…)');
  if (!src || !src.trim()) return;
  const alt = window.prompt('Describe the image for people who cannot see it (alt text)') ?? '';
  chain().setImage({ src: src.trim(), alt: alt.trim() }).run();
}
</script>
