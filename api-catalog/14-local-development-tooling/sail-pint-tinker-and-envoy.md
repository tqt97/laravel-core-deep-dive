# Sail, Pint, Tinker và Envoy

## Phân biệt vai trò

`vendor/bin/sail` là wrapper cho Docker Compose/local services. `php artisan tinker` là REPL của app đã boot; `Pint` là formatter dựa trên PHP-CS-Fixer; `Envoy` là task runner qua SSH. Chúng không cùng một execution boundary.

## Safe usage

- Sail: pin image/extension, healthcheck dependency, volume permission và seed data riêng.
- Tinker: không chạy input user thật hoặc mutation production; ghi rõ model scope/transaction.
- Pint: chạy trước test/CI, nhưng formatter không phân tích semantics.
- Envoy: task phải idempotent, có `run`/`rollback`/lock và không log secret.

## Reproducibility

Ghi PHP/Laravel/package version, Docker image, database/cache driver và command exact. “Chạy được trên Sail” không chứng minh production host, network, supervisor hoặc cloud provider có cùng behavior.
