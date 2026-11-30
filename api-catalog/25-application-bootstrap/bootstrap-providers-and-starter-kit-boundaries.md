# Bootstrap, providers và starter kit boundaries

## Composition root

`bootstrap/app.php` và service providers wiring application/framework capabilities. `register()` nên tập trung binding/config; `boot()` chạy sau providers registered và không nên assume request/user tồn tại trong mọi execution path.

## Starter kit

Starter kit có thể generate auth routes/actions/views/frontend assets, nhưng generated code là app code cần review. Inventory route/middleware/policy/config sau install; không xem UI hidden/disabled là authorization.

## Cache/smoke

Boot app trong web/console/worker, chạy config/route/view cache và health/smoke checks. Singleton/scoped binding phải phù hợp PHP-FPM, queue worker và Octane; request-specific state không được rò qua long-lived process.
