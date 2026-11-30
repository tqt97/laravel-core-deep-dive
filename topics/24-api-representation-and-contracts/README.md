# API representation và contract evolution

## Serialization là một boundary

Model database, domain object và public representation không phải cùng một shape. API Resource/JSON:API làm rõ allowlist, relationship exposure, sparse fields, links và pagination; chúng không thay authorization hoặc query scoping.

## Contract evolution

Thay đổi public API cần phân biệt additive field, behavioral change, breaking removal và semantic change. Version không chỉ là URL; media type, error code, pagination cursor, deprecation window và client capability đều có thể là contract.

## Invariant

- Resource chỉ đọc quan hệ đã được load có chủ ý.
- Field visibility phụ thuộc actor/resource policy, không chỉ model `$hidden`.
- Include/filter/sort/page phải có allowlist và cost cap.
- Error shape, request ID và status mapping ổn định hơn message tự do.

## Bài tập

Thiết kế v1/v2 cho order resource, thêm sparse fields, relationship include, cursor pagination và validation error. Chạy [API representation example](../../examples/api-representation-contract/README.md).
