# Config cache và secret lifecycle

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> `env()`, config repository, config cache artifact và process đã boot là bốn lớp khác nhau. Secret rotation phải tính cả worker, Octane, cache, rollback và thời gian overlap.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Mô hình configuration lifecycle](#mo-hinh-configuration-lifecycle)
- [Resolve và đọc config](#resolve-va-doc-config)
- [Cache artifact và process lifecycle](#cache-artifact-va-process-lifecycle)
- [Secret rotation](#secret-rotation)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/command | Vai trò | Boundary cần kiểm soát |
| --- | --- | --- |
| `env()` | Resolve environment value trong config bootstrap | Sau config cache, `.env` không còn được load theo cách local thường kỳ vọng |
| `config()` đọc | Đọc config repository trong application code | Giá trị có thể là artifact đã cache từ release trước |
| `config([...])` ghi | Override runtime process hiện tại | Không ghi `.env`, không đồng bộ worker/process khác |
| `app()->configurationIsCached()` | Kiểm tra process đang dùng config cache | Không chứng minh artifact chứa đúng secret/version |
| `config:cache` | Build config cache artifact | Cần chạy sau khi inject env/secret và trước boot process |
| `config:clear` | Xóa cache artifact | Có thể tạo behavior khác giữa process/release nếu chạy giữa deploy |
| `Crypt::encryptString()` | Mã hóa value bằng `APP_KEY` | Key rotation cần migration/decrypt strategy |
| Worker/Octane restart | Nạp config/secret mới vào process | Không tự kiểm tra old worker còn xử lý request hay job |

## Mô hình configuration lifecycle

```text
secret manager/process env -> config/*.php -> config cache artifact
                           -> application boot -> worker/Octane memory
                           -> runtime config('...') reads
# Output: secret được resolve theo release/process lifecycle; runtime read không tự refresh process đã boot.
```

`config:cache` gom config thành artifact để bootstrap nhanh. Khi artifact đã được tạo, ứng dụng không nên đọc `.env` trực tiếp trong service/controller. Long-lived process còn giữ giá trị đã resolve trong memory cho tới khi restart/reload.

> [!WARNING]
> Thay secret trong secret manager hoặc `.env` không có nghĩa request/worker đang chạy đã dùng secret mới.

Mỗi deployment cần trả lời:

- secret được inject trước hay sau `config:cache`;
- artifact được build ở đâu và có chứa secret plaintext trong image/cache không;
- process nào cần restart: PHP-FPM, queue worker, Octane, scheduler, Horizon;
- old/new version có thể coexist trong rotation window không;
- rollback về artifact/secret cũ có còn giải mã/verify được dữ liệu mới không.

## Resolve và đọc config

#### `env()`

```php
// config/services.php
'payments' => [
    'base_url' => env('PAYMENTS_BASE_URL'),
    'timeout' => (int) env('PAYMENTS_TIMEOUT', 3),
    'api_key' => env('PAYMENTS_API_KEY'),
],

// Output: env được resolve khi config bootstrap; application code đọc qua config('services.payments.*').
```

**Bản chất.** `env()` đọc process environment/.env trong giai đoạn config loading. Khi configuration đã cache, Laravel không load `.env`; `env()` trong application code có thể không trả giá trị `.env` mà developer thấy ở local.

**Khi dùng.** Chỉ gọi `env()` trong `config/*.php`, cast kiểu rõ ràng và đặt default an toàn. Không gọi trong controller/service để tránh khác biệt giữa uncached local và cached deployment.

> [!IMPORTANT]
> Không log giá trị `env()` hoặc đưa secret vào exception message, telemetry tag, config dump hay frontend response.

> [!WARNING]
> Oracle: chạy cùng code trước và sau `config:cache`; service chỉ đọc `config()` phải giữ behavior ổn định, còn `env()` ngoài config bootstrap phải được xem là lỗi kiến trúc.

#### `config()` đọc

```php
$timeout = (int) config('services.payments.timeout', 3);
$baseUrl = (string) config('services.payments.base_url');

// Output: application đọc config repository đã được resolve, có fallback nếu key không tồn tại.
```

**Bản chất.** `config()` đọc giá trị từ configuration repository đã boot. Đây là boundary ổn định để service/controller nhận setting mà không biết secret được inject từ đâu.

**Khi dùng.** Dùng key namespaced, type cast/validate ở config boundary và fail fast khi value bắt buộc thiếu. Config object nên được inject vào service nếu cần testability hoặc snapshot rõ hơn.

> [!NOTE]
> Oracle: cùng một process/release phải trả đúng type và version config đã deploy; missing required key phải fail tại startup/health gate, không đợi tới request charge đầu tiên.

#### `config([...])` ghi runtime

```php
config(['services.payments.timeout' => 1]);

$timeout = config('services.payments.timeout');
// Output: process hiện tại đọc 1; file .env, cache artifact và worker khác không thay đổi.
```

**Bản chất.** Gọi `config()` với array ghi vào in-memory repository của process hiện tại. Nó không persist, không rebuild cache và không đồng bộ giữa PHP-FPM workers/queue workers.

**Khi dùng.** Dùng trong test hoặc bootstrap override có chủ đích. Không dùng để rotate secret production hay làm feature flag phân tán; các process khác sẽ giữ value khác nhau.

> [!WARNING]
> Runtime config mutation trong long-lived process có thể rò state sang request/job sau nếu không reset; tránh ghi config theo input user.

> [!IMPORTANT]
> Oracle: ghi config trong một test/request không được làm worker hoặc process kế tiếp nhận value đó. Nếu request A đổi timeout và request B thấy giá trị mới ngoài chủ đích, process đã có shared mutable state nguy hiểm.

## Cache artifact và process lifecycle

#### `app()->configurationIsCached()`

```php
$state = [
    'configuration_cached' => app()->configurationIsCached(),
    'payments_timeout' => config('services.payments.timeout'),
];

// Output: biết process đang bootstrap từ cached configuration; không xác nhận secret value đúng.
```

**Bản chất.** Method này cho biết application đã load configuration cache hay chưa. Nó là diagnostic signal, không phải health check đầy đủ cho secret presence, version hoặc provider connectivity.

**Khi dùng.** Dùng trong diagnostics nội bộ đã authorize hoặc deploy verification. Chỉ expose boolean/version đã redact; không trả config repository hay secret ra endpoint public.

> [!NOTE]
> Đây chỉ là cache-state signal. Oracle deploy phải kiểm tra thêm artifact/release version và presence đã redact; `true` không chứng minh secret hợp lệ hoặc process đã restart đúng.

#### `php artisan config:cache`

```bash
php artisan config:cache
# Output: config được tổng hợp thành cache artifact; .env sẽ không được load trong bootstrap của release đó.
```

**Bản chất.** Command xóa/rebuild configuration cache theo deploy lifecycle. Giá trị được resolve tại thời điểm command chạy, nên secret injection timing quyết định artifact chứa gì.

**Khi dùng.** Chạy trong build/release step sau khi environment/secret đã được cung cấp theo policy. Kiểm tra config không chứa closure và không tạo artifact plaintext ở nơi không kiểm soát.

> [!IMPORTANT]
> Oracle: build cache trước khi inject secret sẽ tạo artifact rỗng/cũ dù command thành công. Release gate phải đọc một version/presence đã redact từ đúng artifact trước khi restart process.

#### `php artisan config:clear`

```bash
php artisan config:clear
# Output: cache artifact bị xóa; process boot sau đó sẽ resolve configuration theo bootstrap path hiện tại.
```

**Bản chất.** `config:clear` loại bỏ artifact, không restart process đã boot và không cập nhật worker memory. Chạy giữa traffic có thể làm behavior khác nhau giữa process mới/cũ.

**Khi dùng.** Dùng để repair/diagnose có kiểm soát hoặc trước khi rebuild. Trong deploy production nên có release protocol atomic thay vì clear cache tùy ý trên instance đang phục vụ.

> [!WARNING]
> `config:clear` không làm process đang chạy quên config cũ. Nếu instance mới boot uncached trong khi instance cũ dùng artifact cũ, behavior có thể lệch giữa request và rollback khó đoán.

#### `Worker/Octane restart`

```bash
php artisan queue:restart
# Output: worker nhận tín hiệu thoát sau job hiện tại; worker mới cần được supervisor khởi động lại với config mới.
```

**Bản chất.** Long-lived worker/Octane giữ config và dependency đã resolve trong memory. Restart là bước nạp artifact/secret mới, không phải migration hay verification tự động.

**Khi dùng.** Sau config/secret change, rollout restart theo supervisor/Horizon/Octane policy, quan sát old/new worker coexistence và drain job an toàn. PHP-FPM, scheduler và sidecar có lifecycle riêng; không giả định một command làm mới tất cả.

> [!WARNING]
> Oracle: sau rotation, không còn worker xử lý job bằng secret cũ ngoài overlap window. Kiểm tra process start time/config version đã redact, không chỉ kiểm tra command restart trả exit code 0.

## Secret rotation

#### `Crypt::encryptString()`

```php
$ciphertext = Crypt::encryptString($value);
$plaintext = Crypt::decryptString($ciphertext);

// Output: value được mã hóa/giải mã bằng APP_KEY; ciphertext cũ phụ thuộc key đã dùng lúc encrypt.
```

**Bản chất.** `Crypt` cung cấp confidentiality/integrity cho application value bằng `APP_KEY`. Nó không phải password hash và không tự hỗ trợ key rotation cho dữ liệu đã persist.

**Khi dùng.** Dùng cho dữ liệu cần giải mã lại, bảo vệ key bằng secret manager và kiểm soát access. Khi rotate `APP_KEY`, cần giữ decrypt key cũ trong migration window, re-encrypt dần rồi mới revoke key cũ.

> [!WARNING]
> Đổi `APP_KEY` mù có thể làm cookie, session hoặc encrypted attributes cũ không giải mã được.

> [!IMPORTANT]
> Oracle rotation: ciphertext tạo bằng key cũ phải đọc được trong migration window, ciphertext mới chỉ dùng key hiện tại, và dữ liệu đã migrate phải decrypt được sau khi revoke key cũ theo kế hoạch.

#### `Dual-read secret rotation`

```php
$keys = array_values(array_filter([
    config('services.provider.current_key'),
    config('services.provider.previous_key'),
]));

$verifiedWith = collect($keys)->first(
    fn (string $key): bool => hash_equals(hash_hmac('sha256', $raw, $key), $signature)
);

// Output: consumer chấp nhận current và previous trong overlap window; chỉ phát hành/sign bằng current.
```

**Bản chất.** Dual-read cho phép deploy consumer trước khi revoke secret cũ. Current/previous phải có version, expiry và metric để biết khi nào old traffic đã biến mất.

**Khi dùng.** Dùng cho webhook/HMAC/provider key nếu provider hỗ trợ overlap. Quy trình là add new → deploy readers → switch writers → observe → revoke old; rollback phải còn verify được dữ liệu trong window.

> [!NOTE]
> Oracle: metric phải cho biết còn bao nhiêu verification bằng `previous_key`; chỉ revoke khi usage về 0 hoặc nằm trong ngưỡng được phê duyệt, không dựa vào thời gian ước lượng.

## Ví dụ trọng tâm

```php
final class PaymentsClient
{
    public function __construct(private readonly HttpFactory $http) {}

    public function charge(array $payload): array
    {
        $baseUrl = (string) config('services.payments.base_url');
        $apiKey = (string) config('services.payments.api_key');

        if ($baseUrl === '' || $apiKey === '') {
            throw new RuntimeException('Payments configuration is incomplete.');
        }

        return $this->http->withToken($apiKey)
            ->timeout((int) config('services.payments.timeout', 3))
            ->post($baseUrl.'/charges', $payload)
            ->throw()
            ->json();
    }
}

// Output: service chỉ đọc config boundary; secret không lấy trực tiếp từ env và lỗi cấu hình fail fast.
```

Deploy flow đi kèm phải build config cache sau secret injection, restart mọi long-lived process, kiểm tra config version đã redact và theo dõi old/new secret usage trước khi revoke key cũ.

## So sánh API gần nghĩa

| API/command | Dùng khi | Khác biệt cần nhớ |
| --- | --- | --- |
| `env()` | Config bootstrap | Không dùng trong service runtime khi có config cache |
| `config()` đọc | Runtime application setting | Đọc repository/artifact đã boot |
| `config([...])` | Test/process-local override | Không persist và không sync worker |
| `config:cache` | Build release artifact | Timing secret injection rất quan trọng |
| `config:clear` | Xóa artifact để rebuild/diagnose | Không refresh process đã boot |
| `Crypt` | Reversible encryption | Không phải password hash; rotation cần migration |
| Secret manager | Runtime secret delivery/rotation | Cần adapter/cache/restart policy riêng |

## Lưu ý khi sử dụng

> [!WARNING]
> Secret có thể xuất hiện trong config cache, process environment, core dump, exception, log hoặc tracing. Hãy xác định data path và retention, không chỉ che giá trị ở response.

> [!NOTE]
> Health check chỉ nên báo configured/version/presence đã redact; không gọi provider destructive operation để chứng minh secret hợp lệ.

- Config key phải có namespace, type và validation rõ.
- Rollout secret mới theo overlap window; không đổi current key và revoke old cùng một bước nếu còn process cũ.
- Restart PHP-FPM, queue, Horizon, Octane và scheduler theo lifecycle thực tế.
- Test rollback khi config artifact mới đã được build nhưng worker cũ vẫn đang chạy.
- Phân biệt password hash, encryption key, HMAC secret, OAuth private key và API token; mỗi loại có rotation/recovery khác nhau.

## Tham khảo

- [Tài liệu Laravel 13 — Configuration](https://laravel.com/docs/13.x/configuration)
- [Tài liệu Laravel 13 — Encryption](https://laravel.com/docs/13.x/encryption)
- [Tài liệu Laravel 13 — Queues](https://laravel.com/docs/13.x/queues)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
