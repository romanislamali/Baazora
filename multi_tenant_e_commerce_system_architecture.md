# System Architecture & Technical Specification: Multi-Tenant E-Commerce Platform

## 1. Architectural Pattern & Tenancy Model
* **Tenancy Strategy:** Shared Database with Row-Level Isolation.
* **Data Isolation:** All tenants share the core tables, and every record must include a mandatory `tenant_id` column.
* **Reasoning:** Balances low infrastructure costs with strict operational boundaries, avoiding the overhead of managing hundreds of separate databases while preventing cross-client data leaks.

## 2. Technology Stack & Infrastructure
* **Backend:** Laravel 13 (PHP 8.5) with Eloquent ORM.
* **Frontend:** Blade storefronts; Blade with Livewire for the merchant admin and platform panel. One codebase, with no separate SPA or public API at first.
* **Database:** MySQL 9.7 LTS (utilizing `JSON` columns with proper indexing for flexible schemas).
* **Caching & Queues:** Redis (used for queue workers, Redis-backed rate limiting, tenant mapping cache, and session storage).
* **Web Server / Reverse Proxy:** Caddy, which issues and renews tenant TLS certificates on demand.
* **Containerization:** Docker Compose (`caddy`, `app` (php-fpm), `worker`, `mysql`, `redis`).

## 3. Database Design & Multi-Tenancy Schema
* **Core Table Schema:**
  * `tenants` table: Stores client identification, primary subdomain, subscription status, and JSON config.
  * `domains` table: Custom domains per tenant, with a verification token. A hostname is unique only once verified, so nobody can block a domain they do not own.
  * Core tables (`users`, `orders`, `products`, `pages`, etc.): Each contains a mandatory `tenant_id` foreign key column with composite indexes.
  * References between tenant-owned tables use composite foreign keys, e.g. `(tenant_id, product_id)`, so the database itself rejects cross-tenant links.
  * `users` holds owners, staff, and customers per store, with `UNIQUE(tenant_id, email)`. Accounts are not shared between stores.
* **Row-Level Isolation:** Queries are automatically scoped via Laravel Global Scopes (`WHERE tenant_id = ?`). Scopes alone are not a guarantee, so these rules also apply:
  * With no current tenant, reads and writes of tenant-owned models throw an exception instead of touching every tenant's rows.
  * Saving, deleting, or moving another tenant's loaded model throws.
  * Queued jobs carry the tenant that dispatched them.
  * `unique` / `exists` validation uses `TenantRule`, and cached tenant data uses `TenantCache`.
  * `DB::table()`, raw SQL, `insert()`, and `upsert()` bypass the scope and must handle `tenant_id` explicitly.
  * Automated tests fail if a new table or model lacks tenant isolation.
* **Variable Products:**
  * A `product_variants` table holds one row per sellable combination, with its own SKU, price, and stock.
  * A variant's option values (e.g., `{"color": "Blue", "size": "XL"}`) are stored as `JSON` on the variant.
  * The `products.attributes` `JSON` column holds descriptive attributes only (e.g., material, warranty), indexed with generated columns / multi-valued indexes where they are filterable.

## 4. Custom Domain & Subdomain Support
The platform must seamlessly support both platform subdomains and client-owned custom domains:
* **DNS & CNAME Configuration:**
  * **Platform Subdomain:** Automatic wildcard DNS (`*.yourplatform.com`) pointing to the server IP (e.g., `client1.yourplatform.com`).
  * **Custom Domain:** Clients point a `CNAME` record (e.g., `shop.clientdomain.com`) or `A` record to the main server.
* **Caddy Routing & SSL:**
  * Caddy accepts any `Host` and forwards it to PHP-FPM.
  * Certificates are issued on the first request for a host, after Caddy asks an internal Laravel endpoint whether that host belongs to a live tenant.
  * Platform subdomains should move to one wildcard certificate (DNS challenge) before launch, because Let's Encrypt limits certificates per registered domain.
