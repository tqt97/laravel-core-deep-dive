# Example: abuse-control matrix

## Mục tiêu

Review một export, upload và webhook flow theo actor, tenant, IP, payload, retry và downstream budget.

## Negative cases

- user khác tenant đoán ID export/download;
- payload lớn, nested array sâu, file archive bomb;
- webhook signature hợp lệ nhưng replay/conflict event ID;
- redirect/remote URL trỏ localhost/private IP;
- credential brute force và limiter store unavailable;
- exception/log chứa token, raw body hoặc PII.

Với mỗi case ghi expected status, audit/metric, retry/recovery và evidence boundary. Static checklist không thay penetration test hoặc provider/browser test.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by abuse control. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với abuse control, cố ý tạo SSRF, archive bomb or replay. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của abuse control là request status, limiter key and redacted audit. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
