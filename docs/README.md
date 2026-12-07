# Zenith CMS documentation

These pages are also published as a website: <https://subu-07.github.io/zenith-cms/>

- [Build your first site](getting-started.md): install Zenith, write content,
  make a theme and a plugin, and read posts through the API
- [Installing Zenith CMS](installation.md): requirements, the web installer,
  web server examples and upgrading
- [Content API](api.md): reading posts, pages, terms and media as JSON, with API tokens
- [Writing a theme](themes.md): templates, child themes and assets
- [Writing a plugin](plugins.md): events, filters, routes, templates and admin menu entries
- [Marketplace](marketplace.md): installing themes and plugins from the admin panel, and listing your own
- [Roadmap](roadmap.md)

For how the code is organized, read [ARCHITECTURE.md](../ARCHITECTURE.md).

## Working on the documentation site

The site is built with [VitePress](https://vitepress.dev) and published to
GitHub Pages by `.github/workflows/docs.yml` when `docs/` changes on `main`.

```shell
cd docs
npm install
npm run dev      # http://localhost:5173/zenith-cms/
npm run build    # fails on broken links between pages
```
