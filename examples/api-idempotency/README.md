# Lab: HTTP idempotency key cho endpoint tạo đơn

> Laravel 13.44.1 · PHP 8.3+ · Sanctum token + MySQL/PostgreSQL hoặc database được Laravel hỗ trợ. Lab dựng một API nhỏ trong app Laravel mới; chưa chạy runtime trong repo.

## Kết quả muốn đạt

Client có thể gửi lại cùng lệnh khi timeout mà không tạo đơn trùng. Server lưu kết quả để replay; dùng cùng key cho payload khác phải bị từ chối. Database unique constraint giải quyết cuộc đua giữa nhiều request. Đây là idempotency ở **command boundary**; webhook/queue consumer có event ID và vòng đời khác.

```mermaid
sequenceDiagram
    participant C as Client
    participant A as Laravel API
    participant DB as Database
    C->>A: POST + Idempotency-Key + payload
    A->>DB: BEGIN; claim key có unique index
    A->>DB: tạo order + lưu response
    A->>DB: COMMIT
    A-->>C: 201 + response
    C->>A: retry cùng key/payload
    A->>DB: đọc bản ghi đã hoàn tất
    A-->>C: replay response, không tạo order mới
```

## 1. Khởi tạo và schema

```shell
composer create-project laravel/laravel:^13.0 idempotency-lab
cd idempotency-lab
php artisan install:api
php artisan make:model IdempotencyRequest -m
php artisan make:model Order -m
```

Migration `idempotency_requests`:

```php
Schema::create('idempotency_requests', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->string('operation', 100);
    $table->char('key_hash', 64);
    $table->char('request_hash', 64);
    $table->string('state', 20);
    $table->unsignedSmallInteger('response_status')->nullable();
    $table->json('response_body')->nullable();
    $table->timestamp('expires_at');
    $table->timestamps();

    $table->unique(['user_id', 'operation', 'key_hash']);
    $table->index('expires_at');
});
```

Lưu hash của key thay vì raw key. `operation` phân vùng theo route/command version; nếu app multi-tenant, thêm `tenant_id` vào scope và unique key. Giữ record lâu hơn retry window của client/proxy; cleanup chỉ xóa record hết hạn sau khi chính sách retention cho phép. Không xóa record đang xử lý theo TTL ngắn.

Migration `orders` tối thiểu:

```php
Schema::create('orders', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('user_id')->constrained();
    $table->string('status', 24);
    $table->unsignedBigInteger('total_minor');
    $table->timestamps();
});
```

Model `IdempotencyRequest` cho phép các field được server quản lý và cast JSON:

```php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class IdempotencyRequest extends Model
{
    protected $fillable = [
        'user_id', 'operation', 'key_hash', 'request_hash', 'state',
        'response_status', 'response_body', 'expires_at',
    ];

    protected function casts(): array
    {
        return ['response_body' => 'array', 'expires_at' => 'datetime'];
    }
}
```

Thêm `HasApiTokens` vào `User` theo hướng dẫn Sanctum. Tạo user/token trong Tinker; chỉ dùng token lab, không commit token vào repo:

```php
$user = App\Models\User::factory()->create();
$user->createToken('idempotency-lab')->plainTextToken;
```

## 2. Route: replay an toàn trong transaction

Đặt route trong `routes/api.php` sau `install:api`:

```php
use App\Models\IdempotencyRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

Route::post('/orders', function (Request $request) {
    $data = $request->validate([
        'plan' => ['required', 'string', 'in:starter,pro'],
        'quantity' => ['required', 'integer', 'min:1', 'max:10'],
        'note' => ['nullable', 'string', 'max:200'],
    ]);

    $key = Validator::make(
        ['key' => $request->header('Idempotency-Key')],
        ['key' => ['required', 'string', 'min:16', 'max:255']],
    )->validate()['key'];

    $operation = 'orders.store.v1';
    $keyHash = hash('sha256', $key);
    $requestHash = hash('sha256', json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    ));

    return DB::transaction(function () use ($request, $data, $operation, $keyHash, $requestHash) {
        $now = now();
        $scope = [
            'user_id' => $request->user()->getKey(),
            'operation' => $operation,
            'key_hash' => $keyHash,
        ];

        // Thử claim bằng unique index trước khi tạo consistent-read snapshot.
        $inserted = DB::table('idempotency_requests')->insertOrIgnore($scope + [
            'request_hash' => $requestHash,
            'state' => 'processing',
            'expires_at' => $now->copy()->addDay(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Locking read là current read trên MySQL; PostgreSQL mặc định READ COMMITTED.
        // Nếu ứng dụng đổi isolation level, kiểm chứng lại race/retry trên engine đó.
        $record = IdempotencyRequest::query()
            ->where($scope)
            ->lockForUpdate()
            ->first();

        if (! $record) {
            throw new RuntimeException('Không tạo được idempotency row; kiểm tra constraint/database error.');
        }

        if ($inserted === 0) {
            if (! hash_equals($record->request_hash, $requestHash)) {
                return response()->json(['message' => 'Idempotency key đã dùng với payload khác.'], 409);
            }

            if ($record->expires_at->isPast()) {
                return response()->json(['message' => 'Idempotency key đã hết hạn; hãy tạo key mới.'], 409);
            }

            if ($record->state !== 'completed') {
                // Trong thiết kế này processing không được commit riêng khỏi kết quả.
                return response()->json(['message' => 'Yêu cầu đang được xử lý; hãy retry sau.'], 409, [
                    'Retry-After' => '2',
                ]);
            }

            return response()->json($record->response_body, $record->response_status, [
                'Idempotency-Replayed' => 'true',
            ]);
        }

        // Bảng giá hardcode chỉ để lab; không nhận giá/tổng tiền từ client.
        $unitPrices = ['starter' => 500, 'pro' => 2500];
        $totalMinor = $unitPrices[$data['plan']] * $data['quantity'];

        // Chỉ thao tác DB trong closure. Catalog/authorization production phải do server quyết định.
        $orderId = DB::table('orders')->insertGetId([
            'user_id' => $request->user()->getKey(),
            'status' => 'pending',
            'total_minor' => $totalMinor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $body = ['data' => ['id' => $orderId, 'status' => 'pending']];
        $record->forceFill([
            'state' => 'completed',
            'response_status' => 201,
            'response_body' => $body,
        ])->save();

        return response()->json($body, 201, ['Idempotency-Replayed' => 'false']);
    }, attempts: 3);
})->middleware('auth:sanctum');
```

