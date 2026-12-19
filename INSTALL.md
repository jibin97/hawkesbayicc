# Installation

Steps to set up this project from scratch, in order. Run every command from the project root unless noted.

**No SSH or command line (shared hosting)?** Follow [Shared hosting](#shared-hosting-no-ssh) below instead: the web
installer at `/initialize.php` does steps 5, 5b and 6 from the browser.

> Keep this file up to date: whenever a migration, seed or setup script is added, add it to the matching step below.

## 1. Prerequisites
- PHP 8.0+ with the `pdo_mysql` extension (`php -m | grep pdo_mysql`)
- MySQL 8.0+ (or compatible), reachable over TCP on `127.0.0.1:3306`
- Git

If `mysql` is not on your `PATH`, use its full path (e.g. `/usr/local/mysql/bin/mysql` for the macOS installer, `/opt/homebrew/bin/mysql` for Homebrew).

## 2. Get the code
```sh
git clone git@github.com:jibin97/hawkesbayicc.git
cd hawkesbayicc
```

## 3. Configure the environment
```sh
cp .env.example .env
```
Edit `.env` and fill in the database host (`127.0.0.1`), port, database name, user and password chosen in step 4.
Never commit `.env`.

`.env.example` lists every key with a safe default. Besides the database settings, these are available:

| Key | Required | What it is |
|---|---|---|
| `APP_KEY` | no | Secret (≥32 chars) that signs the forms' anti-spam tokens. If unset, one is generated on first use and kept in `storage/app.key`. To set your own: `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` |
| `APP_NAME` | no | Short site name shown in the admin and emails. Empty = `Hawke's Bay ICC` |
| `APP_URL` | no | Public site URL, e.g. `https://hawkesbayicc.nz`; used for the admin link in alert emails |
| `MAIL_HOST` | no | SMTP server. **Leave empty to disable email alerts**: submissions are still saved and shown in the admin inbox |
| `MAIL_PORT` | no | `587` (STARTTLS, default) or `465` (SSL) |
| `MAIL_ENCRYPTION` | no | `tls` (STARTTLS, default), `ssl`, or `none` (local testing only) |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | no | SMTP login (often an app password) |
| `MAIL_FROM_ADDRESS` | if mail on | Sender address, e.g. `website@hawkesbayicc.nz` (must be allowed by your SMTP provider) |
| `MAIL_FROM_NAME` | no | Sender name, e.g. `HBICC Website` |
| `MAIL_NOTIFY_TO` | if mail on | Who receives alerts; comma-separated, e.g. `info@hawkesbayicc.nz` |
| `CONTACT_NOTIFY_ENABLED` | no | `true` (default) / `false`: email the centre about each new contact request |
| `CONTACT_NOTIFY_TO` | no | Who gets contact request alerts (comma-separated). Empty = `MAIL_NOTIFY_TO` |
| `SETUP_KEY` | for `/initialize.php` | Long random secret (≥24 chars) that unlocks the web installer. Leave empty to disable it. To make one: `php -r 'echo bin2hex(random_bytes(20)), PHP_EOL;'` (or use the one the installer suggests) |
| `SPLASH_ENABLED` | no | `true` (default) / `false`: the home page opening animation (gold rising-sun line drawing). Skipped for visitors who prefer reduced motion |
| `SPLASH_REPLAY_MINUTES` | no | Minutes before the splash plays again in the same browser (default `2`; `0` = on every home page load) |
| `CONTACT_ACK_ENABLED` | no | `true` / `false` (default): send a "we received your message" email to the sender. It never repeats what they typed, so the form can't be used to send someone else spam |

The contact emails need the `MAIL_*` settings; with mail off, messages are still saved and shown in the admin.

The web server's PHP user must be able to create `storage/` in the project root (outside `public/`, not in git) unless
`APP_KEY` is set. **Changing or deleting the key** only means forms that were open in a browser must be re-sent.

## 4. Create the database and its user
Connect as a MySQL administrator (always over TCP, `-h 127.0.0.1`):
```sh
mysql -h 127.0.0.1 -u root -p
```
Then run, replacing the name and password with your own (they must match `.env`):
```sql
CREATE DATABASE IF NOT EXISTS app_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'app_user'@'127.0.0.1' IDENTIFIED BY 'change-me';
CREATE USER IF NOT EXISTS 'app_user'@'localhost' IDENTIFIED BY 'change-me';
GRANT ALL PRIVILEGES ON app_db.* TO 'app_user'@'127.0.0.1';
GRANT ALL PRIVILEGES ON app_db.* TO 'app_user'@'localhost';
```
(Both host entries are created because MySQL may see a `127.0.0.1` connection as either, depending on name resolution.)
Use a dedicated user like this rather than `root`, and a strong password: the app only needs access to its own database.

## 5. Run the database migrations
Migrations live in `database/migrations/` and must run in filename order:

| Order | File | Creates |
|---|---|---|
| 1 | `001_create_users.sql` | `users` (admin accounts) |
| 2 | `002_create_images.sql` | `images` (uploaded image paths) — needs `users` |
| 3 | `003_create_contents.sql` | `contents` (site content) — needs `images`, `users` |
| 4 | `004_create_inquiries.sql` | `inquiries` (enrolment and band booking form submissions) |
| 5 | `005_extend_images.sql` | adds site placement (section, order, display) to `images` |
| 6 | `006_create_contact_requests.sql` | `contact_requests` (contact form messages: status, admin note) |
| 7 | `007_create_setup_steps.sql` | `setup_steps` (one-off setup steps that have finished, e.g. starter photos) |
| 8 | `008_mark_existing_photo_seed.sql` | marks the starter photos as loaded if the database already has photos |

Run them with the migration runner. It applies each file once, in order, and records it in a `schema_migrations`
table, so it is safe to run again at any time (e.g. after pulling new code):
```sh
php bin/migrate.php            # apply pending migrations
php bin/migrate.php --status   # list applied / pending
```
Expected tables afterwards: `contact_requests`, `contents`, `images`, `inquiries`, `schema_migrations`, `setup_steps`,
`users`.

Never edit a migration that has already been applied — add a new numbered file instead.
(`005` alters a table, so it must not be piped into `mysql` a second time; the runner prevents that.)

## 5b. Load the starter photos
The photos imported from the old website live in `database/seed-images/` (with `manifest.php` saying where each one
goes). Load them into the database and `public/uploads/`:
```sh
php bin/seed-images.php
```
Places holding photos an admin uploaded are skipped, so it never overwrites admin work; if an earlier run was cut
off, the missing starter photos are added. When everything is in, this is recorded in `setup_steps`. After this, all
photos are managed in the admin at `/admin/images`.

`public/uploads/` is not in git: **back it up together with the database.**

## 6. Create the first admin user
Requires step 3 (`.env` with `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD`) and step 5 (migrations).
```sh
php bin/create-admin.php
```
It prompts for email, name and password (hidden, entered twice, min 12 characters). Email and name can also be
passed as flags; the password is always prompted so it never ends up in shell history:
```sh
php bin/create-admin.php --email=admin@example.com --name="Site Admin"
```
On success it prints the new user's id. Run it again to add more admins; an email that already exists is rejected.

## 7. Run locally
```sh
php -S localhost:8000 -t public
```
- Site: http://localhost:8000
- Admin: http://localhost:8000/admin
- Contact form messages: http://localhost:8000/admin/contacts
- Enrolments and band bookings: http://localhost:8000/admin/inquiries
- Photos: http://localhost:8000/admin/images

### Photo uploads: PHP limits
PHP's default upload limit (2 MB; Laravel Herd uses the same) is too small for camera photos. The admin accepts
photos up to 10 MB each and up to 20 per upload, so raise these in `php.ini` (find it with `php --ini`; in Herd:
*Settings → PHP → Max file upload size*):
```ini
upload_max_filesize = 10M
post_max_size = 64M
memory_limit = 512M
```
Required PHP extensions: `gd` with WebP support, `fileinfo`, and (for phone photo rotation) `exif`:
```sh
php -r 'var_dump(gd_info()["WebP Support"] ?? false, extension_loaded("fileinfo"), extension_loaded("exif"));'
```
On Apache, `public/uploads/.htaccess` stops scripts running in the uploads folder. On nginx, add the equivalent:
```nginx
location ^~ /uploads/ { location ~* \.(php|phtml|phar)$ { deny all; } }
```

## Shared hosting (no SSH)
For hosts with only a control panel (cPanel or similar) and a file manager / FTP. The page `/initialize.php` checks
every step, shows what is done, and runs only what is still to do, so it is safe to reload or run again.

1. **PHP version**: in the panel (cPanel → *MultiPHP Manager*) choose PHP 8.0 or newer for the domain.
2. **Database**: in the panel (cPanel → *MySQL Databases*) create a database and a user, and add the user to the
   database with *All privileges*. cPanel prefixes both names with your account name (e.g. `acct_hbicc`): use the
   full names below.
3. **Upload the code**: everything except `.git`, `.env`, `storage/` and `public/uploads/*`, **including the
   hidden `.htaccess` files** (turn on "show hidden files" in the file manager / FTP client). Then either:
   - **best:** point the domain's *Document Root* at the `public/` folder (cPanel → *Domains*), so the rest of the
     project is outside the web root; or
   - **if the web root can't be changed** (the project sits directly in `public_html`): the project's root
     `.htaccess` sends every request into `public/`, so `/`, `/initialize.php`, `/assets/…` and `/uploads/…` work and
     `.env`, `src/`, `storage/` etc. are never served. It needs Apache (or LiteSpeed) with `mod_rewrite`; without
     it the whole site answers *403 Forbidden* rather than exposing files. On nginx, set the root to `public/`.
4. **Create `.env`** in the project folder (next to `public/`, not inside it): copy `.env.example`, then fill in
   `DB_HOST`, `DB_PORT=3306`, `DB_NAME`, `DB_USERNAME`, `DB_PASSWORD` from step 2, `APP_URL`, any `MAIL_*`
   settings (see step 3 above for all keys), and a `SETUP_KEY`. If you don't have one yet, open
   `https://your-site/initialize.php`: until a key is set, the page only shows setup instructions and a freshly
   made random key you can paste in.
5. **PHP limits** (optional, for photo uploads): cPanel → *MultiPHP INI Editor*: `upload_max_filesize = 10M`,
   `post_max_size = 64M`, `memory_limit = 512M`. The installer warns if they're lower.
6. **Open `https://your-site/initialize.php`**, enter the `SETUP_KEY`, and press **Run setup**. It:
   - checks the PHP version, extensions and limits, the `.env` settings and the database connection;
   - creates `public/uploads/` and the form key in `storage/` (if `APP_KEY` isn't set);
   - applies pending migrations (the same `schema_migrations` record as `php bin/migrate.php`);
   - loads the starter photos in batches of about 20 seconds so the host doesn't stop the script; the page moves
     on to the next batch by itself (press *Continue* if it stops);
   - then shows a form to create the first admin account (only while there is none).
7. **Lock it**: when the page says *Setup is complete*, delete `public/initialize.php` or empty `SETUP_KEY` in
   `.env`. While both exist, anyone with the key can open the page (it can't create more admins, but it can run
   migrations). To apply database changes from a later version of the site, upload the new code, put the file and
   key back, and press *Run setup* again.

`DB_HOST` is whatever the panel's MySQL page shows as the *MySQL host*: on cPanel usually `localhost` (use
`127.0.0.1`); on hosts with a separate database server, such as InfinityFree, a name like `sqlNNN.infinityfree.com`.

If the connection fails with *access denied* although the password is right: the site connects over TCP
(`127.0.0.1`), and some hosts only allow the database user from `localhost`. In cPanel → *Remote MySQL*, add
`127.0.0.1` as an allowed host, or ask the host to allow the user from `127.0.0.1`.

`.env`, `storage/` and `public/uploads/` hold the site's secrets and photos: back them up with the database.

## Starting over (wipe and reinstall)
**This permanently deletes all data in the database**, including users, content and the photo list.
```sh
mysql -h 127.0.0.1 -u root -p -e "DROP DATABASE IF EXISTS app_db;"
rm -rf public/uploads/*/    # uploaded photo files (keeps public/uploads/.htaccess)
```
Then repeat from step 4.
