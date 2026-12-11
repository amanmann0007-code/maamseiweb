# GoDaddy migration and 403 Forbidden

The standard project-root `.htaccess` contains `Require all denied` on purpose. Serving that folder as a website returns 403. The public entry point is normally `public/index.php`; editing `.env` cannot change a web-server access denial.

## Option A: Your domain allows changing Document Root

For an addon domain/subdomain in cPanel, set Document Root to the existing project's `public` folder. With GoDaddy Windows/Plesk, use Hosting Settings to point the document root to `public`. Keep the original layout and the private project-root access rule. No application changes are needed for this option.

GoDaddy documents changing addon/subdomain roots at https://www.godaddy.com/help/change-my-addon-domain-or-subdomain-root-folder-for-web-hosting-cpanel-16170 . cPanel does not allow changing the Main Domain's document root in its Domains interface: https://docs.cpanel.net/cpanel/domains/domains/manage-the-domain/ .

## Option B: GoDaddy Linux/cPanel primary domain fixed to public_html

Use the prepared `release/maan-godaddy-cpanel.zip`. This is a different layout from the Plesk package:

```text
/home/YOUR_CPANEL_USER/
  maan-private/
    .env                 <-- YOUR UPDATED GoDaddy configuration
    .htaccess            <-- private folder remains denied to HTTP
    app/                 <-- includes vendor libraries
    scripts/
    storage/
  public_html/
    index.php            <-- GoDaddy-specific entry point from this ZIP
    .htaccess            <-- copied from the standard public/.htaccess
    assets/
    uploads/
    web.config
```

1. In GoDaddy, open **Web Hosting → Manage → cPanel Admin → File Manager**. Enable **Settings → Show Hidden Files (dotfiles)**. Locate the domain's actual document root in **cPanel → Domains**. These instructions assume it is `public_html`.
2. Back up the existing hosted files, including your newly updated `.env`, uploaded images, and any storage files. Keep the backup and private ZIP files outside all domain document roots. Do not replace the GoDaddy `.env` with the old Plesk `.env`.
3. Upload the GoDaddy ZIP to your **account home folder**, one level ABOVE `public_html`, and extract there. The resulting `maan-private` and `public_html` must be siblings; do not extract the archive inside `public_html`. If account-home extraction is unavailable, extract on your computer and upload each folder to its matching destination.
4. Merge the archive's public files into `public_html`. Its `.htaccess` must be the PUBLIC version (contains `Require all granted` and `DirectoryIndex index.php`), not the original project-root `Require all denied` version. Keep the private folder's deny rule in `maan-private/.htaccess`.
5. Move/copy your UPDATED server `.env` into `maan-private/.env`. Preserve all settings, including `CERT_DB_*` for certificate verification. Confirm `APP_URL=https://maanmsei.com` and `APP_ENV=production`. No `.env` is included in this package deliberately.
6. Copy the contents of your old private `storage` folder into `maan-private/storage` if migrating existing sessions/setup/cache files. Keep your existing uploaded images in `public_html/uploads` (copy from the old `public/uploads` if necessary). The archive does not include live uploads.
7. Choose PHP 8.3 or newer, with `pdo_mysql`, `mbstring`, `dom`, `gd`, and `fileinfo`. Start with folder permissions `755` and file permissions `644`; use `600` for `.env` where PHP runs as the account owner. Ensure the PHP account can write to `maan-private/storage` and `public_html/uploads`. Do not use `777`.
8. Open the homepage, `/courses`, `/contact`, `/admin/login`, and `/verify-certificate`. Do not create a new admin if your migrated database already contains one. Confirm a course image/upload and certificate PDF still work.
9. If old private project files remain under `public_html` from the earlier extraction, move them into your private backup outside the web root after confirming the new installation works. Keep no database exports, private ZIPs, `.env`, or application source copies in publicly accessible folders.

The GoDaddy-specific `index.php` defines the public directory and loads `../maan-private/app/bootstrap.php`. Do not overwrite it later with the ordinary Plesk `public/index.php`; use `php scripts/package-godaddy.php` to rebuild future GoDaddy updates. The archive never includes an `.env` so it cannot overwrite your current database configuration.

## If 403 continues

### Keep an addon site entirely under public_html/maanmsei.com

If the active domain root remains `public_html/maanmsei.com` and that folder contains the original `app`, `public`, `storage`, and `.env` layout, use **`release/maan-godaddy-domain-fix.zip`**. Back up the domain folder's `.htaccess`, then extract the fix into **`public_html/maanmsei.com` only**. It replaces that folder's top-level deny rule with routing into `public/`, while explicit access denials protect private files and folders. Keep the existing `public/.htaccess`. Do not extract into the shared `public_html` folder and do not combine this with the split `maan-private` layout. No `.env` changes or folder moves are required. Instructions are also in `hosting/GODADDY-ADDON-FIX.txt`. Rebuild with `php scripts/package-addon-fix.php`.

The standalone rules were checked using Apache against an isolated fixture: homepage/routes/assets were served, while `.env`, application/storage/scripts paths, archives, and uploaded scripts remained forbidden. The local test is `node tests/godaddy-addon.mjs` and requires the configured Wamp Apache path on the development machine; it is not intended to run on GoDaddy.

- Confirm the domain's **actual document root** and ensure `index.php` is directly inside it, not only inside an extra extracted folder.
- Check `public_html/.htaccess` and parent-directory restrictions. Folder ownership and permissions must allow the hosting web/PHP account to read the files.
- Check the domain's error log in cPanel. Ask GoDaddy which exact path/access rule caused the denial if the log is unavailable.
- Confirm the domain points to the new hosting IP. A response from an old server does not test the new upload.
- If requests are blocked by GoDaddy Website Security/WAF, investigate its specific block log; do not disable protection merely to troubleshoot.
- If the error changes to the MAAN temporary-unavailable page (503), PHP is running and the next issue is configuration/database access. Check the private log in `maan-private/storage/hosting-error.log` and PHP's error log. A database failure is distinct from the web server's 403.

Do not remove the private-folder access denial or make the whole project public to solve the 403.
