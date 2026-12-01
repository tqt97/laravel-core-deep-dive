# Laravel Prompts và CLI ergonomics

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ chưa chạy trong ứng dụng của repo; TTY, CI và terminal behavior cần kiểm chứng runtime.

> [!IMPORTANT]
> Prompt là presentation/input adapter. Command vẫn phải có option, exit code, validation và non-interactive policy để chạy được trong CI/scheduler.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Input một giá trị](#input-mot-gia-tri)
- [Selection và dataset](#selection-va-dataset)
- [Non-interactive contract](#non-interactive-contract)
- [Flow tham khảo](#flow-tham-khao)
- [So sánh để chọn API](#so-sanh-de-chon-api)
- [Giới hạn bằng chứng](#gioi-han-bang-chung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Contract | Rủi ro chính |
| --- | --- | --- |
| `confirm()` | Boolean decision từ user | Default/non-TTY có thể gây mutation ngoài ý muốn |
| `text()` / `ask()` | Text input có default/validation | Prompt không được là hidden CI dependency |
| `secret()` | Credential input không echo | Không tự lưu, rotate hoặc redact ngoài terminal |
| `select()` | Một value trong allowlist | Label/index không được thành business identifier ngầm |
| `multiselect()` | Nhiều value trong allowlist | Empty/combination validation và dataset size |
| `search()` | Tìm một value trong dataset | Cần filter/paging và authorization option |

## Input một giá trị

#### `confirm()`

```php
$approved = confirm('Xóa artifact cũ?', default: false);
if (! $approved) {
    return self::SUCCESS;
}
// Output: true chỉ khi user xác nhận; default false giữ an toàn khi không tương tác.
```

**Bản chất.** `confirm()` trả boolean từ TTY hoặc default theo policy. Nó không authorize user và không bảo đảm command đang chạy trong interactive terminal.

**Khi dùng.** Dùng trước destructive mutation; có `--force`/`--no-interaction` contract rõ cho automation.

> [!IMPORTANT]
> Non-interactive mode không được tự coi là `true`. Test default, `--force`, abort path và đảm bảo không có mutation khi câu trả lời false.

#### `text()` và `ask()`

```php
$name = text('Tên report?', default: 'daily');
$name = trim($name);
if ($name === '') {
    throw new InvalidArgumentException('Name is required.');
}
// Output: text đã chuẩn hóa hoặc validation error; domain action chưa chạy khi input invalid.
```

**Bản chất.** Hai API đọc text interactive và có thể nhận default/validation. Chúng chỉ parse/input UX, không thay business validation hoặc config source.

**Khi dùng.** Dùng cho human-friendly command; option/env nên có cùng semantic để CI có thể chạy lặp lại.

> [!WARNING]
> Test không có TTY, empty input, validation retry và exit code. Không để prompt chặn scheduler/queue worker.

#### `secret()`

```php
$token = secret('API token:');
if ($token === '') {
    $this->error('Token is required.');
    return self::INVALID;
}
// Output: token không echo trên terminal; không được đưa vào output/log/argument.
```

**Bản chất.** `secret()` nhập credential không echo; nó không mã hóa, lưu trữ, rotate hoặc tự redacted mọi error context.

**Khi dùng.** Dùng cho credential nhập tay; CI nên lấy secret manager/env và không pipe secret vào command argument.

> [!WARNING]
> Redact exception/log và test non-TTY fallback. Secret trong memory/process vẫn cần lifecycle/permission policy riêng.

## Selection và dataset

#### `select()`

```php
$driver = select('Driver?', ['redis', 'database'], default: 'redis');
// Output: một value thuộc allowlist; không phải label/index tùy ý từ terminal.
```

**Bản chất.** `select()` giới hạn một lựa chọn trong danh sách; value trả về nên ổn định cho automation/test.

**Khi dùng.** Dùng khi lựa chọn nhỏ và ổn định. Tách label hiển thị khỏi value nội bộ nếu value là identifier nghiệp vụ.

> [!NOTE]
> Với option động, lọc theo authorization trước khi hiển thị và validate value sau prompt. Test default, danh sách rỗng và value đã bị remove.

#### `multiselect()`

```php
$features = multiselect(
    'Features?',
    ['cache', 'queue', 'webhooks'],
    default: ['cache'],
);
// Output: list value thuộc allowlist; empty selection được xử lý theo policy command.
```

**Bản chất.** `multiselect()` trả nhiều lựa chọn từ allowlist. Nó không tự kiểm tra combination business rule hoặc quyền trên từng option.

**Khi dùng.** Dùng cho tập option nhỏ; validate empty/combination và normalize order trước khi chạy use case.

> [!WARNING]
> Không nạp dataset lớn vào prompt. Option list phải được authorize/filter trước; test duplicate, empty list và invalid combination.

#### `search()`

```php
$service = search(
    'Service?',
    fn (string $value) => collect(['billing', 'catalog', 'search'])
        ->filter(fn (string $name) => str_contains($name, $value))
        ->values()
        ->all(),
);
// Output: một value sau khi filter tương tác; dataset callback được gọi theo input search.
```

**Bản chất.** `search()` là prompt adapter cho dataset động; callback tìm kiếm không phải authorization hoặc persistence query contract.

**Khi dùng.** Dùng khi dataset cần lọc theo text. Với danh sách lớn, filter/paging tại source và giới hạn request/latency.

> [!IMPORTANT]
> Dataset không được chứa option user không có quyền biết. Test no-result, timeout/source failure và lựa chọn value đã biến mất trước khi mutation.

## Non-interactive contract

```php
$name = $this->option('name')
    ?? text('Tên report?', default: 'daily');

if (! $this->option('force') && ! confirm('Tiếp tục ghi file?', false)) {
    return self::SUCCESS;
}
// Output: automation truyền option/force; interactive user dùng prompt; mutation chỉ chạy sau policy.
```

Prompt không được là hidden requirement: command chạy scheduler/CI/container phải có option/env equivalent, default an toàn, `--no-interaction` và exit code ổn định. Business use case nhận dữ liệu đã chuẩn hóa thay vì gọi prompt trực tiếp.

## Flow tham khảo

```php
$name = $this->option('name') ?? text('Tên report?', default: 'daily');
$token = $this->option('token') ?? secret('API token:');

if (! $this->option('force') && ! confirm('Tiếp tục?', default: false)) {
    return self::SUCCESS;
}

$this->reportService->run(name: trim($name), token: $token);
// Output: input có thể chạy interactive hoặc automation; use case chỉ chạy sau confirm/validation.
```

## So sánh để chọn API

| Tình huống | Chọn | Vì sao không chọn API khác |
| --- | --- | --- |
| Boolean destructive decision | `confirm()` | Không thay authorization/force policy |
| Text có default | `text()`/`ask()` | Cần option/env cho CI |
| Credential nhập tay | `secret()` | Không tự lưu/rotate/redact toàn hệ thống |
| Một lựa chọn allowlist | `select()` | Không phù hợp arbitrary text |
| Nhiều lựa chọn | `multiselect()` | Cần combination/empty validation |
| Dataset cần tìm kiếm | `search()` | Dataset lớn cần source paging/filter |
| Automation repeatable | Command option/env | Không phụ thuộc TTY/prompt state |

## Giới hạn bằng chứng

- **Static evidence:** prompt cards, input/output contract, non-interactive boundary và comparison được đối chiếu với rule.
- **Chưa có runtime evidence:** chưa chạy terminal không có TTY, CI, Windows/macOS terminal, secret redaction hoặc dataset source thật.
- **Khi tích hợp:** test `--no-interaction`, default safety, exit code, empty/invalid choices, authorization option list và secret logs.

## Tham khảo

- [Laravel Prompts](https://laravel.com/docs/13.x/prompts)
- [Artisan Console](https://laravel.com/docs/13.x/artisan)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
