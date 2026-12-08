# ecostore-panel — المخازن الاقتصادية

Laravel 12 + Filament v4 admin panel **and** the customer-facing API for both the
new website (`storeseco-web`) and the new mobile app (`storeseco11-dev`). This is
the single backend both of them talk to. It's also replacing an older
WordPress/WooCommerce stack that a *different*, still-live production app
(`storeseco11`, no `-dev` suffix) still depends on — see "Migration context" below.

## Architecture at a glance

- **Admin panel**: Filament v4 resources under `app/Filament/`. Arabic-first UI
  (labels, nav groups). Roles via Filament Shield — **production's real roles
  are `super_admin`, `الموصل` (driver), `فاحص المنتجات` (product/QC inspector),
  `قسم الطلبات` (orders dept)**, confirmed live 2026-10-31 — not
  `موظف منتجات`/`موظف طلبات`, which only exist on local dev DBs seeded
  independently and don't reflect production. Any code that looks up a role
  by name (e.g. `Order::notifyStaff()`) must be verified against production's
  actual Shield roles table directly, not assumed from local data or this
  file — filter candidate names to ones that actually exist before querying
  (`User::role()` throws `RoleDoesNotExist` if even one name in the list is
  missing). Adding a new Resource/Page needs `shield:generate` rerun.
- **Customer API**: `routes/api.php`, mostly under `app/Http/Controllers/Api/`.
  Two generations of product endpoints exist side by side:
  - `Api\V2\ProductController` / `CategoryController` / `BrandController` — the
    real, current one. Products/categories/brands/tags are native Eloquent
    models now, not WooCommerce proxies.
  - A handful of `Api\CustomerController` methods (`getOrder`,
    `updateOrderItems`, `cancelOrder`) are explicitly **legacy-only**, scoped to
    orders that still carry a `woo_order_id` from the original WooCommerce
    migration. Don't extend these for new (native) order flows — see below.
- **Orders**: native orders go through `Api\OrderController` (`/paymob-orders/*`
  routes) — nothing to do with WooCommerce despite the URL prefix being a
  historical artifact of the payment gateway, not the data source.
- **Auth**: `CustomerAuthToken` (phone-keyed bearer token issued at OTP
  verification) + the `AuthorizesCustomer` trait's `authorizeCustomerPhone()` /
  `authorizeCustomer()` — strict: no token means 401, for *every*
  customer-scoped endpoint (addresses, orders, wallet, profile, FCM token).
  The old "lenient" (no token → let through) variants were removed on
  2026-10-05 after they were confirmed to expose every order and customer by
  sequential id. Single-order reads (status/detail/cancel) use
  `authorizeOrderAccess()`: the order's own `access_key` (returned only from
  `/paymob-orders/create`, sent back as `X-Order-Key` or `?key=`) *or* the
  owner's token — that's how the website's guest confirmation page works. Resolve identity by **phone**, not by a numeric customer id passed in
  the URL/body — a customer's own claimed id is never trustworthy proof of
  anything by itself.

## Hard rule: never trust the client for money

This came up twice this session as real, shipped bugs, not hypotheticals:
- Discount/total were fully client-supplied in `OrderController::create()` until
  fixed — a tampered request could set any discount/total.
- `delivery_fee`/`cod_fee` had the exact same problem, fixed right after.

**Every price, discount, and fee charged through `/paymob-orders/create` is
recomputed from the catalog/coupon/zone/branch config server-side, never taken
from the request body.** If you add a new chargeable field, it needs the same
treatment: compute it from real data (`Product`, `Coupon::resolveForOrder()`,
`DeliveryZone`, `AppSetting`), and only use `$request->...` for *non-money*
fields (name, address, notes, etc.).

## Cross-repo relationships

