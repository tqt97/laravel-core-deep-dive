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
