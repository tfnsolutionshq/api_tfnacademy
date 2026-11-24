# TFN Academy REST API

REST API backend for **TFN Academy** (a subsidiary of TFN Solutions, Awka, Nigeria), built with Laravel 12, Sanctum, Spatie Permission (UUIDs), Pest, Pint, Larastan, and Scramble OpenAPI.

## Stack & Requirements

- PHP 8.2+ (8.3+ recommended; see `composer.json`)
- Composer 2
- SQLite (local/test default) or MySQL 8+ (production)
- Redis (recommended for cache & queues in production; `database` driver in dev)
- GD extension (for EXIF stripping on uploaded images)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan storage:link
```

Configure `.env` (see **Environment Keys** below), then migrate and seed:

```bash
php artisan migrate
php artisan db:seed
```

> **Note:** Outside `local`, `DatabaseSeeder` requires `INITIAL_SUPER_ADMIN_EMAIL` and `INITIAL_SUPER_ADMIN_PASSWORD` to be set. `PromoCodeSeeder` only runs in non-production environments.

## Key Environment Variables (`.env.example`)

| Key | Purpose |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_URL`, `FRONTEND_URL` | Application environment and CORS/URL configuration (`APP_DEBUG=false` outside local) |
| `SANCTUM_STATEFUL_DOMAINS`, `SANCTUM_EXPIRATION_MINUTES` | Sanctum domains and token lifetime (default `480` minutes / 8 hours) |
| `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database configuration |
| `QUEUE_CONNECTION`, `CACHE_STORE`, `FILESYSTEM_DISK` | Queue, cache, and private storage disk (`local` in dev, `s3` in prod) |
| `TFN_PUBLIC_MEDIA_DISK` | Disk used for intentionally public media URLs (default `public`) |
| `PAYMENT_GATEWAY`, `PAYSTACK_PUBLIC_KEY`, `PAYSTACK_SECRET_KEY`, `PAYSTACK_WEBHOOK_SECRET`, `PAYSTACK_CALLBACK_URL` | Payment gateway driver (`paystack` or `fake`) and Paystack credentials |
| `TFN_COURSE_FEE_KOBO`, `TFN_PAYMENT_WINDOW_MINUTES`, `TFN_SCHOLARSHIP_DECISION_WORKING_DAYS`, `TFN_HUB_CLOSING_TIME` | Core business defaults (`15000000`, `30`, `5`, `18:00`) |
| `TFN_BANK_NAME`, `TFN_BANK_ACCOUNT_NAME`, `TFN_BANK_ACCOUNT_NUMBER`, `TFN_WHATSAPP_NUMBER` | Bank transfer details and WhatsApp support number |
| `TFN_CONSENT_VERSION`, `TFN_HONEYPOT_FIELD`, `CAPTCHA_SECRET` | Consent tracking version, honeypot field (`website`), optional CAPTCHA secret |
| `TFN_MAILBOX_*` (`ADMISSIONS`, `CONTACT`, `CORPORATE`, `CONSULTATIONS`, `CAREERS`, `HUB`) | Internal alert notification mailboxes |
| `INITIAL_SUPER_ADMIN_EMAIL`, `INITIAL_SUPER_ADMIN_PASSWORD` | Initial `super-admin` account seeded by `DatabaseSeeder` |

## Background Workers & Scheduler

Run the queue worker to process notifications, webhooks, and receipts:

```bash
php artisan queue:work --tries=3 --backoff=10
```

Configure the Laravel scheduler cron entry (runs `payments:expire-windows` and `blog:publish-scheduled` every minute):

```cron
* * * * * cd /path/to/tfn_academy && php artisan schedule:run >> /dev/null 2>&1
```

## Quality Checks & Tests

```bash
# Run full Pest test suite
php artisan test

# Check code style (PSR-12 via Laravel Pint)
./vendor/bin/pint --test

# Run static analysis (Larastan level 6)
./vendor/bin/phpstan analyse

# Audit composer dependencies
composer audit
```

## API Documentation (OpenAPI)

- Interactive docs (when enabled): `/docs/api`
- Exported OpenAPI 3.1 JSON specification: `docs/openapi.json`

Regenerate `docs/openapi.json` after route or resource changes:

```bash
php artisan scramble:export --path=docs/openapi.json
```
