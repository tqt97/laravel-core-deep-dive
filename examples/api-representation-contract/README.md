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
