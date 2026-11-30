# Local development và developer tooling

## Tooling không phải core framework

Sail, Tinker, Pint, Dusk, Envoy và Testbench hỗ trợ phát triển nhưng có lifecycle, binary và failure model riêng. Không nên dùng kết quả của một tool để kết luận framework runtime production giống hệt local.

## Vòng lặp feedback có giá trị

```text
format/static check -> unit/feature test -> browser/contract test
                    -> inspect SQL/logs -> reproduce failure
                    -> package/deploy check
```

Tinker tốt cho fixture và query exploration nhưng command ad-hoc có thể bypass authorization/application workflow. Pint bảo vệ style, không chứng minh type safety hay business correctness. Dusk chứng minh browser journey trên môi trường cụ thể, không thay feature test cho mọi branch.

## Tool boundary

- Sail: containerized local services, không phải production orchestrator.
- Testbench: package harness, không phải provider compatibility matrix đầy đủ.
- Envoy: SSH task runner, cần idempotent task và secret/rollback policy.
- Dusk: browser automation, cần isolate data và tránh flaky timing.

## Bài tập

Chọn một feature và tạo feedback ladder: Pint → unit → feature → browser → smoke command. Ghi mỗi tầng đang chứng minh contract nào và dependency nào vẫn chưa được kiểm chứng.

## Câu hỏi trung tâm

Topic này giải thích reproducible feedback loop across local tools. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó the failure boundary of 21 local development and tooling. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 21 local development and tooling, evidence cần tạo là the state transition and correlation evidence for 21 local development and tooling. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