* **Domain Ownership:** The merchant adds a TXT record at `_baazora-challenge.<hostname>` containing their token. A domain serves no traffic until this is verified.
* **Tenant Resolution Middleware:**
  1. **Ingress:** Traffic hits Caddy, which forwards the `Host` header and real client IP. `X-Forwarded-*` headers from clients are not trusted.
  2. **Resolution:** Laravel middleware extracts the `Host` header and checks Redis cache (`host -> tenant_id`) with a fallback query to MySQL (`tenants.subdomain` or `domains.verified_hostname`). Unknown hosts return 404; suspended stores return 503.
  3. **Context Binding:** The resolved tenant is bound to the Laravel Service Container for the request lifecycle, which drives the Eloquent Global Scopes and tenant cache keys. Sessions are tied to the store that issued them.

## 5. Core Features & Business Logic
### Dynamic Form Generation & Validation
* **Schema Storage:** Forms are stored as JSON arrays in the database (field name, type: text/number/select, required: true/false).
* **Controller Execution:** Loop through the schema -> dynamically generate Laravel `Validator` rules -> store validated values in the `attributes` JSON column.

### Dynamic Page Builder
* **Section Storage:** Pages are defined as a collection of sections (e.g., slider, content blocks, galleries) stored as JSON: `{ slug, title, sections: [ { type: 'slider', ... } ] }`.
* **Routing:** Catch-all route (`Route::get('/{slug}', ...)`) fetches the tenant's page by slug -> parses sections -> renders via Blade templates.

### SSLCommerz Payment Gateway
* **Package:** Use `raziul/sslcommerz-laravel` for gateway interaction (review its code before adoption).
* **Merchant Accounts:** Each merchant uses their own SSLCommerz store. Credentials are encrypted per tenant, and the platform never holds or pays out merchant funds.
* **Workflow:** Initiate payment -> receive session ID -> redirect user -> IPN listener verifies the hash, then calls the SSLCommerz validation API and matches transaction ID, amount, and currency before updating order status.
* **Idempotency:** Repeated IPNs for one transaction must not change an order twice. The browser redirect never marks an order as paid. A scheduled job reconciles payments whose IPN never arrived.

## 6. Enterprise-Grade Security & Rate Limiting
The application must maintain high-level, enterprise-grade security across all layers:
* **Data Encryption (In Transit & At Rest):**
  * Enforce HTTPS/TLS 1.3 everywhere via Caddy with HSTS. HSTS omits `includeSubDomains` because merchants own the rest of their domain.
  * Encrypt sensitive database columns, backups, secrets, and Redis payloads at rest using AES-256 / Laravel encrypted model casts.
* **Strict Session Management:**
  * Store sessions in Redis with `Secure`, `HttpOnly`, and `SameSite=Lax/Strict` cookies.
  * Enforce short idle timeouts, session ID regeneration on login/privilege changes, and strict CSRF protection.
* **Secure HTTP Headers:**
  * Laravel sends the `Content-Security-Policy` with a per-request nonce, and Livewire runs in its CSP-safe mode, so `unsafe-inline` and `unsafe-eval` are never needed.
  * Configure Caddy with `Strict-Transport-Security`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and `Permissions-Policy`.
* **SQL Injection & XSS Prevention:**
  * Enforce Eloquent ORM and parameterized prepared statements across all database access; prohibit raw interpolated SQL queries and enforce strict tenant scoping and Blade output escaping.
* **DDoS Protection & Rate Limiting:**
  * Combine edge WAF/CDN DDoS mitigation with Laravel `RateLimiter`:
    * **Per visitor, per store:** 60 requests per minute per IP. Mobile customers often share an IP, so review this against real traffic before launch.
    * **Per store, all visitors:** 3,000 requests per minute, so one busy store cannot exhaust the platform.
    * **Logged-in owners and staff:** 300 requests per minute each, because Livewire screens send many small requests.
    * **Strict Routes (Auth/Payment):** 5 requests per minute per IP and email, and 30 per IP, returning `429 Too Many Requests`.
