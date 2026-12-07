---
outline: [2, 3]
---

<script setup>
import MarketplaceList from './.vitepress/components/MarketplaceList.vue';
</script>

# Marketplace

Themes and plugins for Zenith CMS, made by the Zenith CMS project and by other
authors. Install them from your admin panel under **Marketplace**, or download
the zip and copy its folder into `themes/` or `plugins/`.

<MarketplaceList />

The list comes from the
[zenith-marketplace](https://github.com/Subu-07/zenith-marketplace) repository,
published as
[`registry.json`](https://subu-07.github.io/zenith-marketplace/registry.json).

## Installing

In the admin panel, open **Marketplace**, find a theme or plugin and choose
**Install**. Then:

- a theme appears under **Themes**: activate it there;
- a plugin appears under **Plugins**, switched off: enable it there.

When a new version is listed, the item shows **Update to …**. **Check for
updates** downloads the list again; otherwise it is refreshed every hour.
**Remove** deletes an item the marketplace installed, once it is not in use: a
theme must not be active or the parent of another theme, and a plugin must be
disabled.

Only users who may manage themes see themes, and only those who may manage
plugins see plugins. Administrators may do both.

### What Zenith checks

Before anything is written to `themes/` or `plugins/`, Zenith:

1. downloads the zip over https (at most 20 MB) and refuses it unless its
   SHA-256 checksum is the one in the registry, so a zip that was changed after
   it was listed is never installed;
2. checks every file in it: nothing outside the package's folder, no absolute
   paths, no symbolic links, at most 2,000 files and 50 MB unpacked, and no PHP
   files in themes;
3. unpacks it into `var/marketplace/`, reads its `theme.json` or `plugin.json`
   and checks that it is valid and the version the registry lists;
4. moves it into place in one step. An update keeps the old folder until the
   new one is in place.

A folder you copied in yourself is never replaced or removed: the marketplace
shows it as *Copied in by hand*. Rename or delete it to install the
marketplace's version.

::: warning Plugins run code on your server
Plugins are reviewed before they are listed, but they run with the same rights
as Zenith. Install plugins you trust, and keep them up to date.
:::

### Settings

In `config/zenith.php`:

```php
'marketplace' => [
    'enabled' => true,          // false hides the Marketplace page
    'registry' => Env::get('MARKETPLACE_REGISTRY', 'https://subu-07.github.io/zenith-marketplace/registry.json'),
    'install' => true,          // false: list only, install nothing
    'cache_seconds' => 3600,
],
```

Sites that deploy themes and plugins with their code should set `install` to
`false`. Installing needs PHP's `zip` extension and `curl` (or `openssl`), and the web
server must be able to write to `themes/`, `plugins/` and `var/`.

An agency can run its own registry, for example for its clients' themes, and
point sites at it with `MARKETPLACE_REGISTRY` in `.env`. A registry is a JSON
file in the [same format](https://github.com/Subu-07/zenith-marketplace#registryjson),
served over https.

## List your own

Anyone can list a free, open-source theme or plugin. Build it first: see
[Writing a theme](themes.md) and [Writing a plugin](plugins.md).

### 1. Package it

In a Zenith project with your theme in `themes/` (or plugin in `plugins/`):

```sh
vendor/bin/zira zenith:package themes/my-theme \
  --download-url=https://github.com/you/my-theme/releases/download/v1.0.0/my-theme-1.0.0.zip
```

`zenith:package` checks the theme or plugin with the same rules the installer
uses, writes `dist/my-theme-1.0.0.zip` (leaving out `.git`, `node_modules` and
similar), and prints its SHA-256 checksum and an entry for the registry. The
same files always give the same zip, so the checksum only changes when the
files do.

### 2. Publish the zip

Upload the zip where it will stay, over https: usually as an asset of a GitHub
release in your own repository. A listed version's zip must never change.

### 3. Open a pull request

Fork [zenith-marketplace](https://github.com/Subu-07/zenith-marketplace) and add
`items/themes/my-theme.json` (or `items/plugins/my-plugin.json`) with the entry
`zenith:package` printed. Fill in `homepage`, `license` and `tags`. The pull
request's check downloads your zip and inspects it; a maintainer reviews the
theme or plugin and merges it. Sites see it within the hour.

The fields and the review rules are in the repository's
[CONTRIBUTING.md](https://github.com/Subu-07/zenith-marketplace/blob/main/CONTRIBUTING.md).

### Updating your item

Raise the version in `theme.json` or `plugin.json`, package and publish the new
zip under a new address, and open a pull request that changes `version`,
`download`, `sha256` and `released` in your entry. Sites that installed it from
the marketplace are offered the update.
