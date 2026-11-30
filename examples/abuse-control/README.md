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
