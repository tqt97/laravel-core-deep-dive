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

## Câu hỏi trung tâm

Topic này giải thích versioned search projection and authorization filter. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a deleted or unauthorized record remains visible in the projection. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 22 search indexing and retrieval, evidence cần tạo là the state transition and correlation evidence for 22 search indexing and retrieval. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
