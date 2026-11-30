# Example: API representation contract

## Mục tiêu

Dựng order resource v1/v2 với sparse fields, relationship include, cursor pagination và validation/error contract ổn định.

## Quy trình

1. Tạo resource allowlist, không trả raw model.
2. Assert `whenLoaded` không phát N+1 và include/sort/filter có allowlist.
3. Thêm field additive, đổi nullability/enum và ghi breaking contract.
4. Test actor/tenant khác nhau để chứng minh serialization không bypass policy.
5. Test cursor token opaque, item ordering ổn định và `Accept`/error shape.

Resource test không chứng minh query plan hoặc authorization nếu không có feature test; JSON:API client compatibility cần contract test riêng.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by api representation contract. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với api representation contract, cố ý tạo field leak, N+1 or version drift. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của api representation contract là schema snapshot, field allowlist and query count. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
