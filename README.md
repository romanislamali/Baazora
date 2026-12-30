# Baazora

Multi-tenant e-commerce platform. One Laravel application serves many stores, separated by `tenant_id`. See the [architecture specification](multi_tenant_e_commerce_system_architecture.md).

## Run locally

Requires only Docker.

```sh
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm app php artisan key:generate
docker compose run --rm node npm install --ignore-scripts
docker compose run --rm node npm run build
docker compose up -d
docker compose exec app php artisan migrate --seed
```

- Platform: http://baazora.localhost:8080
- Sample stores: http://demo.baazora.localhost:8080 and http://second.baazora.localhost:8080

Both sample stores have an owner login: `owner@example.com` / `password`. Emails are written to `storage/logs/laravel.log`.

Rebuild assets after changing views or CSS, and run `docker compose restart worker` after changing code used by queued jobs.

If your host user ID is not 1000, set `APP_UID` and `APP_GID` in `.env` before building.

## Test

```sh
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
```

Tests use a separate `baazora_test` database.

## Adding tenant-owned data

1. Give the table a required `tenant_id` foreign key and an index that starts with it.
2. Use composite foreign keys, such as `(tenant_id, product_id)`, to reference other tenant-owned tables.
3. Add the `BelongsToTenant` trait to the model.
4. Validate with `TenantRule::unique()` and `TenantRule::exists()`, and cache with `TenantCache`.

Outside a web request or queued job, choose the tenant explicitly with `app(TenantContext::class)->run($tenant, ...)`. Tenant data accessed without one throws an exception.
