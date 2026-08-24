# Ship Iteration 2 to Hostinger — Accounts Approval Loop + Legal Docs

**Good news:** this iteration adds **NO database migrations** and **NO new PHP packages**. It's pure code (2 edited services, 1 new controller, routes, and frontend JS). So deploying is: copy files → clear caches → set live `.env`.

---

## 1. Files changed / added (paths are relative to your Laravel root on Hostinger)

**New files**
- `app/Http/Controllers/Api/LegalController.php`
- `public/assets/js/legal.js`

**Edited files**
- `app/Services/PaymentService.php`      (accounts approval → confirm booking + generate schedule + hand off to CRM)
- `app/Services/AgreementService.php`    (new `dispatchLegalPack()`)
- `routes/api.php`                       (new `legal.manage`-gated legal routes)
- `public/assets/js/app.js`              (Legal nav + ROLE_NAV + demo launcher hooks)
- `resources/views/app.blade.php`        (include legal.js; bump app.js→v39, dashboard.js→v19)

**Demo-only (optional — safe to include, remove after the demo)**
- `public/assets/js/demo-launcher.js`    (the "Launch Test Environment" role switcher)
- `public/assets/js/dashboard.js`        (inert banner code)
- `resources/views/cp.blade.php`         (only an API-base guard that is a no-op on Hostinger)

> The bundle `deploy_iteration2.tar.gz` in this folder contains all of the above with correct paths.

---

## 2. Deploy (pick ONE)

### Option A — Upload the bundle (simplest, no git)
1. Download `deploy_iteration2.tar.gz`.
2. Upload it to your Laravel root on Hostinger (same folder as `artisan`).
3. In SSH / Hostinger terminal, from that folder:
   ```bash
   tar -xzf deploy_iteration2.tar.gz
   php artisan route:clear && php artisan config:clear && php artisan view:clear && php artisan cache:clear
   php artisan optimize
   ```

### Option B — Via Git
1. Use the chat's **"Save to Github"** button to push this workspace to your repo (I cannot push to your private repo myself).
2. On Hostinger: `git pull`, then run the same `artisan` clear/optimize commands above.

**No `php artisan migrate` needed this iteration.**

---

## 3. Turn ON real Email (SMTP) — add to Hostinger `.env`
```
MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com          # or your provider
MAIL_PORT=465                          # 587 for TLS
MAIL_USERNAME=crm@yourdomain.com
MAIL_PASSWORD=your-mailbox-password
MAIL_ENCRYPTION=ssl                    # tls for 587
MAIL_FROM_ADDRESS=crm@yourdomain.com
MAIL_FROM_NAME="Central Vista Farms"
```
Then: `php artisan config:cache`. Test: trigger any stage change and confirm the email arrives.

---

## 4. Turn ON real WhatsApp (Meta Cloud API) — add to Hostinger `.env`
```
WHATSAPP_DRIVER=cloud
CLOUD_API_TOKEN=EAAG...              # permanent System User token
CLOUD_API_PHONE_ID=xxxxxxxxxxxx      # WhatsApp phone number ID
META_WABA_ID=xxxxxxxxxxxx
META_GRAPH_VERSION=v20.0
META_WEBHOOK_VERIFY_TOKEN=crm_wa_verify
META_APP_SECRET=xxxxxxxx
```
Then `php artisan config:cache`. Point your Meta webhook to `https://yourdomain/api/v1/whatsapp/webhook` (verify token `crm_wa_verify`).

### ⚠️ Your approved Meta template names MUST match these codes exactly
Outside the 24h session window the code sends **approved templates by name**. Make sure each of these exists & is **APPROVED** in your WhatsApp Manager (else those sends fail):

**Journey status templates**
`lead_acknowledgement`, `lead_collateral`, `lead_no_response`, `lead_followup`,
`site_visit_confirmation`, `site_visit_reschedule`, `site_visit_noshow`, `post_visit_followup`,
`pricing_sheet`, `negotiation`, `final_call`, `booking_confirmation`, `lead_lost_thankyou`

**Lifecycle service templates**
`booking_form_request`, `payment_received_confirmation`, `demand_letter_notification`,
`agreement_ready`, `registration_or_legal_update`, `welcome_customer`, `allotment_confirmed`,
`appointment_reminder`, `site_visit_completed_followup`, `resched`

**NEW this iteration (create + approve this one):**
`legal_documents_dispatched`   ← used by the Legal "Dispatch Legal Documents" action

> If a template name differs on Meta, either rename it on Meta to match, or tell me the exact approved names and I'll map the code to them.

---

## 5. Post-deploy smoke check (2 min)
1. Hard-refresh the CRM (Ctrl-Shift-R) so the new `app.js?v=39` loads.
2. Log in as **Legal Head** → a **"Legal Docs"** item appears in the sidebar → open a confirmed booking → **Dispatch Legal Documents** → customer gets WA+email, agreement shows `sent_for_sign`.
3. Log in as **Accounts** → approve a booking payment → confirm the customer now appears in the **CRM Head's** Collections/Bookings and an instalment schedule exists.
