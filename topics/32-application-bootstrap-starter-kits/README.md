# Application bootstrap và starter kits

## Skeleton không phải framework contract

`bootstrap/app.php`, providers, middleware configuration, starter kit, Fortify, Vite và frontend adapter tạo application composition root. Skeleton thay đổi theo version; trace app thật trước khi thêm convention.

## Starter kit responsibility

Starter kit có thể cung cấp auth UI, routes, actions, tests và frontend stack. Nó không tự định nghĩa domain authorization, tenant isolation, billing entitlement hay production secret policy.

## Bootstrap invariant

- Provider register/boot đúng thứ tự và không tạo request-specific singleton sai scope.
- Middleware group/priority/alias được kiểm tra sau upgrade.
- Config/route/view cache compile được trên deploy artifact.
- Health route và smoke test chứng minh app boot được mà không lộ secret.

## Bài tập

Tạo app tối thiểu từ skeleton/starter kit, inventory provider/middleware/route/frontend asset, sau đó chạy [bootstrap example](../../examples/starter-kit-bootstrap/README.md).
