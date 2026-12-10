# BOCA SMS module for the PMP (Laravel)

The redesigned patient-messaging section of the BOCA Pharmacy Group PMP, built as a Laravel package that plugs into the existing PMP. It replaces the old SMS, WhatsApp, General, Quick SMS, Rx Message, Rx SMS Log and Templates tabs.

- **Inbox:** SMS and WhatsApp in one place, a thread per patient, delivery status on every text, internal notes, assignments, linking unknown numbers to patients, masked phone numbers
- **Send:** one patient, or in bulk by prescription status, with **one text per patient** (never one per prescription) and a confirmation step
- **Pickup codes:** made automatically when a text goes out (patient initials + New York time, TAVERAS GLENNI at 3:30 PM → `GT0330`). Staff can type their own code before sending; it's marked "edited" in the inbox and Logs
- **Automations:** ready for pickup, not picked up (day 3 and day 7), after-hours reply, STOP/START/HELP
- **Templates:** English and Spanish in one template, standard `{variables}`, checks for old placeholders, a "160-character friendly" button
- **Logs:** reasons for failures, retry, CSV export
- **Dashboard:** delivery rate, failures, replies, staff response time, cost
- **Settings:** quiet hours, store hours, roles (technician, pharmacist, manager)
- **Rules everywhere:** consent, opt-outs, landlines, WhatsApp's 24-hour window, quiet hours (9 PM to 8 AM ET), a warning when a text names a medication

Look: Bootstrap 5, IBM Plex Sans (bundled, no Google Fonts needed), square corners, the BOCA header from the current PMP redrawn in high resolution (`brand/`).

Tested on Laravel 13 with PHP 8.3: every page and action, plus `php artisan sms:self-test` (19 checks, all passing). It is written to also work on Laravel 10, 11 and 12 (PHP 8.1+), but has not been run on those.

```
boca-sms-laravel/
├── packages/boca/sms/     ← the module (this is what goes into the PMP)
├── setup-demo.ps1         ← try it on your own Windows computer
├── brand/                 ← high-res BOCA logo: SVG + PNG
└── docs/screenshots/
```

---

## 1. Try it on your computer (Windows)

1. Install **Laravel Herd** from https://herd.laravel.com. It installs PHP and Composer. Close and reopen PowerShell afterwards.
2. Unzip this folder, open it in VS Code, and open the terminal (**View → Terminal**).
3. Run:
   ```
   powershell -ExecutionPolicy Bypass -File .\setup-demo.ps1
   ```
   It creates a fresh Laravel app in `demo\`, installs the module, loads sample data, runs the self-test and starts the server.
4. Open **http://127.0.0.1:8000/sms** and log in as **abdul** / **ph@rmacy01**.

Next time: `cd demo`, then `php artisan serve`.

Other sample staff use the password `demo-pass-2026`: `mchen` and `dkim` (pharmacists), `jrivera`, `sperez` and `tnguyen` (technicians), `rbanks` (manager).

Test mode is on: no texts leave your computer. They are written to `demo\storage\logs\laravel.log`, and every conversation has a box to pretend the patient replied (try STOP, START, HELP, REFILL).

Useful commands (run inside `demo\`):

| Command | What it does |
|---|---|
| `php artisan sms:seed-demo` | Reload sample data (about 260 patients, 90 days of texts). `--patients=400 --days=180` for more |
| `php artisan sms:self-test` | Check the rules without changing data |
| `php artisan sms:run-automations` | Send due automated texts once (`--loop` keeps it running) |

---

## 2. Plug it into the PMP

Ask the PMP developer to do this on a copy of the PMP first, not on the live site. Needs Laravel 10 or newer and PHP 8.1 or newer.

**Step 1: add the package.** Copy `packages/boca/sms` into the PMP project at the same path (`packages/boca/sms`), then:

```bash
composer config repositories.boca-sms path packages/boca/sms
composer require "boca/sms:^1.0"
php artisan migrate          # adds sms_* tables only; existing tables are not touched
```

**Step 2: settings in the PMP's `.env`.**

```ini
# Show the SMS pages inside the PMP's own layout (use the PMP's layout view name and its section)
SMS_LAYOUT=layouts.app
SMS_LAYOUT_SECTION=content
# The PMP already loads Bootstrap 5, jQuery, DataTables, Select2 and Font Awesome
SMS_LOAD_VENDOR_ASSETS=false
# First managers (emails or names); they assign other roles on the Settings page
SMS_MANAGERS=it@bocapharmacygroup.com
# Start in test mode; switch to twilio when ready (step 5)
SMS_DRIVER=log
SMS_TIMEZONE=America/New_York
SMS_STORE_PHONE=718-618-7878
SMS_STORE_ADDRESS="1070 Southern Blvd, Bronx, NY 10459"
```

To use the PMP's own login check, publish the config (`php artisan vendor:publish --tag=sms-config`) and set `'middleware' => ['web', 'auth']` in `config/sms.php`.

If the PMP already has roles, set `'role_resolver'` in `config/sms.php` to a function that returns `'manager'`, `'pharmacist'` or `'technician'` for a user.

**Step 3: tell the module when prescriptions change.** Wherever the PMP saves a prescription status (for example when the pharmacist verifies it), add one line:

```php
use Boca\Sms\Facades\Sms;

