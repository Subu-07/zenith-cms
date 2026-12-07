# Installing Zenith CMS

There are two ways to install Zenith:

- **From a release archive**: for a website. Everything is included; no
  Composer or Node.js needed.
- **From source with Composer**: for development, or if you want to build the
  admin panel yourself.

## Requirements

- PHP 8.2 or newer, with `pdo` and a driver for your database (`pdo_sqlite`,
  `pdo_mysql` or `pdo_pgsql`), `mbstring` and `fileinfo`
- `gd`, for image thumbnails (recommended); `exif` turns photos upright
- A database: SQLite (nothing to set up), MySQL/MariaDB or PostgreSQL
- A web server that sends requests to `public/index.php`: Apache with
  `mod_rewrite`, nginx with PHP-FPM, or Caddy

## From a release archive

1. Download `zenith-cms-<version>.zip` (or `.tar.gz`) from the
   [releases page](https://github.com/Subu-07/zenith-cms/releases) and unpack it
   on your server.
2. Point the web server's document root at the `public/` folder. Only that
   folder may be reachable from the web: the others hold your configuration,
   the SQLite database and the code.
3. Let the web server write to `var/` and `public/uploads/`.
4. Edit `.env`:
   - `APP_URL`: the site's address, such as `https://example.com`. Links in
     the feed, the API and search results are built from it.
   - For MySQL or PostgreSQL: `DB_CONNECTION` and the `DB_*` values. SQLite
     needs nothing; the database is created in `var/zenith.sqlite`.
   - `INSTALL_TOKEN`: on a server reachable from the internet, set this to a
     random value, so nobody else can run the installer before you do.
5. Open `https://example.com/install` (with `?token=<INSTALL_TOKEN>` if you
   set one). The installer checks the server, then asks for the site name and
   the first administrator. When it finishes, it switches itself off.

Until Zenith is installed, every page redirects to `/install`.

## From source

```shell
git clone https://github.com/Subu-07/zenith-cms.git
cd zenith-cms
composer install
cp .env.example .env
npm install
npm run build
vendor/bin/zira zenith:install
composer serve
```

`zenith:install` does what the web installer does, on the command line. Open
<http://localhost:8080/admin> and sign in.

`.env.example` is set up for development (`APP_DEBUG=true`). On a live site
set `APP_ENV=production` and `APP_DEBUG=false`: debug pages show your code and
configuration.

## Web server examples

### Apache

`public/.htaccess` sends requests to `index.php`, passes the `Authorization`
header to PHP (for API tokens) and stops scripts from running in
`public/uploads`. Allow it with `AllowOverride All`:

```apache
<VirtualHost *:80>
    ServerName example.com
    DocumentRoot /var/www/zenith/public
    <Directory /var/www/zenith/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### nginx

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/zenith/public;
    index index.php;

    client_max_body_size 12M;

    location / {
        try_files $uri /index.php$is_args$args;
    }

    # Uploaded files are never run as PHP.
    location ^~ /uploads/ {
        location ~ \.php$ { return 403; }
    }

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param HTTP_AUTHORIZATION $http_authorization;
        internal;
    }

    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

### Caddy

```caddy
example.com {
    root * /var/www/zenith/public
    php_fastcgi unix//run/php/php8.3-fpm.sock
    file_server
    @uploadsPhp path /uploads/*.php
    respond @uploadsPhp 403
}
```

## Uploads

Zenith accepts files up to 10 MB (`config/zenith.php`), but PHP's limits apply
too, and PHP's default is only 2 MB. Raise them in `php.ini`:

```ini
upload_max_filesize = 10M
post_max_size = 12M
```

## After installing

- Speed: run `vendor/bin/zira config:cache` and `vendor/bin/zira route:cache`
  after changing configuration or enabling plugins. (Enabling or disabling a
  plugin in the admin panel clears the route cache for you.)
- Backups: the database (`var/zenith.sqlite` for SQLite), `public/uploads/`,
  `.env`, and any themes or plugins you added.

## Upgrading

1. Back up (see above).
2. Replace the files with the new release, keeping `.env`, `var/`,
   `public/uploads/` and your own themes and plugins.
3. Run `vendor/bin/zira zenith:install`. It applies new database migrations and
   adds new default roles; it does not touch your content or users.
4. Clear the caches: `vendor/bin/zira config:clear` and `vendor/bin/zira route:clear`.
