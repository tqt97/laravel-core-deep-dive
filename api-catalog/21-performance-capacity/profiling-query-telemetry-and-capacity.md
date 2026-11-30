# Profiling, query telemetry và capacity

## Chọn instrument

`DB::listen()` cho query event detail; `DB::whenQueryingForLongerThan()` cho cumulative request threshold; `Benchmark::dd()`/`value()` cho micro comparison; Telescope/Pulse/Horizon cho operational history. Chúng có overhead và retention/access policy riêng.

## Queue/worker signals

`queue:monitor` và Horizon snapshot giúp quan sát backlog/age; worker timeout/retry/memory recycle cần đọc cùng broker visibility và downstream deadline. Queue depth một mình không nói job đang chậm ở DB hay provider.

## Evidence record

Ghi workload, concurrency, PHP/framework/driver version, seed/cardinality, cache state, query count/time, p95, memory, lock wait và error. Không log raw SQL bindings/PII/secrets production.

Một `Benchmark` chạy trong CLI không phải production profile; EXPLAIN estimate không phải actual execution; fake queue/cache không chứng minh broker/store semantics.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by profiling query telemetry and capacity. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a raw expression or relation traversal selects a different shape than expected. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của profiling query telemetry and capacity là the state transition and correlation evidence for profiling query telemetry and capacity. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
