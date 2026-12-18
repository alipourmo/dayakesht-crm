# cPanel deployment — easy step-by-step

Audience: this guide assumes no prior cPanel experience. Follow it top to bottom and you will have the سامانه running on your own hosting.

**Reality check first.** The code has been statically verified (syntax, schema, unit tests) but it has **not** run on a live MySQL yet. So: deploy first on a **subdomain or spare directory** (a "staging" copy), run the checklist in Step 7, then point your real domain/subdomain at the working copy.

Time required: about 30–45 minutes.

---

## Step 0 — What you need before starting

- cPanel login for your hosting account (from your provider).
- A domain or subdomain you control, e.g. `panel.dayakesht.ir`.
- PHP **8.2 or newer** on the host (most cPanels can select this — see Step 3).
- The project files. Two options:
  - **Option A (easy):** a ZIP download of the branch from GitHub:
    `https://github.com/alipourmo/dayakesht-crm/archive/refs/heads/arena/a058f6a4-dayakesht-crm.zip`
    (or better: merge the branch to `main` first, then use the `main.zip` link).
  - **Option B (git):** if your cPanel has "Git Version Control", point it at the repository.
- A computer with an **internet connection and Composer** (https://getcomposer.org/) if your server doesn't run Composer itself. Check: `composer --version` in a terminal. If missing, install it on your own computer just for this task.

---

## Step 1 — Build the upload package on your computer

1. Unzip the downloaded repo (or `git clone` it), open a terminal in the project root.
2. Run:
   ```
   composer install --no-dev --optimize-autoloader
   ```
   This creates the `vendor/` folder (PDF and Excel libraries). Without this step the panel still works, but PDF/Excel export falls back to browser print/CSV.
3. The folder you will upload contains everything **except** `.git/` and any `.env` you may have created locally. Do not upload `.git` — it wastes space and leaks history.
4. Zip that folder or upload it as-is.

---

## Step 2 — Create the database in cPanel

1. Log into cPanel → **MySQL® Database Wizard**.
2. **Step 1/4:** create a database named e.g. `dayakesht_panel`.
3. **Step 2/4:** create a user named e.g. `dayakesht_user` with a **strong** password (save it in your password manager — never in a file you upload).
4. **Step 3/4:** tick **ALL PRIVILEGES** → Make Changes.
5. Note down: database name, username, password. Host is almost always `localhost`.

---

## Step 3 — Point the subdomain at the app (the clean way)

Recommended when creating/editing the **subdomain**:

1. cPanel → **Domains** → **Create A New Domain**.
2. Domain: `panel.dayakesht.ir`.
3. **Untick** "Share document root (/public_html)".
4. Set Document Root to: `/home/YOURCPCAINERUSERNAME/dayakesht-panel/public`
   (find "YOURCPCAINERUSERNAME" in the top-right of cPanel).
5. Create the subdomain.

**If your host does not let you set a custom document root**, see "Plan B" at the end of this guide — it is more manual but equally safe.

Then: cPanel → **MultiPHP Manager** → select `panel.dayakesht.ir` → set PHP version **8.2+**. If cPanel offers "Select PHP Version → Extensions", enable: `pdo_mysql`, `mbstring`, `json`, `fileinfo`, `zip`, `gd`, `intl`.

---

## Step 4 — Upload the files

Using cPanel → **File Manager** → root folder (the folder containing `public_html`):

1. Upload your ZIP to `/home/YOURCPCAINERUSERNAME/` and **Extract** it.
2. Rename the extracted folder to `dayakesht-panel` so the path is exactly:
   `/home/YOURCPCAINERUSERNAME/dayakesht-panel`
3. Inside `dayakesht-panel/storage`, ensure these folders exist and are writable:
   `logs`, `exports`, `private-uploads`, `invoices`, `cache`
   Right-click each → **Change Permissions** → `755` (or tick "Write" for group/owner). 755 is enough on almost every shared host because PHP runs as you.
4. Do **not** put your `dayakesht-panel` folder inside `public_html` — doing so would expose `config/` and `.env`.

---

## Step 5 — Enable HTTPS

1. cPanel → **SSL/TLS Status** → tick `panel.dayakesht.ir` → **Run AutoSSL**.
2. If AutoSSL is unavailable, enable an existing Let's Encrypt certificate for the domain instead.
3. The app forces HTTPS automatically (`APP_FORCE_HTTPS=true` is written by the installer).

---

## Step 6 — Run the installer

1. Open `https://panel.dayakesht.ir/install.php` in your browser.
2. Fill in:
   - Database host: `localhost`, Port: `3306`
   - Database name / user / password from Step 2
   - سامانه URL: `https://panel.dayakesht.ir` (must start with `https://`)
   - مدیر کل: your name, username, email, and a password of **at least 12 characters** (save it safely).
3. Click **نصب و ایجاد ساختار دیتابیس** (Install and create the database).
4. The installer: writes `.env`, creates the tables, seeds roles/permissions/chart-of-accounts/units/price lists/sequences, creates your admin account, locks itself, and redirects you to the login page with a success message.
5. If you see an error:
   - "اتصال به پایگاه داده..." → check DB name/user/password, and that all privileges were granted.
   - The installer deletes `.env` on failure automatically, so fixing the cause and re-running is safe. If tables were partially created, either delete them in phpMyAdmin or create a **new** empty database and use it.

**CLI alternative** (if you have SSH/Terminal access on cPanel → **Terminal**):

```
cd /home/YOURCPCAINERUSERNAME/dayakesht-panel
cp .env.example .env   # then edit .env with real values
php database/migrate.php --admin-name='مدیر سامانه' --admin-username='admin' \
  --admin-email='you@example.com' --admin-password='strong-12+-char-password'
```

---

## Step 7 — First login and smoke test (do this before real use)

1. Log in at `https://panel.dayakesht.ir/login`.
2. Go to **تنظیمات** (Settings) and enter the **real** company legal information: legal name, registration number, national ID, address, phone, logo, invoice footer. These ship empty on purpose — do not leave placeholder legal data in the system.
3. Create yourself a normal user with a role (e.g., حسابدار). Don't use the admin account for daily work.
4. Create one test customer, one product + variant, and a **draft** invoice; issue it; then check:
   - the invoice shows a number and status «صادر شده»;
   - **دفتر حساب** (Accounting) shows the balanced journal entry;
   - register a test receipt against it and see the invoice status flip to تسویه شده;
   - press **چاپ** and confirm the Persian PDF looks right.
5. Delete these test documents? You **cannot** delete issued documents (by design). Create them, then cancel via «لغو با سند معکوس» — which itself proves the correction flow works. If you want a pristine start, reinstall on a fresh database instead.

---

## Step 8 — Cron jobs (certificates, reminders, nightly backups)

Required for cheque reminders, consultation follow-up reminders and nightly backups. Follow-up reminders are internal only, at most once per eligible open follow-up per local calendar day after its due date; they require the responsible user to be active and retain consultation and notification viewing permissions. Monitor cron logs and test on staging before enabling production.

cPanel → **Cron Jobs** → add two jobs (replace `YOURCPCAINERUSERNAME`):

```
*/15 * * * *  /usr/local/bin/php /home/YOURCPCAINERUSERNAME/dayakesht-panel/cron/notifications.php >> /home/YOURCPCAINERUSERNAME/dayakesht-panel/storage/logs/cron.log 2>&1
30 2 * * *    /usr/local/bin/php /home/YOURCPCAINERUSERNAME/dayakesht-panel/cron/backup.php        >> /home/YOURCPCAINERUSERNAME/dayakesht-panel/storage/logs/cron.log 2>&1
```

- The absolute PHP path varies by host. Common values: `/usr/local/bin/php`, `/opt/cpanel/ea-php82/root/usr/bin/php`. Check "cPanel → MultiPHP" or ask support; wrong path = job silently fails, so check `storage/logs/cron.log` the next day.
- Backups are written to `storage/exports/` and the last **14** are kept automatically.
- **Download at least one backup** to your computer/cloud storage weekly. A backup that lives only on the same dying host is not a backup.

---

## Step 9 — Going live

- If you deployed to a staging subdomain, repeat Steps 4–6 on the real subdomain (or change the staging subdomain's document root), then re-run the checklist in Step 7.
- Tell users the URL, their accounts, and that amounts are entered in **تومان** while reports show تومان too (stored in ریال internally).
- Keep `.env` private forever: never email it, never put it in a shared folder, never commit it.
- To update the app later: download the new code, overwrite the files (keep your `.env` and `storage/`), and if a new migration file appeared, run `php database/migrate.php`. Migrations are versioned and won't re-run.

---

## Plan B — when you cannot set a custom document root

If cPanel forces the document root of the subdomain to be `public_html/<subdomain>`:

1. Upload the project to `/home/YOURCPCAINERUSERNAME/dayakesht-panel/` (same as before).
2. Copy the **contents** of `dayakesht-panel/public/` into `public_html/<subdomain>/`.
3. Edit `public_html/<subdomain>/index.php` and `install.php`: replace
   `$basePath = dirname(__DIR__);` with
   `$basePath = '/home/YOURCPCAINERUSERNAME/dayakesht-panel';`
4. Ensure `config/`, `.env`, `storage/` remain **outside** `public_html`. Visit `https://YOURSUBDOMAIN/.` and confirm you cannot download `.env` (you should get 404/403).

---

## Troubleshooting quick map

| Symptom | Most likely cause | Fix |
|---|---|---|
| 500 error / blank page | wrong PHP version, missing extension, or bad `.env` | MultiPHP → 8.2+, enable extensions, check `storage/logs/app.log` |
| 404 on all pages | document root not `.../public`, or rewrite off | Step 3; ensure `mod_rewrite` is enabled (ask host) |
| "نصب قبلاً انجام شده" | `.env` or `storage/.installed` exists | installer already ran; delete neither unless reinstalling |
| Can't log in | wrong DB credentials, or users table empty | re-check Step 2; create admin via CLI migrate command |
| PDF/Excel fails | `vendor/` missing | run Step 1 on your computer, re-upload `vendor/` |
| Cron does nothing | wrong PHP path in cron | ask host for the CLI PHP path; check cron.log |
| Uploads rejected | file > 8 MB, or storage not writable | lower file size, chmod 755/775 storage folders |

**Rollback safety:** before any re-install or restore, download a backup from **پشتیبان‌گیری** first. The restore function requires typing `بازیابی` and auto-creates a pre-restore backup — but download one yourself too.
