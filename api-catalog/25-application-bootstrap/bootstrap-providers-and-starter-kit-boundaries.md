# Bootstrap, providers và starter kit boundaries

## Composition root

`bootstrap/app.php` và service providers wiring application/framework capabilities. `register()` nên tập trung binding/config; `boot()` chạy sau providers registered và không nên assume request/user tồn tại trong mọi execution path.

## Starter kit

Starter kit có thể generate auth routes/actions/views/frontend assets, nhưng generated code là app code cần review. Inventory route/middleware/policy/config sau install; không xem UI hidden/disabled là authorization.

## Cache/smoke

Boot app trong web/console/worker, chạy config/route/view cache và health/smoke checks. Singleton/scoped binding phải phù hợp PHP-FPM, queue worker và Octane; request-specific state không được rò qua long-lived process.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by bootstrap providers and starter kit boundaries. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a singleton retains request-specific state across a long-lived process. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của bootstrap providers and starter kit boundaries là the state transition and correlation evidence for bootstrap providers and starter kit boundaries. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