Đây là route học tập, không phải checkout production: bảng giá được hardcode ở server. Trong nghiệp vụ thật, client gửi product/variant IDs; server đọc giá từ catalog có thẩm quyền, kiểm tra quyền/tồn kho và tính tiền bằng integer minor units/decimal policy. Thay closure bằng application action có transaction rõ ràng, nhưng không lồng transaction/retry mù quáng.

Unique index là trọng tài cuộc đua. Lab dùng `insertOrIgnore()` rồi locking read để lấy row thắng cuộc; không chạy một SELECT thường trước bước claim, vì snapshot isolation của MySQL có thể khiến transaction không nhìn thấy row vừa commit sau khi insert conflict. `insertOrIgnore()` có thể bỏ qua nhiều loại lỗi trên một số driver: nếu không tìm được row theo unique scope, code fail closed và cần điều tra constraint/schema thay vì tiếp tục. Kiểm chứng trên isolation level/driver thật. Transaction bao record, business write và response snapshot nên `processing` không được commit đơn lẻ; nếu tách claim ra transaction riêng, cần lease/recovery protocol cho process chết.

Hash mẫu dựa trên validated fields cố định. Với JSON lồng nhau, định nghĩa canonicalization rõ (key ordering, number/string, defaults, array ordering, khác biệt field vắng mặt và explicit `null`) để hai payload tương đương không bị coi khác nhau. Chỉ hash field ảnh hưởng command; bỏ metadata như trace ID.

## 3. Gọi API và quan sát contract

Tạo một token riêng trong Tinker, sau đó:

```powershell
curl.exe -i -X POST http://127.0.0.1:8000/api/orders `
  -H "Authorization: Bearer YOUR_LAB_TOKEN" `
  -H "Accept: application/json" `
  -H "Content-Type: application/json" `
  -H "Idempotency-Key: 5f0f1b7e-5d4d-4f72-9132-retry-lab" `
  -d '{"plan":"starter","quantity":1,"note":"lab"}'
```

Gửi lại chính xác request: status/body giữ nguyên, header replay chuyển thành `true`, chỉ có một order. Cùng key nhưng đổi `plan` hoặc `quantity`: trả 409 và không thêm order. Key mới: tạo order mới. Không gửi key: validation 422. Token thiếu/sai: 401.

Đọc lại hàng `idempotency_requests`: chỉ lưu hash key, hash request, state, status/body và expiry; không lưu bearer token. Thử hai request đồng thời cùng key từ hai process/worker; unique constraint phải bảo đảm chỉ một transaction tạo order. Một PHP dev server single-worker có thể tuần tự hóa request nên không chứng minh race.

## 4. Quy tắc và giới hạn

- Idempotency key không thay authentication, authorization, validation, unique constraint của business data hay inventory locking.
- Key được scope theo actor + operation (và tenant nếu có). Không dùng một key global cho mọi người dùng.
- Cùng key + cùng request hash → replay; cùng key + hash khác → conflict. Chọn rõ policy status/body/header được lưu và replay.
- Không gọi payment/email/broker trong transaction closure. Ghi transactional outbox cùng transaction; xem [outbox relay lab](../outbox-relay/README.md).
- Timeout sau khi server commit nhưng trước response là trường hợp chính; client phải retry với đúng key và payload.
- Đặt quota/giới hạn độ dài key, rate limit, retention và cơ chế cleanup. Không cho client dò response của actor khác.
- Nếu muốn trả `202 Processing` trước khi hoàn thành command, cần mô hình state/lease/owner token riêng và endpoint polling; đây không phải cùng contract với transaction nguyên tử ngắn.

### Tài liệu liên quan

- [Reliable workflows](../../topics/10-reliable-workflows/README.md) phân biệt command idempotency, event dedupe và provider idempotency.
- [Validation API](../../api-catalog/02-http-security/validation-and-requests.md) · [Sanctum/Passport](../../api-catalog/02-http-security/api-authentication-tokens-jwt-and-passport.md) · [Eloquent create-if-absent](../../api-catalog/01-eloquent-database/eloquent-query-and-write.md).
- [Laravel Eloquent: retrieving or creating](https://laravel.com/docs/13.x/eloquent#retrieving-or-creating-models) · [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum).

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by api idempotency. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với api idempotency, cố ý tạo same key with different payload or concurrent first write. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của api idempotency là unique constraint, cached response and conflict status. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
