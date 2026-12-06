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

### Phase 2 — Orders

| Area | Details |
|---|---|
| Customer ordering | Session cart → checkout (website) or `POST /api/v1/orders` (app). Same rules everywhere via `App\Services\OrderService`. |
| Staff ordering | **Admin › অর্ডার › কাস্টমারের পক্ষে অর্ডার** — any customer (even unverified), optional discount & delivery charge override. |
| Order control | Status flow pending → confirmed → processing → shipped → delivered (or cancelled; cancelling restores stock). Orders are never edited or deleted freely. |
| Due & credit | Each order tracks paid / due. Record partial payments (cash, bKash, Nagad, bank…). Credit ("বাকিতে") orders are blocked once due + order total exceeds the customer's credit limit. |
| Inventory | Every stock change is a `stock_movements` row (order, cancel, purchase, adjustment, return, damage). Adjust from the product list. Low-stock filter + dashboard card. |
| Staff activity | `activity_logs`: logins, orders, status changes, payments, and every product/customer/category/group/settings change by staff or admin, with old → new values. Admin-only. |
| Invoices | Printable invoice for every order (`/orders/{number}/invoice`) — print or "Save as PDF" from the browser. |
| Settings | Enabled payment methods, delivery charge inside/outside Dhaka, minimum order amount, low-stock threshold, invoice note. |

### Phase 3 — Steadfast courier (payment: COD only for now)

1. **Admin › সাইট সেটিংস › কুরিয়ার: Steadfast** — turn it on and paste the API Key and Secret Key from the Steadfast merchant panel. Keys are encrypted in the database and never shown again (leave blank to keep).
2. Click **Steadfast কানেকশন টেস্ট** (shows your Steadfast balance).
3. Click **নতুন Webhook টোকেন**, then in the Steadfast panel set the webhook URL (`https://<your-domain>/api/webhooks/steadfast`) and that Bearer token.
4. On a confirmed order: **Steadfast-এ পাঠান** (COD defaults to the order's due). Or select many orders in the list → bulk send. The order becomes "shipped" and gets a tracking code.
5. Status updates come by webhook (or **কুরিয়ার স্ট্যাটাস আপডেট**). On delivered / partial delivered the order is marked delivered and the collected COD is recorded as a payment (toggle in settings). Returns/cancellations are only flagged — cancel the order yourself so stock is restored after checking the parcel.

Customers see the Steadfast status and a tracking link on their order page and in the API (`courier.tracking_url`).

Payment methods default to **COD only**; credit and others can be switched on in settings. Gateways (bKash / Nagad / SSLCommerz) and other couriers can be added later the same way (`app/Services/Courier`).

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
| GET | `/api/v1/orders/options` | enabled payment methods, delivery charges (verified users) |
| GET | `/api/v1/orders` | my orders + `meta.outstanding_due`, `available_credit` |
| POST | `/api/v1/orders` | `items[{product_id, quantity}]`, shipping_*, payment_method |
| GET | `/api/v1/orders/{order_number}` | |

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
