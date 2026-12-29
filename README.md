# Patient Medicine Manager (MediManager)

Plain PHP 8.1+ and MySQL/MariaDB. No framework, no Composer, nothing to build on the server.

## Put it live on Hostinger

1. In hPanel create the subdomain and turn on SSL for it.
2. In hPanel > Databases create a database. Open it in phpMyAdmin and import `database_schema.sql`.
3. In `config/database.php` set `APP_ENV` to `production`, fill in the database name, user and password, and set `APP_CONTACT_EMAIL` (shown on the privacy page).
4. Upload everything into the subdomain's folder, including the hidden `.htaccess` files in the root, `config` and `uploads`. Do not upload the `.git` folder.
5. Open the site and register at once: the first account becomes the admin.
6. Admin dashboard > Background dose alarms shows the cron command for alarms while the app is closed. Add it in hPanel > Advanced > Cron Jobs, every minute.
7. For "Forgot password": in hPanel > Emails create a mailbox such as `no-reply@yourdomain.com`. In `config/database.php` set `MAIL_FROM` to it, `SMTP_PASS` to its password, and `APP_SITE_URL` to the site's address (`https://...`). Until then the page tells people to ask the admin.
8. Move your data: on XAMPP, Import & Export > Download full backup; on the live site, import that file. Copy the files in `uploads` separately.
9. In Google Search Console add the site and submit `sitemap.xml`.

## Folders

| Folder | Contents |
| --- | --- |
| `admin` | Admin dashboard, users, medicine catalog, home page texts and app name (`site.php`) |
| `modules` | One folder per feature |
| `includes` | Shared code. `schedule.php` decides what is due each day (used by Today, alarms and history), `alarms.php` from when a dose can be marked |
| `config` | Database and app settings |
| `cron` | Job that sends dose alarms and family alerts |
| `uploads` | Prescription files, never served directly |
| `assets` | CSS, JavaScript, icons, font |

## Changing the design

`assets/css/tailwind.css` is generated and contains only the Tailwind classes the pages use. After adding a class that was not used before, run this in the project folder (needs Node.js):

```
npx tailwindcss@3 -o assets/css/tailwind.css --minify
```

Your own rules go into `assets/css/style.css`; no build needed.

## Languages

Pages are written in English. `includes/lang/bn.php` holds the Bangla texts: `text` for whole phrases, `patterns` for phrases with a changing part. Anything missing there is shown in English. After changing an English text on a page, change the same text in that file.

## Changing the database

Change `database_schema.sql` for new installations, add the same change as a step in `includes/schema_upgrade.php`, and raise `SCHEMA_VERSION` there. Existing databases then update themselves on the next visit.
