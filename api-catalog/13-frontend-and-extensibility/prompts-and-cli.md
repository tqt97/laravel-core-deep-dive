# Laravel Prompts và CLI ergonomics

## Interactive không được là hidden requirement

Prompt APIs giúp command hỏi câu hỏi dễ đọc, chọn option, confirm và nhập secret. Nhưng command có thể chạy trong scheduler, queue worker, CI hoặc container không có TTY; mọi prompt cần có `--no-interaction`, default hoặc input flag tương đương.

```php
$name = $this->option('name')
    ?? text('Tên report?', default: 'daily');

if (! $this->option('force') && ! confirm('Tiếp tục ghi file?', false)) {
    return self::SUCCESS;
}
```

## Contract cần giữ

- Secret phải dùng password-style input và không xuất hiện trong log/output.
- Validation lỗi phải quay lại prompt hoặc trả exit code rõ, không nuốt exception.
- `--dry-run` phải không tạo mutation dù command vẫn hiển thị kế hoạch.
- CI có thể truyền option/env để tránh prompt; test phải assert output và exit code.

## Chọn đúng lớp

Artisan command là application interface; Prompts chỉ là presentation/input adapter. Business action không nên gọi prompt trực tiếp, để HTTP/job/CLI có thể dùng cùng use case. Xem thêm [console/process API](../10-testing-developer-tools/console-scheduling-process.md) và [extensibility topic](../../topics/19-extensibility-and-packages/README.md).

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by prompts and cli. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a non-interactive invocation receives a prompt and hangs in CI. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của prompts and cli là the state transition and correlation evidence for prompts and cli. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
