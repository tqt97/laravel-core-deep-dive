# Upgrade compatibility và framework versions

## Upgrade không chỉ là đổi constraint

Laravel upgrade ảnh hưởng framework source, app skeleton, PHP, package provider, config shape, middleware order, queue payload và database behavior. “Composer update thành công” chỉ chứng minh dependency solver, không chứng minh runtime contract.

## Compatibility matrix

```text
PHP/runtime -> framework -> first-party packages -> app config/routes
            -> schema/migrations -> worker payload -> browser/API clients
```

Giữ old/new code tương thích trong rolling deploy, kiểm tra deprecation và pin source/tag. Đọc upgrade guide/release notes, diff config skeleton và chạy smoke/contract tests trước khi migrate traffic.

## Bài tập

Lập matrix Laravel/PHP/package/DB/queue/cache, chọn breaking-risk fixtures, chạy config/route/view cache và replay old job payload. Xem [upgrade API](../../api-catalog/23-upgrade-compatibility/upgrade-and-compatibility-checklist.md) và [upgrade example](../../examples/upgrade-compatibility/README.md).

## Câu hỏi trung tâm

Topic này giải thích compatibility window across code, schema and payload. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó an old worker consumes a new payload during rolling deployment. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 30 upgrade compatibility, evidence cần tạo là the state transition and correlation evidence for 30 upgrade compatibility. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
