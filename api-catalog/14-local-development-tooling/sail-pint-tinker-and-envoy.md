# Sail, Pint, Tinker và Envoy

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; Docker image, host, SSH và deployment topology cần kiểm chứng runtime.

> [!IMPORTANT]
> Sail là local container wrapper, Pint là formatter, Tinker là application REPL và Envoy là remote task orchestrator. Chúng có execution boundary khác nhau.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Process và code quality](#process-va-code-quality)
- [Application inspection](#application-inspection)
- [Remote orchestration](#remote-orchestration)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/tool | Contract | Rủi ro chính |
| --- | --- | --- |
| `vendor/bin/sail` | Chạy app/service trong Docker Compose local | Không phải production parity guarantee |
| `Process::run()` | Chạy child process và đọc result | Host/container context, timeout, output, secret |
| `vendor/bin/pint --test` | Kiểm tra formatting | Không kiểm tra behavior/security/architecture |
| `php artisan tinker` | REPL boot application để inspect/mutate | Side effect thật, không tự reproducible |
| `@task` / `@story` | Orchestrate remote shell steps | Idempotency, lock, rollback, secret hygiene |

## Process và code quality

#### `vendor/bin/sail`

```shell
./vendor/bin/sail artisan migrate:status
# Output: command chạy trong container/service context của Sail, dùng dependency/connection của container.
```

**Bản chất.** Sail là wrapper Docker Compose cho local development. Nó chọn container, volume, network và environment theo project; không tự chứng minh production image/topology tương đương.

**Khi dùng.** Dùng để chạy app/queue/database local nhất quán với team. Pin image/extension, healthcheck và seed fixture.

> [!WARNING]
> “Chạy được trên Sail” không chứng minh production host, proxy, supervisor, cloud driver hoặc permission giống nhau. Ghi image/compose/env khi dùng kết quả làm evidence.

#### `Process::run()`

```php
$result = Process::timeout(30)->run('vendor/bin/pint --test');
// Output: ProcessResult chứa exit status, stdout/stderr và trạng thái timeout của child process.
```

**Bản chất.** `Process::run()` chạy child process; `timeout()` đặt deadline. Host/container working directory và environment là một phần contract.

**Khi dùng.** Dùng khi cần boundary OS process; giới hạn timeout/output, redact secret và map exit code rõ.

> [!IMPORTANT]
> Process success chỉ nói child trả exit code thành công. Không ghép secret vào shell string và không coi output text là business proof.

#### `vendor/bin/pint --test`

```shell
vendor/bin/pint --test
# Output: exit code 0 nếu style pass; non-zero nếu file vi phạm; chế độ --test không sửa file.
```

**Bản chất.** Pint kiểm tra/format coding style. Nó không phân tích behavior, database contract, security hoặc type correctness đầy đủ.

**Khi dùng.** Dùng `--test` trong CI; formatter mutation chạy riêng và phải review diff.

> [!NOTE]
> Pint pass không thay static analysis/test. Test command với đúng PHP/version/config vì rule hoặc plugin drift có thể đổi kết quả.

## Application inspection

#### `php artisan tinker`

```shell
php artisan tinker
# Output: REPL boot application; query/mutation dùng connection thật của environment hiện tại.
```

**Bản chất.** Tinker boot container/config/database và chạy PHP tương tác. Mọi mutation là side effect thật; command history không tự tạo fixture/replay artifact.

**Khi dùng.** Dùng điều tra nhanh, inspect model/query/config và tạo fixture có kiểm soát. Ghi exact command, environment, DB và tenant scope nếu kết quả là evidence.

> [!WARNING]
> Tinker không có safety rail mặc định cho production/destructive mutation. Read-only query trước, limit/select/orderBy, và dùng fixture/test cho kết quả cần CI/review.

## Remote orchestration

#### `@task` và `@story`

```php
@task('restart_workers')
    cd {{ $release }} && php artisan queue:restart
@endtask

@story('deploy')
    update_code
    restart_workers
@endstory
# Output: Envoy chạy các task theo thứ tự; mỗi bước có exit/failure/rollback policy riêng.
```

**Bản chất.** `@task` mô tả remote shell step; `@story` ghép workflow. Envoy điều phối, không tự cung cấp deploy lock, healthcheck, supervisor hoặc transaction rollback.

**Khi dùng.** Dùng cho workflow nhiều host/step có idempotency và release strategy rõ.

> [!IMPORTANT]
> Mỗi task phải idempotent, timeout được, không log secret và có rollback/abort behavior. Migration/destructive task cần lock, backup và healthcheck riêng.

## Flow tham khảo

```shell
./vendor/bin/sail artisan test
vendor/bin/pint --test
# Output: test chạy trong container và formatter kiểm tra code; hai command không chứng minh production deploy readiness.
```

Ghi lại Docker image, PHP/dependency version, database/cache driver và working directory. “Local pass” chỉ là evidence trong environment đó.

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Local Docker app/services | Sail | Không thay production parity verification |
| Child process có timeout | `Process::run()` | Phải kiểm soát output/exit/secret |
| Style gate trong CI | `Pint --test` | Không thay test/static/security analysis |
| Điều tra app state nhanh | Tinker | Không reproducible như fixture/test nếu không ghi command |
| Remote deployment workflow | Envoy `@task/@story` | Không thay lock/rollback/healthcheck/supervisor |

## Giới hạn bằng chứng

- **Static evidence:** tool boundary, command output, safety và reproducibility được đối chiếu với rule.
- **Chưa có runtime evidence:** chưa chạy Docker/Sail, Pint version drift, Tinker trên driver thật hoặc Envoy qua SSH/rollback.
- **Khi tích hợp:** test image/extension parity, healthcheck, command timeout, secret redaction, task idempotency, release lock và rollback.

## Tham khảo

- [Laravel Sail](https://laravel.com/docs/13.x/sail)
- [Laravel Pint](https://laravel.com/docs/13.x/pint)
- [Tinker](https://laravel.com/docs/13.x/artisan#tinker)
- [Envoy](https://laravel.com/docs/13.x/envoy)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
