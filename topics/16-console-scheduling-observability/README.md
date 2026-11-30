# Console, scheduling và observability

## Vì sao command không phải chỉ là script

Artisan command có input contract, exit code, output, lock và khả năng resume. Scheduler là bộ điều phối; worker/process mới là nơi thực thi. Khi chạy nhiều node, “mỗi phút một lần” không đồng nghĩa với chỉ một execution.

## Production loop

```text
schedule -> acquire lock -> start command/process
         -> emit logs/metrics -> handle timeout/signal
         -> release lock -> expose result/alert
```

Health check cần tách liveness (process còn sống) và readiness (dependency có thể phục vụ traffic). Log phải có context nhưng không được log token, raw webhook secret hoặc dữ liệu nhạy cảm.

## Bài tập

Viết command có `--dry-run`, chunk/resume marker và exit code khác nhau cho validation failure với dependency outage. Thêm scheduler lock, correlation ID và metric cho duration, count, failure; đối chiếu [console catalog](../../api-catalog/10-testing-developer-tools/console-scheduling-process.md).
