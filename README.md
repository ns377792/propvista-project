# PropVista Realty — Website + Admin + Backend

Three pieces, talking to each other over a small PHP API (not just localStorage anymore):

- `website/index.html` — public site
- `admin/index.html` — admin dashboard (default login: `admin` / `propvista2024` — **change this immediately after going live**, under Site Settings)
- `backend/` — PHP API + SQLite database that both of the above talk to. This is what makes leads and project/brochure edits actually reach real visitors on different devices/browsers, instead of being stuck in one browser's localStorage.

If the backend is ever unreachable (e.g. testing the HTML files without PHP running), both apps quietly fall back to the old localStorage-only behavior — nothing breaks, it just won't sync across devices until the backend is reachable again.

## Local testing (with the real backend)

You need PHP installed for this (not just Node/Python, since those can't execute `.php` files). From inside the `propvista-project` folder:

```
php -S localhost:8080
```

Then open:
- Website: http://localhost:8080/website/
- Admin: http://localhost:8080/admin/

(`server.js` / `python -m http.server` from before still work for quick UI-only testing, but since they can't run PHP, the app will silently use its localStorage-only fallback in that mode.)

## Going live on cPanel shared hosting

This was built specifically to run on ordinary PHP + MySQL-style shared hosting — no Node.js, no VPS, no command line required if you don't want one. It uses SQLite (a single database file PHP manages itself), so you don't even need to create a MySQL database.

**1. Requirements** — ask your host or check cPanel → "Select PHP Version": PHP 7.4 or newer, with the `pdo_sqlite` and `fileinfo` extensions enabled (these are on by default on virtually all cPanel hosts).

**2. Upload the files** (via cPanel File Manager or FTP), laid out like this under your domain's web root (usually `public_html/`):

```
public_html/
├── index.html, (all the other files from website/index.html)   ← contents of website/, NOT the folder itself
├── admin/
│   └── index.html
└── backend/
    ├── api.php
    ├── db.php
    ├── data/        ← PHP creates propvista.sqlite here automatically
    └── uploads/
        └── brochures/
```

Concretely: upload the **contents** of `website/` directly into `public_html/` (so your homepage is `yourdomain.com/`), upload the whole `admin/` folder as `public_html/admin/`, and the whole `backend/` folder as `public_html/backend/`.

**3. Folder permissions** — `backend/data/` and `backend/uploads/` need to be writable by PHP. On most cPanel hosts the default permissions (755) already allow this since PHP runs as your account. If you see an upload or save error mentioning permissions, set those two folders to 755 (or 775 if your host requires it) via File Manager → right-click → Permissions.

**4. Enable HTTPS** — in cPanel, run "AutoSSL" (usually free and automatic) so the site loads over `https://`. Browsers increasingly warn or block features on plain `http://`.

**5. First login** — go to `https://yourdomain.com/admin/`, log in with `admin` / `propvista2024`, then immediately go to **Site Settings** and change the password. The very first time the admin dashboard loads after deployment, it automatically seeds the database with the 62 starter projects and sample blog posts — after that, the database is the single source of truth and the admin dashboard is the only one that can write to it.

**6. Verify it's really working**: open the website in an incognito window (simulating a real visitor) and submit any enquiry form, or click "Download Brochure" on a project that has one. Then check the admin dashboard's **Enquiries** page — the lead should appear there even though it came from a different "browser."

## Going live on Hostinger (hPanel)

Hostinger's control panel is **hPanel**, not cPanel — the steps below use hPanel's actual menu names. Same app, same SQLite-based backend, no MySQL database needed.

**1. Confirm the domain is attached to the hosting plan**
- If the client bought the domain *and* hosting from Hostinger in the same account, they're usually linked automatically (no nameserver changes needed) — check **hPanel → Websites** and confirm the domain shows as "Active" against the hosting plan.
- If the domain was bought elsewhere, point its nameservers to Hostinger's (hPanel will show the exact `ns1.dns-parking.com` / `ns2.dns-parking.com`-style values under **Domains → DNS / Name Servers**) and wait for propagation (can take a few hours).

**2. Check PHP version & extensions**
- Go to **hPanel → Advanced → PHP Configuration** (per website, if on a plan with multiple sites).
- Set PHP to **8.1 or newer**.
- Make sure `pdo_sqlite`, `sqlite3`, `fileinfo`, and `mbstring` are enabled (Hostinger ships these enabled by default on virtually all plans, but double-check in the extension list on that same screen).

**3. Upload the files**
- Easiest path: zip the contents of this project on your computer — one zip containing the **contents of `website/`** (not the folder itself), plus the `admin/` folder, and the `backend/` folder — then go to **hPanel → Files → File Manager**, open `public_html/`, upload the zip, and use File Manager's built-in **Extract** option.
- End layout must look exactly like this under `public_html/`:
```
public_html/
├── index.html, (everything else from website/index.html)   ← contents of website/, not the folder
├── admin/
│   └── index.html
└── backend/
    ├── api.php
    ├── db.php
    ├── data/            ← PHP creates propvista.sqlite here automatically
    └── uploads/
        └── brochures/
```
- Do **not** upload the project-root `index.html` (the local dev launcher), `server.js`, or `README.md` — those are dev-only and have no purpose on the live site.

**4. Folder permissions**
- `backend/data/` and `backend/uploads/brochures/` must be writable by PHP. In File Manager, right-click each folder → **Permissions** → set to `755` (try `775` only if you get a permission/write error after deploying).

**5. Enable HTTPS**
- **hPanel → Security → SSL** → install the free Hostinger/Let's Encrypt SSL certificate (usually auto-issued within minutes once the domain resolves to Hostinger). Turn on **Force HTTPS** so visitors are always redirected to `https://`.

**6. First login — change the default password immediately**
- Visit `https://yourdomain.com/admin/` and log in with the default credentials your developer gave you separately (they're intentionally not shown anywhere on screen).
- The very first time the admin dashboard loads after deployment, it auto-seeds the database with the starter projects/blog content — after that, the SQLite database is the single source of truth.
- Immediately go to **Site Settings → Change Password** and set a new password. The backend stores it as a salted hash (`password_hash`/`password_verify` in PHP) and always requires your current password to change it — it is never stored or transmitted in plain text.

**7. Verify it's actually working**
- Open the live site in an incognito window and submit any enquiry form, or download a brochure from a project that has one.
- Check the admin dashboard's **Enquiries** page — the lead should appear there even though it came from a "different visitor."
- Open a project's Floor Plans / Area Master Plan section and confirm any images you've uploaded via admin are showing.

If something doesn't save after deployment (leads, project edits, image uploads), it's almost always one of: PHP version too old, `pdo_sqlite` missing, or `backend/data`/`backend/uploads` not writable — check those three first.

## What's wired between admin and website

- **Projects** (price, status, images, brochure PDFs) — admin edits → live on the website for everyone
- **Leads/Enquiries** — every form on the site (Enquiry modal, project-detail callback, contact page, brochure download) → admin's Enquiries page, from any visitor's device
- **Coming Soon projects, Blogs** — admin edits → live on the website
- **Brochure PDFs** — admin uploads/removes per project under *Leads & Content → Brochures (PDF)*; files are stored as real PDF files in `backend/uploads/brochures/`, not crammed into the database

**Not wired** (these admin sections exist but the website has no matching page/logic to consume them — ask if you want any of these connected too):
- Content Editor, SEO Settings, Site Settings (stats numbers) — website text/SEO is hardcoded in its HTML
- Careers (Jobs) / Job Applications — there's no careers page on the website
- Categories / Developers / Locations master data — these are admin reference lists; the website derives its own filters from each project's own `category` field

## Notes

- The whole admin password system is a single shared login (no per-user roles) — appropriate for a small team, not for many separate admin accounts.
- Brochure PDFs are capped at 20MB per upload in `backend/api.php`; raise the limit there (and check your host's PHP `upload_max_filesize`/`post_max_size` settings) if you need bigger files.