Sms::prescriptionStatusChanged($rx->rx_number, 'ready', [
    'pmp_id'     => $patient->id,
    'first_name' => $patient->first_name,
    'last_name'  => $patient->last_name,
    'phone'      => $patient->phone,
    'language'   => $patient->language ?? 'en',   // 'en' or 'es'
], 'Bronx · 1070 Southern Blvd');
```

Statuses: `in_process`, `ready`, `picked_up`, `out_for_delivery`, `insurance_hold`, `refill_due`. A model observer on the PMP's prescription model is the cleanest place for it.

If another system reports status changes, it can use `POST /sms/api/rx-status` with the header `X-PMP-Token` set to `SMS_PMP_TOKEN` instead.

**Step 4: run automations every minute.** Add the standard Laravel cron line on the server, if it isn't there already:

```
* * * * * cd /path/to/pmp && php artisan schedule:run >> /dev/null 2>&1
```

**Step 5: switch on real texts (Twilio).**

```ini
SMS_DRIVER=twilio
TWILIO_ACCOUNT_SID=ACxxxxxxxx
TWILIO_AUTH_TOKEN=xxxxxxxx
TWILIO_FROM_NUMBER=+17186187878
TWILIO_WHATSAPP_FROM=whatsapp:+17186187878
SMS_PUBLIC_URL=https://bocapmp.com
```

In the Twilio console, point the number's incoming-message webhook at `https://bocapmp.com/sms/webhooks/twilio/inbound`. Delivery receipts arrive at `/sms/webhooks/twilio/status` automatically. Every webhook's Twilio signature is checked.

**Step 6: link it from the menu** (`route('sms.inbox')`), run `php artisan sms:self-test`, and retire the old SMS tabs.

The old templates are not copied over automatically. Re-create the active ones from the Templates page, using `{first_name}`-style variables.

---

## 3. Where things are

| File | What it does |
|---|---|
| `src/Services/Messenger.php` | All sending rules: consent, opt-outs, WhatsApp window, STOP/START/HELP, delivery receipts, PMP sync |
| `src/Services/BulkSender.php` | Bulk sends, one text per patient |
| `src/Services/Automations.php` | Ready for pickup, reminders, scheduled texts |
| `src/Support/PickupCode.php` | Automatic pickup codes and checks on typed codes |
| `src/Support/Segments.php`, `Text.php` | Billing segments, template variables, placeholder and medication checks |
| `src/Http/Controllers/` | The pages |
| `resources/views/` | Blade templates (Bootstrap 5) |
| `resources/assets/` | CSS, JS, IBM Plex Sans, logo |
| `database/migrations/` | The `sms_*` tables |
| `config/sms.php` | Every setting, with comments |

## Pickup codes

Put `{pickup_code}` in any template or message. When the text actually goes out, it becomes the patient's two initials plus the time in New York, for example `GT0330` (first-name initial, last-name initial, 12-hour time). A text that waits for quiet hours gets the time it was really sent.

- **Edit it:** a *Pickup code* box appears under the message whenever `{pickup_code}` is in it. Leave it empty for the automatic code, or type your own (2–12 letters or numbers). **Automatic** clears it again. Bulk sends show one box per patient on the review page.
- **Format:** the time is always 12-hour with no colon (3:30 PM → `0330`). The initials are first name then last name (`GT`). If you ever need last name first (`TG`), change it in Settings → Pickup codes or set `SMS_PICKUP_CODE_ORDER=last_first` in `.env`.
- **Find it:** every code is saved with the text, so you can search Logs for `GT0330`.

## 4. Before real patients use it

- Have the PMP developer review the code and test it on a copy of the PMP.
- Sign a HIPAA Business Associate Agreement with Twilio, and complete 10DLC registration so carriers don't filter the texts.
- Keep `SMS_DEMO_LOGIN` off and never run `sms:seed-demo` on the live database (it wipes the `sms_*` tables; it refuses to run in production without `--force`).
