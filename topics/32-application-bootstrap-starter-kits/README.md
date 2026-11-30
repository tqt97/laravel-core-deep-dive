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

## Câu hỏi trung tâm

Topic này giải thích composition root and provider boot order. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó the failure boundary of 32 application bootstrap starter kits. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 32 application bootstrap starter kits, evidence cần tạo là the state transition and correlation evidence for 32 application bootstrap starter kits. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
