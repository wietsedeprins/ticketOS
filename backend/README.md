# TicketOS backend

Laravel 13 / PHP 8.4 modular monolith that serves the TicketOS REST API
(`/api/v1`). Start it with Docker from the repository root — see
[`docs/LOCAL_DEVELOPMENT.md`](../docs/LOCAL_DEVELOPMENT.md).

| Path | Purpose |
| --- | --- |
| `app/Domain/<Module>` | Domain modules (see `app/Domain/README.md`) |
| `app/Infrastructure` | Technical adapters (health checks; later PSP, storage) |
| `app/Http` | Controllers (thin), middleware, API responses |
| `app/Support` | Cross-cutting: correlation ID, logging |
| `routes/api/v1.php` | API v1 routes — keep `openapi/v1.yaml` in sync |
| `openapi/v1.yaml` | OpenAPI 3.1 contract |
| `lang/{nl,fr,en}` | API message translations |

```bash
docker compose exec app php artisan test        # MariaDB ticketos_testing + Redis
docker compose exec app ./vendor/bin/pint --test
docker compose exec app php artisan ticketos:queue-smoke
```
