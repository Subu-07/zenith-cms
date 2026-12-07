import { defineConfig } from 'vitepress';

const repo = 'https://github.com/Subu-07/zenith-cms';

// The documentation site, published to GitHub Pages by .github/workflows/docs.yml.
// The same Markdown files read fine on GitHub, so links between them use plain
// relative paths ("api.md"); VitePress turns them into page links.
export default defineConfig({
    title: 'Zenith CMS',
    description: 'An open-source CMS built on ZiraPHP: a themed website and a JSON content API from the same content.',
    lang: 'en',
    // GitHub Pages serves the site at https://subu-07.github.io/zenith-cms/.
    base: '/zenith-cms/',
    cleanUrls: true,
    lastUpdated: true,
    // docs/README.md is the folder's index on GitHub; the site has its own home page.
    srcExclude: ['README.md'],
    // Links to http://localhost:8080 point at the reader's own Zenith; every other
    // broken link still fails the build.
    ignoreDeadLinks: 'localhostLinks',

    markdown: {
        // Vue reads {{ ... }} as its own syntax, even inside `inline code`. The docs
        // quote Twig ({{ hook('site.head', seo) }}), so inline code is left alone.
        // Fenced code blocks are already safe.
        config(md) {
            const render = md.renderer.rules.code_inline;
            md.renderer.rules.code_inline = (tokens, index, options, env, self) => {
                tokens[index].attrSet('v-pre', '');
                return render(tokens, index, options, env, self);
            };
        },
    },

    head: [
        ['link', { rel: 'icon', type: 'image/svg+xml', href: '/zenith-cms/logo.svg' }],
        ['meta', { name: 'theme-color', content: '#4f46e5' }],
    ],

    themeConfig: {
        logo: '/logo.svg',

        nav: [
            { text: 'Guide', link: '/getting-started', activeMatch: '^/(getting-started|installation)' },
            { text: 'Extend', link: '/themes', activeMatch: '^/(themes|plugins)' },
            { text: 'Marketplace', link: '/marketplace' },
            { text: 'API', link: '/api' },
            {
                text: 'v0.1.0',
                items: [
                    { text: 'Changelog', link: `${repo}/blob/main/CHANGELOG.md` },
                    { text: 'Releases', link: `${repo}/releases` },
                    { text: 'Roadmap', link: '/roadmap' },
                ],
            },
        ],

        sidebar: [
            {
                text: 'Guide',
                items: [
                    { text: 'Build your first site', link: '/getting-started' },
                    { text: 'Installation', link: '/installation' },
                ],
            },
            {
                text: 'Extend Zenith',
                items: [
                    { text: 'Writing a theme', link: '/themes' },
                    { text: 'Writing a plugin', link: '/plugins' },
                    { text: 'Marketplace', link: '/marketplace' },
                ],
            },
            {
                text: 'Reference',
                items: [
                    { text: 'Content API', link: '/api' },
                    { text: 'Architecture', link: `${repo}/blob/main/ARCHITECTURE.md` },
                    { text: 'Roadmap', link: '/roadmap' },
                ],
            },
        ],

        socialLinks: [{ icon: 'github', link: repo }],
        search: { provider: 'local' },
        outline: { level: [2, 3] },
        editLink: {
            pattern: `${repo}/edit/main/docs/:path`,
            text: 'Edit this page on GitHub',
        },
        footer: {
            message: 'Released under the MIT License.',
            copyright: 'Built with ZiraPHP',
        },
    },
});
