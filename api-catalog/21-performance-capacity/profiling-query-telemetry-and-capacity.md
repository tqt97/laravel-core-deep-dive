# Profiling, query telemetry và capacity

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Profiling trả lời “đang chậm ở đâu”; telemetry trả lời “xu hướng nào đang xảy ra”; capacity planning trả lời “hệ thống chịu được bao nhiêu”. Không dùng một measurement để thay cả ba câu hỏi.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn evidence theo hypothesis](#chon-evidence-theo-hypothesis)
- [Query instrumentation](#query-instrumentation)
- [Micro benchmark](#micro-benchmark)
- [Queue và worker capacity](#queue-va-worker-capacity)
- [Đọc evidence và ra quyết định](#doc-evidence-va-ra-quyet-dinh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/command | Trả lời câu hỏi | Giới hạn cần nhớ |
| --- | --- | --- |
| `DB::listen()` | Query nào chạy, mất bao lâu, trên connection nào | Hook từng query có overhead và dễ lộ SQL/bindings |
| `DB::whenQueryingForLongerThan()` | Tổng DB time của request/job có vượt budget không | Không tự chỉ ra query plan/root cause |
| `Benchmark::value()` | Callback trả giá trị gì và mất bao lâu | Micro benchmark trong một process, không phải load test |
| `Benchmark::dd()` | Dump measurement nhanh để debug thủ công | Dừng flow, không phù hợp request/CI production |
| `queue:monitor` | Queue nào đang backlog quá ngưỡng | Chỉ là signal tại thời điểm kiểm tra |
| `horizon:snapshot` | Snapshot throughput/runtime của Horizon | Cần scheduler/retention/dashboard để thấy xu hướng |
| `EXPLAIN` | Optimizer dự kiến chạy query thế nào | Estimate không phải actual execution/production load |
| p95/p99 và Little’s Law | SLO, throughput, concurrency và capacity | Cần workload/cardinality và arrival rate đại diện |

## Chọn evidence theo hypothesis

Trước khi instrument, ghi hypothesis có thể bị bác bỏ:

```text
symptom -> hypothesis -> measurement -> threshold -> change -> re-measure
# Output: mỗi kết luận phải gắn với hypothesis, measurement và threshold có thể bác bỏ.
```

Ví dụ “endpoint chậm” chưa đủ cụ thể. Cần tách: queue time, app CPU, DB latency, lock wait, provider latency, serialization, network hoặc browser. Query count cao không luôn là root cause; một query scan lớn có thể tệ hơn 20 query index nhỏ.

> [!WARNING]
> Instrumentation chính nó có cost: listener, logging, stack trace, trace export và dashboard storage đều tiêu CPU/memory/I/O. Đo overhead của instrument trước khi bật rộng.

Evidence tối thiểu nên ghi workload, concurrency, PHP/framework/driver version, data cardinality, cache state, query count/time, p50/p95/p99, memory, lock wait, error rate và queue age. Redact SQL bindings, token, PII và payload nhạy cảm.

## Query instrumentation

#### `DB::listen()`

```php
DB::listen(function (QueryExecuted $query): void {
    if ($query->time < 100) {
        return;
    }

    logger()->info('slow_query_candidate', [
        'connection' => $query->connectionName,
        'time_ms' => $query->time,
        'sql_hash' => hash('sha256', $query->sql),
    ]);
});

// Output: mỗi query vượt 100ms tạo một event đã giảm rủi ro lộ SQL/bindings.
```

**Bản chất.** `DB::listen()` nhận `QueryExecuted` sau khi query chạy trên connection. Nó cho detail theo query: connection, SQL template, bindings và elapsed time nếu code chủ động xử lý.

**Khi dùng.** Dùng để tìm N+1, query outlier, connection nhầm hoặc request query budget. Đăng ký một lần ở provider/boot path, sample hoặc filter trước khi export; ghép `sql_hash` với route/trace ID để group query shape.

**Không nên dùng.** Không log raw bindings production mặc định và không coi `time` của một query là total request latency.

> [!WARNING]
> Khi kiểm tra, cùng một request phải nối được query event với route/trace ID nhưng không làm lộ binding nhạy cảm; đo query count và listener overhead trước/sau khi bật instrumentation.

#### `DB::whenQueryingForLongerThan()`

```php
DB::whenQueryingForLongerThan(
    500,
    function (Connection $connection, QueryExecuted $event): void {
        logger()->warning('db_budget_exceeded', [
            'connection' => $connection->getName(),
            'last_query_ms' => $event->time,
        ]);
    },
);

// Output: callback phát signal khi tổng thời gian query của request vượt 500ms.
```

**Bản chất.** API theo dõi cumulative query time trong lifecycle request/command và gọi callback khi vượt threshold. Event cuối cùng là evidence của điểm vượt ngưỡng, không phải toàn bộ nguyên nhân.

**Khi dùng.** Dùng làm guardrail/budget alert theo route hoặc job class. Để root-cause, ghép với query listener, trace, EXPLAIN, lock wait và cardinality; threshold phải tính theo latency SLO.

> [!IMPORTANT]
> Cumulative DB time không bằng wall-clock latency nếu query chạy song song hoặc request còn chờ network/queue/render.

> [!NOTE]
> Khi kiểm tra, request có nhiều query nhỏ vượt cumulative budget phải trigger callback dù không query đơn lẻ nào vượt threshold; callback không được bị hiểu là root-cause query duy nhất.

## Micro benchmark

#### `Benchmark::value()`

```php
[$value, $milliseconds] = Benchmark::value(
    fn () => User::query()->where('active', true)->count(),
    iterations: 5,
);

// Output: $value là kết quả callback; $milliseconds là measurement trong cùng process.
```

**Bản chất.** `Benchmark::value()` chạy callback và trả value cùng thời lượng đo. `iterations` giúp giảm nhiễu trong micro comparison nhưng không tạo concurrency, production cache state hoặc realistic I/O.

**Khi dùng.** Dùng để so sánh hai implementation trên cùng fixture, warm-up và process assumptions. Ghi driver, dataset, cache state và query count; xác nhận lại bằng load test/production telemetry trước khi kết luận.

> [!WARNING]
> Khi kiểm tra, benchmark phải chạy cùng số iteration, fixture, cache state và connection; không dùng một callback mutation hoặc một process warm duy nhất để suy ra p95 production.

#### `Benchmark::dd()`

```php
Benchmark::dd([
    'eager' => fn () => Post::with('author')->limit(100)->get(),
    'lazy' => fn () => Post::limit(100)->get(),
]);

// Output: in measurement của từng callback rồi dừng execution để điều tra thủ công.
```

**Bản chất.** `dd()` là diagnostic convenience: đo và dump kết quả, sau đó kết thúc flow. Nó phù hợp local/CLI, không phải instrumentation bền vững.

**Khi dùng.** Dùng khi cần trả lời nhanh một comparison trong dev. Không để trong request production, không benchmark callback có mutation, và không suy ra p95 từ một lần `dd()`.

> [!IMPORTANT]
> Khi kiểm tra, command/request chứa `dd()` phải dừng đúng tại diagnostic point và không commit business side effect phía sau; CI/production path không được chứa call này.

## Queue và worker capacity

#### `queue:monitor`

```bash
php artisan queue:monitor redis:critical,redis:default --max=100
# Output: Laravel phát signal QueueBusy khi queue vượt ngưỡng; cần listener/alert để biến signal thành hành động.
```

**Bản chất.** `queue:monitor` kiểm tra queue size tại thời điểm scheduler chạy. Nó không đo job age, processing time, failure rate hoặc downstream bottleneck nếu không thu thập thêm telemetry.

**Khi dùng.** Kết hợp queue depth với oldest job age, arrival rate, service rate, worker count, timeout/retry và broker visibility. Ngưỡng phải khác theo queue priority; một queue high có thể làm queue default đói dù tổng depth thấp.

> [!WARNING]
> Khi kiểm tra, queue depth dưới threshold nhưng oldest job age hoặc wait time vẫn tăng phải được xem là saturation; depth một thời điểm không được dùng làm bằng chứng queue khỏe.

#### `horizon:snapshot`

```bash
php artisan horizon:snapshot
# Output: tạo snapshot runtime/throughput để Horizon hiển thị xu hướng; cần schedule command định kỳ.
```

**Bản chất.** Snapshot tạo điểm đo cho Horizon metrics, không phải load generator hay capacity guarantee. Nếu không schedule/retention đúng, dashboard thiếu chuỗi thời gian để so sánh.

**Khi dùng.** Chạy theo lịch ổn định, theo dõi throughput, runtime, wait time, failed jobs và worker balance. Đối chiếu với Redis latency, DB time và downstream latency trước khi tăng worker mù.

> [!NOTE]
> Khi kiểm tra, snapshot chỉ có giá trị xu hướng khi interval, retention và worker labels ổn định; một snapshot đơn lẻ không chứng minh capacity hoặc nguyên nhân queue backlog.

## Đọc evidence và ra quyết định

#### `EXPLAIN`

```sql
EXPLAIN
SELECT tenant_id, status, COUNT(*) AS total
FROM orders
WHERE tenant_id = 42 AND created_at >= '2026-01-01'
GROUP BY tenant_id, status;
-- Output: optimizer estimate về access type, candidate key, rows và extra; cần EXPLAIN ANALYZE khi driver hỗ trợ.
```

`EXPLAIN` giúp kiểm tra index selection, rows examined, join order và temporary/filesort. Estimate không thay actual execution; hãy xem lock wait, buffer/cache, data distribution và plan drift trên dữ liệu gần production.

> [!IMPORTANT]
> Khi kiểm tra, lưu query shape, bind distribution, plan và rows examined cùng timestamp. Plan “đẹp” trên fixture nhỏ không đủ nếu cardinality production làm đổi access path hoặc tạo filesort/temporary.

**Bản chất.** `EXPLAIN` mô tả kế hoạch optimizer dự kiến, không phải bằng chứng query đã chạy với latency/lock/memory thực tế.

**Khi dùng.** Dùng để so sánh plan trước/sau index hoặc query rewrite trên driver mục tiêu; kết hợp actual execution, production-like cardinality và lock telemetry trước khi ship.

#### `p95/p99` và Little’s Law

```text
concurrency ≈ throughput × latency

Ví dụ: 40 requests/s × 0.25 s ≈ 10 concurrent requests
# Output: nếu latency p95 tăng, cùng throughput sẽ cần nhiều concurrency/capacity hơn.
```

Không lấy average làm SLO khi tail latency quan trọng. Capacity model cần arrival rate theo peak, p95/p99 service time, concurrency limit, DB connection pool, worker count, CPU/memory headroom và retry amplification.

> [!WARNING]
> Công thức chỉ là xấp xỉ steady-state. Khi queueing, burst, retry hoặc downstream saturation xuất hiện, cần load test theo workload mix thay vì ngoại suy từ average latency.

**Bản chất.** p95/p99 mô tả tail latency; Little’s Law liên hệ throughput, latency và số request đang in-flight trong trạng thái ổn định.

**Khi dùng.** Dùng để lập capacity hypothesis và phát hiện headroom giảm, nhưng phải tách theo endpoint/workload class và kiểm tra arrival burst, retry amplification, pool limit và saturation.

## Ví dụ trọng tâm

```php
$budgetExceeded = false;

DB::whenQueryingForLongerThan(500, function () use (&$budgetExceeded): void {
    $budgetExceeded = true;
});

DB::listen(function (QueryExecuted $query): void {
    Metrics::histogram('db.query.duration_ms', $query->time, [
        'connection' => $query->connectionName,
        'shape' => hash('sha256', $query->sql),
    ]);
});

$orders = Order::query()->with('customer')->latest('id')->paginate(20);

// Output: có cumulative budget signal và per-query distribution; cần trace/request context để nối vào endpoint.
```

Sau khi có evidence, thay đổi một biến: eager load, index, selected columns, cache, worker count hoặc timeout. Re-run cùng workload và so sánh p95, query count, rows examined, error rate, memory và cost; không chỉ nhìn một con số latency trung bình.

## So sánh API gần nghĩa

| Instrument | Trả lời | Không nên dùng để kết luận |
| --- | --- | --- |
| `DB::listen()` | Query-level detail | Root cause chỉ từ elapsed time |
| `whenQueryingForLongerThan()` | Cumulative DB budget | Tổng wall-clock request |
| `Benchmark::value()` | Micro comparison | Production p95/capacity |
| `Benchmark::dd()` | Debug nhanh | CI/production telemetry |
| `queue:monitor` | Queue depth threshold | Job age/throughput đầy đủ |
| `horizon:snapshot` | Queue runtime trend | Database/provider root cause |
| `EXPLAIN` | Query plan estimate | Actual concurrent behavior |
| p95/p99 + load test | Tail latency/capacity | Một request isolated |

## Lưu ý khi sử dụng

> [!WARNING]
> Profiling tìm nguyên nhân, telemetry theo dõi xu hướng, capacity model quyết định giới hạn. Không dùng listener/debug dump thay load test hoặc production SLO evidence.

> [!NOTE]
> Fake DB/queue và dataset nhỏ thường che N+1, lock contention, pool exhaustion, cache miss và tail latency.

- Giữ correlation/trace ID nhưng redact SQL bindings, PII, token và payload.
- Đo overhead của logging/listener/exporter; sample khi volume cao.
- Ghi rõ warm/cold cache, data cardinality, concurrency, driver/version và workload mix.
- Queue capacity phải xét retry amplification, timeout, visibility timeout và downstream rate limit.
- Capacity change cần rollback threshold và alert; tăng worker/connection pool có thể làm DB quá tải nhanh hơn.

## Tham khảo

- [Tài liệu Laravel 13 — Database](https://laravel.com/docs/13.x/database)
- [Tài liệu Laravel 13 — Horizon](https://laravel.com/docs/13.x/horizon)
- [Tài liệu Laravel 13 — Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
