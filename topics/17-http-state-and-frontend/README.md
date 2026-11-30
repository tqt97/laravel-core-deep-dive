# HTTP state và frontend delivery

## Câu hỏi trung tâm

Một request không chỉ có body và status. Cookie, session, redirect, cache headers, streamed bytes và frontend asset đều là một phần của contract mà browser/client quan sát được.

## State machine của browser session

```text
request cookie -> session lookup -> authenticate/flash state
               -> controller response
               -> Set-Cookie / redirect / cache headers
```

Session rotation sau login, logout và password confirmation phải được xem như security transition. Đừng coi `session()->put()` là persistence nghiệp vụ; session store có TTL, locking và failure model riêng.

## Redirect và response

Redirect là một response contract: status, `Location`, flash data và cookie có thể cùng thay đổi. API client thường cần JSON error/validation thay vì redirect HTML. Response streaming/download phải kiểm soát memory, range/cache headers, authorization và tên file.

## Frontend delivery

Blade component, Vite asset và các adapter như Inertia/Livewire có seam khác nhau. Backend vẫn phải giữ authorization, validation và serialization ở server; UI state không phải nguồn sự thật. Một trang “đã render” chưa chứng minh asset cache busting, CSP nonce, upload progress hoặc reconnect realtime đúng.

## Failure modes cần học

- Cookie domain/path/SameSite sai làm auth “lúc được lúc không”.
- Redirect sau POST không giữ hoặc giữ nhầm flash/session state.
- Stream response đọc cả file vào RAM hoặc bỏ qua policy download.
- Asset URL cũ sau deploy do manifest/cache không đồng bộ.
- SPA/SSR nhận error shape khác nhau vì content negotiation không được định nghĩa.

## Bài tập

Tạo endpoint login → redirect → flash message, logout → session invalidation, private download → streamed response và JSON client → error contract. Ghi lại status, headers, cookie flags và body; đối chiếu [HTTP state API](../../api-catalog/11-http-state-and-responses/sessions-cookies-redirects-urls.md).

## Câu hỏi trung tâm

Topic này giải thích status/header/body protocol and deadline budget. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó the client disconnects after headers or a retry crosses its deadline. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 17 http state and frontend, evidence cần tạo là the state transition and correlation evidence for 17 http state and frontend. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