- **storeseco-web** (Next.js) and **storeseco11-dev** (Flutter, dev flavor) both
  call this API. When you change a response shape or a route's required params,
  grep both of those repos for the endpoint before considering the change done
  — this session shipped more than one regression exactly this way (e.g. fixing
  `GET /paymob-orders` to use `phone` instead of a broken `customer_id` check
  broke the website's caller until it was updated too).
- **Deploy target**: a single Alibaba Cloud server runs this repo, the website,
  and the queue worker via PM2. `.env` secrets live only on the server, never in
  git. No local PHP/Composer is available in this dev environment — validate
  changes with `php -l`, and prefer testing real logic via `php artisan tinker`
  directly on the server (scp a script starting with `<?php`, then
  `php artisan tinker --execute='require "/tmp/file.php";'` — a file missing the
  `<?php` tag gets echoed literally instead of executed).
- **The queue worker must run as `www-data`**, not the deploy user — a past
  mismatch silently broke every export/download (PHP-FPM couldn't read files the
  queue worker wrote as a different Linux user).
- **`php artisan optimize:clear` (and anything else that recompiles Blade views
  or config cache) must run as `www-data`**, not `deploy` — `sudo -u www-data
  php artisan optimize:clear`. `storage/` and `bootstrap/cache/` are
  `www-data:www-data` with the setgid bit, so a file `deploy` creates there
  still gets the right *group* — but `touch()`'s underlying `utime()` syscall
  needs the caller to actually *own* the file (write permission via group
  membership isn't enough), so the live site (running as `www-data`) can't
  refresh a compiled view's mtime once it's owned by `deploy`, and silently
  500s with "Utime failed: Operation not permitted" on every request touching
  that view. Hit twice (2026-10-11, 2026-10-20) from running `optimize:clear`
  as `deploy` after a routine deploy; `sudo chown -R www-data:www-data storage
  bootstrap/cache` fixes it after the fact, but running as `www-data` from the
  start avoids it ever recurring.
- **The queue worker (pm2 `ecostore-queue`) must be restarted on every deploy
  that changes any code a queued job touches** — which in practice means
  almost any deploy, since `Exporter`/`Importer` classes, notification
  classes, model observers, etc. all run inside it. PHP can't hot-reload a
  class once loaded, so a long-lived worker process (this one had been up 18
  days, since 2026-09-29) keeps executing the *old* version of any class it
  already loaded, forever, even though `git pull` + every cache-clear command
  succeeds. Found 2026-10-20: `ProductExporter::getColumns()` gained a
  `name_en` column on 2026-10-14 (commit `11ab582`) — the web process (fresh
  PHP-FPM worker per request) built the export's column map with it, but the
  already-running queue worker's in-memory `ProductExporter` class predated
  that commit, so `Exporter::__invoke()` (vendor code) tried
  `$columns['name_en']` against its *stale* cached column list and threw
  `Undefined array key "name_en"` on literally every row — export always
  "completed" with `successful_rows = 0` and no visible error to the user.
  Fix: `pm2 restart ecostore-queue` after every deploy, not just ones you
  think touch queue-related code.

## Server capacity

Upgraded 2026-10-24: `storeseco-prod-02` (Alibaba Cloud, SAU/Riyadh) went
from `ecs.c9i.large` (2 vCPU / 4 GiB) to `ecs.g9i.large` (2 vCPU / 8 GiB) —
pure RAM upgrade, same CPU, because load average was consistently near 0
while `pm.max_children` was already capped at 5 purely to protect the old
4GiB — that was the real bottleneck, not CPU. Raised
`/etc/php/8.3/fpm/pool.d/www.conf` to `pm.max_children = 20`,
`pm.start_servers = 4`, `pm.min_spare_servers = 2`, `pm.max_spare_servers = 6`
to actually use the new headroom. If CPU ever becomes the real constraint
(load average sustained near 2.0, not just RAM pressure), that's a separate
upgrade — don't bundle them.

## Open security item: PHP2Shell (CVE-2026-109618 / CVE-2026-109619)

Disclosed 2026-10-21 — unauthenticated RCE, CVSS 9.2, affects every PHP
install below 8.5.12 / 8.4.27 / **8.3.36** / 8.2.35. This server ran 8.3.6.
As of 2026-10-22 `apt` on this box (Ubuntu 24.04 `noble-security`) still has
no patched `php8.3-fpm` package — Canonical hasn't backported it yet.

**Applied as a stopgap** (not a full fix) in `/etc/php/8.3/fpm/pool.d/www.conf`
and `/etc/php/8.3/fpm/php.ini`, then restarted `php8.3-fpm`:
- `php_admin_value[memory_limit] = -1` and `php_admin_value[post_max_size] = 32M`
  (admin_value so the app can't override it — mitigates CVE-2026-109618).
- `session.upload_progress.enabled = 0` in the server-level ini, not `.user.ini`
  (has to apply before request parsing — mitigates CVE-2026-109619).
- Backups of both files saved alongside as `*.bak-20261022`.

**Next session: check `apt list --upgradable | grep php` first thing.** The
moment Ubuntu ships `8.3.36`, `apt upgrade` it and restart `php8.3-fpm` —
these mitigations only block the specific demonstrated attack paths, not the
underlying bug.

**Not covered by any of this**: `api.storeseco.com` (the *old* production
app's backend, on Hostinger, WordPress — a completely separate server from
this one) also runs PHP and was never checked or patched this session. No
credentials for it were available here — someone with Hostinger access needs
to check it directly.

## Migration context (still relevant)

`api.storeseco.com` is a **separate, currently-live production server** that the
old Flutter app (`storeseco11`) still depends on, backed by the original
WordPress/WooCommerce stack. This repo and `storeseco-web`/`storeseco11-dev` are
the replacement, not yet cut over. Don't assume `storeseco.com` DNS points here
yet — deep links, App Links, and anything depending on the domain itself won't
resolve until that migration happens.

## Workflow

1. Edit locally, lint with `php -l` (no local Composer/PHPUnit available).
2. `git commit` with a message that explains *why*, not just what — this file
   and commit history are the only persistent memory an agent has across
   sessions; a vague message is a dead end for whoever (human or AI) reads it
   next.
3. `git push`.
4. Deploy: scp the changed files to the server (or `git pull` there) and run
   the relevant `sudo -u www-data php artisan optimize:clear` / `migrate
   --force` (migrations can run as `deploy`; anything touching the Blade/config
   cache must run as `www-data` — see the ownership note above), **then `pm2
   restart ecostore-queue`** — every time, not just when the change looks
   queue-related (see the stale-worker note above).
5. For anything money/auth-related, write a disposable tinker test script that
   exercises the real logic against live data, run it, then clean up any test
   rows it created — "looks correct" and "verified live" are treated as
   different claims in this project's history; only make the second one.
