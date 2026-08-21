# Agrocorp CRM — Hostinger Deployment Manual (Terminal / SSH)

Stack: **Laravel 11 · PHP 8.2+ · MySQL · Blade + vanilla JS**. No build step (no npm/React).
Assumes Hostinger plan with **SSH access** (VPS or Business/Cloud). Run everything over SSH.

---

## 0. Prerequisites (one-time, in hPanel)
1. Create a **MySQL database** + user (hPanel → Databases → MySQL). Note DB name, user, password, host.
2. Point your **domain** at the hosting. Note the site path, usually `~/domains/YOURDOMAIN/`.
3. Ensure PHP is **8.2+** (hPanel → PHP Configuration). Enable extensions: `pdo_mysql, mbstring, openssl, tokenizer, xml, ctype, json, bcmath, fileinfo, curl, gd`.
4. Enable **SSH** (hPanel → Advanced → SSH Access) and note host/port/user.

```bash
ssh -p <PORT> <USER>@<HOST>
php -v            # confirm 8.2+
which composer || curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
```

---

## 1. Get the code onto the server
Option A — Git (recommended):
```bash
cd ~/domains/YOURDOMAIN/
git clone <YOUR_REPO_URL> app
cd app/laravel-crm       # project root (the folder with artisan)
```
Option B — Upload a zip via SFTP, then `unzip` into `~/domains/YOURDOMAIN/app`.

> The Laravel project root is the folder containing `artisan`, `composer.json`, `public/`.

---

## 2. Install PHP dependencies
```bash
composer install --no-dev --optimize-autoloader
```

---

## 3. Configure the environment (`.env`)
```bash
cp .env.example .env    # if present; otherwise create .env
nano .env
```
Set at minimum:
```
APP_NAME="Agrocorp CRM"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOURDOMAIN
APP_TIMEZONE=Asia/Kolkata
PUBLIC_API_PREFIX=/api/v1          # IMPORTANT on Hostinger (native /api works)

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=<your_db>
DB_USERNAME=<your_db_user>
DB_PASSWORD=<your_db_pass>

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=public

# Email (Hostinger mailbox or Gmail/Resend SMTP)
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=<mailbox@yourdomain>
MAIL_PASSWORD=<mailbox_password>
MAIL_FROM_ADDRESS=<mailbox@yourdomain>
MAIL_FROM_NAME="Agrocorp"

# WhatsApp (Meta Cloud API) — flip to live
WHATSAPP_DRIVER=cloud
CLOUD_API_TOKEN=<meta_permanent_token>
CLOUD_API_PHONE_ID=<meta_phone_number_id>

# Secrets for webhooks / cron endpoint
WEBHOOK_SECRET=<random_long_string>
WEBHOOK_CRON_SECRET=<random_long_string>
```
Generate a **fresh** app key (do NOT reuse the preview key):
```bash
php artisan key:generate
```

> Integrations (WhatsApp/Email/Mcube/Lead Ads) can also be entered later inside the app under **Integrations Hub** — those DB values override `.env`.

---

## 4. Database — migrate & seed
```bash
php artisan migrate --force
php artisan db:seed --force        # roles, permissions, lead journey, forms, reminder windows, demo users
```
> `--force` is required in production. Seeding creates the role logins (see `/app/memory/test_credentials.md`) — **change those passwords** after first login.

---

## 5. Storage, caches & permissions
```bash
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache

chmod -R 775 storage bootstrap/cache
# if needed: chown -R $USER:www-data storage bootstrap/cache
```
> After any future `.env` change, re-run `php artisan config:cache` (or `config:clear`).

---

## 6. Point the web root at `public/`
The domain **document root must be `.../app/laravel-crm/public`**.
- hPanel → Websites → your domain → change **document root** to `.../app/laravel-crm/public`, **or**
- symlink: `ln -s ~/domains/YOURDOMAIN/app/laravel-crm/public ~/domains/YOURDOMAIN/public_html` (adjust to your setup).

Laravel already ships `public/.htaccess`. Confirm `mod_rewrite` is on. Then browse `https://YOURDOMAIN` → the login page should load.

---

## 7. Scheduler (REQUIRED for nurture + reminders) ⚠️
The 3-day WhatsApp nurture, site-visit reminders and payment reminders only fire if the scheduler runs.
Add ONE cron in hPanel → Advanced → Cron Jobs (or `crontab -e`):
```
* * * * * cd ~/domains/YOURDOMAIN/app/laravel-crm && php artisan schedule:run >> /dev/null 2>&1
```
This drives: `crm:reminders` (every 5 min), `crm:engagement-nudge` (hourly), `crm:automation`, `crm:email-scheduled`, `wa:campaigns:dispatch`, etc.

---

## 8. Queue worker (emails/campaigns use the DB queue)
Simplest on shared hosting — add a cron that keeps a worker alive:
```
* * * * * cd ~/domains/YOURDOMAIN/app/laravel-crm && php artisan queue:work --stop-when-empty --tries=3 >> storage/logs/queue.log 2>&1
```
On a VPS, prefer a Supervisor program running `php artisan queue:work`.
> Alternative (no worker): set `QUEUE_CONNECTION=sync` in `.env` — jobs run inline. Fine for a demo, not ideal at scale.

---

## 9. Point Meta webhooks at Hostinger (WhatsApp + Lead Ads)
In Meta Business / App dashboard, set callback URLs to your domain:
- WhatsApp inbound: `https://YOURDOMAIN/api/v1/webhooks/whatsapp`
- Meta Lead Ads:    `https://YOURDOMAIN/api/v1/webhooks/meta-leads`
Verify token = your `WEBHOOK_SECRET`. Then in the app: **Integrations → WhatsApp → Sync templates** (after your 23 templates are Approved).

---

## 10. Post-deploy smoke test (terminal)
```bash
# health: login page
curl -I https://YOURDOMAIN                       # expect 200

# API login (native /api/v1 on Hostinger)
curl -s -X POST https://YOURDOMAIN/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@crm.local","password":"Admin@12345"}'

# public enquiry form (lead capture)
curl -I https://YOURDOMAIN/enquiry                # expect 200
```
Then in the browser: log in as Admin → create a project + inventory → submit `/enquiry` → confirm the lead lands on a BDE with the popup.

---

## 11. Go-live checklist
- [ ] Fresh `APP_KEY`, `APP_DEBUG=false`, correct `APP_URL`, `PUBLIC_API_PREFIX=/api/v1`
- [ ] `migrate --force` + `db:seed --force` ran clean
- [ ] Web root = `public/`, HTTPS working
- [ ] Cron `schedule:run` every minute installed
- [ ] Queue worker running (or `QUEUE_CONNECTION=sync`)
- [ ] `WHATSAPP_DRIVER=cloud` + Meta token/phone id set; 23 templates Approved + synced
- [ ] Meta webhook URLs updated to the domain
- [ ] SMTP tested (send a real email)
- [ ] Default seeded passwords changed

---

## Updating later (redeploy)
```bash
cd ~/domains/YOURDOMAIN/app/laravel-crm
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```
