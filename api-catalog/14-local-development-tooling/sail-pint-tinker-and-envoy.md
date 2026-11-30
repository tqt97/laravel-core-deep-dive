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

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by sail pint tinker and envoy. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến the failure boundary of sail pint tinker and envoy. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của sail pint tinker and envoy là the state transition and correlation evidence for sail pint tinker and envoy. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
