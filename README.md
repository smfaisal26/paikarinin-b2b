# Paikarinin.com — B2B Wholesale & Order Management

Laravel 13 (PHP 8.3+) · MySQL · Filament 5 admin panel · Sanctum REST API · Tailwind 4.

## What's built (Phase 1)

| Area | Details |
|---|---|
| Roles | Guest, Customer, Staff, Admin (`App\Enums\Role`) |
| Price visibility | Guests see products but no price. Customers must verify email (and optionally get admin approval — toggle in **Admin › সাইট সেটিংস**). |
| Pricing | `App\Services\PricingService` — base price, customer-group % discount, fixed per-group price, quantity tiers (general or per group). Lowest applicable price wins. |
| Order rules | MOQ, order multiple (step), stock check |
| Admin panel | `/admin` — products (with group prices & tiers), categories, customer groups, customers (approve / verify / resend), staff & admins, site settings. Staff can't delete or open admin-only pages. |
| API (for mobile app) | `/api/v1/...` — see below |

Roadmap: Phase 2 orders (customer + staff-on-behalf), due & credit limit, inventory movements, staff activity log, invoices. Phase 3 payments (bKash / Nagad / SSLCommerz) and couriers (Steadfast / Pathao / RedX).

## REST API v1

Auth with `Authorization: Bearer <token>`.

| Method | Path | Notes |
|---|---|---|
| POST | `/api/v1/auth/register` | name, email, phone, password, password_confirmation → token |
| POST | `/api/v1/auth/login` | email, password → token |
| GET | `/api/v1/auth/me` | current user, `can_view_prices` |
| POST | `/api/v1/auth/logout` | |
| POST | `/api/v1/auth/email/resend` | resend verification email |
| POST | `/api/v1/auth/forgot-password` | |
| GET | `/api/v1/categories` | |
| GET | `/api/v1/products?search=&category=&featured=1&per_page=` | `pricing` only contains prices when allowed |
| GET | `/api/v1/products/{slug}` | |
| GET | `/api/v1/products/{slug}/quote?qty=` | unit price, total, tiers, MOQ errors |
| GET | `/api/v1/settings` | public site info |

## Local setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # demo data + admin@paikarinin.com / ChangeMe@123
npm run build && php artisan serve
```

Demo logins (non-production seed only): `staff@paikarinin.test` / `customer@paikarinin.test`, password `password`.

## Deploying to cPanel

1. Create a MySQL database + user in cPanel, and an email account for sending mail (SMTP).
2. Upload/clone the repo **outside** `public_html` (e.g. `~/paikarinin`), then point the domain's document root to `~/paikarinin/public` (or symlink `public_html` → `public`).
3. In cPanel Terminal: `composer install --no-dev --optimize-autoloader`, copy `.env.example` → `.env`, fill `DB_*`, `MAIL_*` (`MAIL_MAILER=smtp`), set `APP_ENV=production`, `APP_DEBUG=false`, then `php artisan key:generate`.
4. `SEED_ADMIN_EMAIL=you@example.com SEED_ADMIN_PASSWORD='strong-pass' php artisan migrate --seed --force`
5. `php artisan storage:link && php artisan optimize && php artisan filament:optimize`
6. Built front-end assets are committed in `public/build`, so Node is not needed on the server.

## Tests

```bash
php artisan test
```
