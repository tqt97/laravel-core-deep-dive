# Search, indexing và retrieval consistency

## Search không chỉ là query

Database query, full-text index, Scout engine và vector retrieval có mô hình relevance, freshness, filtering và authorization khác nhau. Search result không tự grant quyền đọc record.

## Data flow

```text
canonical DB write -> index intent/job -> search engine document
                   -> query/filter/tenant scope -> hydrate/authorize
```

Indexing async tạo eventual consistency: record vừa ghi có thể chưa xuất hiện; job có thể chạy lặp, fail hoặc đọc model state đã thay đổi. Cần version/document timestamp, retry, reindex và reconciliation.

## Invariant

- DB là nguồn sự thật; index có thể rebuild.
- Tenant/filter/authorization phải được enforce trước khi trả resource.
- Delete/rename/schema change phải có index lifecycle tương ứng.
- Ranking/score chỉ giúp chọn kết quả, không thay policy.

## Bài tập

Tạo một document, update, delete và replay indexing job. Đo lag, duplicate, stale result và cross-tenant query; xem [Scout API](../../api-catalog/15-search-indexing/scout-indexing-and-consistency.md) và [search example](../../examples/search-index-consistency/README.md).
