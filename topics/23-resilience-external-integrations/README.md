# Resilience và external integrations

## Downstream là dependency không đáng tin tuyệt đối

HTTP client, webhook provider, payment, mail, search và object storage đều có timeout, rate limit, partial failure và response mơ hồ. Retry một request không đồng nghĩa retry an toàn một side effect.

## Protocol tối thiểu

```text
deadline -> classify error -> retry only transient/idempotent work
         -> backoff+jitter -> circuit/bulkhead budget
         -> record attempt -> reconcile ambiguous result
```

Mỗi integration cần timeout connect/total, payload cap, authentication rotation, idempotency key, correlation ID và policy khi provider chậm. Circuit breaker là cơ chế bảo vệ capacity; không thay fallback nghiệp vụ hoặc reconciliation.

## Bài tập

Mô phỏng timeout trước và sau provider commit, 429 có `Retry-After`, 5xx kéo dài và payload signature sai. Ghi response contract, retry budget, duplicate prevention và operator recovery trong [resilience API](../../api-catalog/16-external-resilience/http-resilience-timeouts-retries.md).

## Câu hỏi trung tâm

Topic này giải thích deadline, retry, circuit and reconciliation budgets. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó the failure boundary of 23 resilience external integrations. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 23 resilience external integrations, evidence cần tạo là the state transition and correlation evidence for 23 resilience external integrations. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
