import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';

// Builds the admin panel into public/build/assets/admin.js and admin.css,
// the fixed names templates/admin/app.html.twig loads.
//
// The page loads admin.js with a ?v= version query, while page chunks import
// their dependencies by plain URL. Anything shared (Vue, the Impulse client)
// therefore lives in a separate "vendor" chunk, so it is loaded exactly once.
// The editor (Tiptap, ProseMirror) stays out of it and loads only with the editor page.
const isShared = (id) => /\/node_modules\/(vue|@vue)\//.test(id) || id.includes('/vendor/ziraphp/');

export default defineConfig({
    plugins: [vue()],
    publicDir: false,
    base: '/build/',
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
        rollupOptions: {
            input: { admin: 'resources/admin/app.js' },
            output: {
                entryFileNames: 'assets/[name].js',
                chunkFileNames: 'assets/[name]-[hash].js',
                assetFileNames: 'assets/[name][extname]',
                manualChunks: (id) => (isShared(id.replaceAll('\\', '/')) ? 'vendor' : undefined),
            },
        },
    },
});