* **Regular Security Auditing:**
  * Automated dependency and container vulnerability scanning (`composer audit`, Docker image scans), SAST/DAST in CI/CD, immutable security audit logs, and periodic penetration testing.

## 7. Async Job Processing
* **Queue Driver:** Redis.
* **Use Cases:** Order confirmation emails, SMS notifications, background invoicing, custom domain SSL verification, and payment reconciliation triggers.

## 8. Commerce & Platform Decisions
Defaults for the first release. Only roles and staff permissions are built so far.

* **Cart & Checkout:** Carts are stored in MySQL, keyed to a session for guests and to the user after login, when the two are merged. Guest checkout is allowed. Prices, stock, shipping, and tax are always recalculated on the server at checkout.
* **Orders:** Each order line copies the product name, SKU, options, unit price, and tax, so later product edits never change past orders. Order status and payment status are separate fields.
* **Money:** Amounts are stored as integers in the minor unit (e.g., poisha) with a currency code. Each store has one currency, BDT by default.
* **Inventory:** Stock is reserved inside a database transaction when checkout starts, and released after 30 minutes if unpaid. If payment arrives after release, stock is re-checked; an order that cannot be filled is flagged for refund.
* **Shipping:** Merchants define zones with flat rates and an optional free-shipping threshold. Courier integrations come later.
* **Tax:** One configurable rate per store, with prices marked as tax-inclusive or exclusive. Merchants are responsible for setting the correct rate.
* **Refunds:** Full and partial refunds are started by an owner or permitted staff through the SSLCommerz refund API. Every attempt is recorded, and restocking is a separate choice.
* **Roles & Permissions:** `owner`, `staff`, and `customer`. Owners grant staff permissions per area (products, orders, refunds, pages, settings), enforced with Laravel policies. Only owners manage staff, domains, and payment credentials. Staff are invited by email and choose their own password. An existing customer account is never promoted to staff, because anyone could have registered that address first.
* **Platform Super-Admin:** Uses a separate `platform_admins` table, login guard, and panel on the central domain, with mandatory two-factor authentication. Any access to a store's data is written to the audit log.
* **Merchant Subscriptions:** Fixed monthly plans, paid to the platform's own SSLCommerz account, which is separate from merchant accounts. An unpaid store moves to `past_due` for a 7-day grace period, then to `suspended`. Its data is kept.
* **File Storage:** S3-compatible object storage with tenant-prefixed paths and generated filenames. Uploads are checked for type and size, images are re-encoded, and SVG uploads are rejected.

## 9. Production & Backups
* **Images:** Versioned application images with code and assets included, not the bind mounts used in development.
* **Release Steps:** CI runs tests, style checks, `composer audit`, and an image scan. A deploy then runs migrations and restarts the workers.
* **Data Services:** MySQL and Redis are not publicly reachable. Production secrets are never stored in the repository.
* **Backups:** Encrypted daily MySQL backups plus binary logs for point-in-time recovery, stored off the server and kept for 30 days. Restores are tested monthly.
* **Monitoring:** Alerts for errors, failed jobs, queue delay, failed payments, certificate failures, and disk space.

## 10. Build Order
1. **Tenancy core and Docker setup:** done.
2. **Login and roles:** done. Owner, staff, and customer login, per-store password reset, and staff permissions.
3. **Catalog:** products, variants, images, and dynamic forms, managed in the Livewire admin.
4. **Storefront:** product pages, page builder, and cart.
5. **Checkout:** orders, stock reservation, shipping, tax, SSLCommerz payments, and refunds.
6. **Platform:** merchant sign-up, custom domain screens, subscriptions, and the super-admin panel.
7. **Launch:** production deployment, wildcard certificate, backups, monitoring, and a penetration test.
