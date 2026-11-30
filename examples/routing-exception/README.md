# Lab: middleware, route binding và ánh xạ exception thành response

Mục tiêu: quan sát middleware vào/ra, implicit model binding, validation JSON và status code do exception handler tạo. Dùng ứng dụng Laravel 12 (PHP 8.2+) hoặc Laravel 13 (PHP 8.3+) mới với SQLite để chạy nhanh.

## Chuẩn bị dữ liệu

```bash
composer create-project laravel/laravel routing-lab
cd routing-lab
php artisan make:model Article -m
```

Migration:

```php
Schema::create('articles', function (Blueprint $table) {
    $table->id();
    $table->string('title');
    $table->boolean('published')->default(false);
    $table->timestamps();
});
```

Model `Article`:

```php
protected $fillable = ['title', 'published'];
protected function casts(): array { return ['published' => 'boolean']; }
```

Chạy `php artisan migrate`, rồi thêm fixture bằng seeder/Tinker có `published=true` và `published=false`.

## Middleware đo pipeline

Tạo `app/Http/Middleware/TraceRequest.php`:

```php
<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class TraceRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Request-Id', (string) str()->uuid());
        Log::info('request.in', ['request_id' => $id, 'path' => $request->path()]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);
        Log::info('request.out', ['request_id' => $id, 'status' => $response->getStatusCode()]);

        return $response;
    }
}
```

Đăng ký global middleware theo skeleton đang dùng. Trên Laravel 11/12 app skeleton, cấu hình trong `bootstrap/app.php` với `$middleware->append(TraceRequest::class)`; skeleton cũ có thể dùng `app/Http/Kernel.php`. Gửi request có `X-Request-Id: lab-1`, xem header và `storage/logs/laravel.log`. Middleware này minh họa trace, không phải chuẩn bảo mật hay distributed tracing đầy đủ.

## Routes và response

Trong `routes/api.php` nếu có sẵn (hoặc `routes/web.php`), thêm:

```php
use App\Http\Controllers\ArticleController;
use Illuminate\Support\Facades\Route;

Route::get('/articles/{article}', [ArticleController::class, 'show']);
Route::post('/articles', [ArticleController::class, 'store']);
```

Controller:

```php
<?php
namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ArticleController
{
    public function show(Article $article): JsonResponse
    {
        return response()->json(['id' => $article->id, 'title' => $article->title]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'published' => ['sometimes', 'boolean'],
        ]);

        $article = Article::create($data);
        return response()->json(['id' => $article->id], 201);
    }
}
```

Gửi header `Accept: application/json` để quan sát lỗi validation thành JSON 422. Khi model ID không tồn tại, implicit binding phải kết thúc trước controller bằng 404. Route `show` trong ví dụ chưa kiểm tra trạng thái publish/phân quyền; thêm policy trước khi dùng dữ liệu thật.

## Kiểm thử tích hợp

```php
use App\Models\Article;

it('returns a not found response when implicit binding misses', function () {
    $this->getJson('/articles/999999')->assertNotFound();
});

it('returns validation details as json', function () {
    $this->postJson('/articles', [])->assertUnprocessable()
        ->assertJsonValidationErrors(['title']);
});

it('returns a created response for valid input', function () {
    $this->postJson('/articles', ['title' => 'Pipeline'])->assertCreated();
    $this->assertDatabaseHas('articles', ['title' => 'Pipeline']);
});
```

Thêm test middleware để kiểm tra `X-Request-Id` được echo và correlation ID trong log nếu ứng dụng bật log assertion. Sau đó thử request không có `Accept: application/json`; response validation có thể redirect theo request type.

## Bài tập lần theo mã nguồn

Đặt breakpoint theo thứ tự: route matching → middleware `handle` trước `$next` → `SubstituteBindings` → controller → middleware sau `$next` → response. Lặp lại với ID không tồn tại và payload invalid; ghi class ném exception, handler chuyển đổi exception, status/header/body. Tìm implementation trong `vendor/laravel/framework` đúng version, vì response handling thay đổi theo cấu hình và major version.

## Giới hạn

Lab bỏ qua authentication, authorization policy, rate limiting, tenancy, pagination và production error reporting. Chưa chạy trong repo này; tạo project Laravel và chạy `php artisan test` để xác minh trên PHP/runtime của bạn.

## Thí nghiệm thực hành

Bài này cô lập the mechanism described by routing exception. Fixture phải khai báo actor, state trước khi chạy và side effect được phép; nếu không, một lệnh “pass” không chứng minh invariant nào.

## Tình huống gây lỗi

Với routing exception, cố ý tạo wrong renderer or sensitive error disclosure. Kiểm tra request outcome, persisted state và side effect; quyết định rõ hệ thống reject, retry, compensate hay tiếp tục với state hợp lệ.

## Kết quả cần quan sát

Evidence riêng của routing exception là route inventory and response matrix. Reset fixture giữa các lần chạy, giữ correlation/attempt ID và phân biệt static reasoning với runtime result.
