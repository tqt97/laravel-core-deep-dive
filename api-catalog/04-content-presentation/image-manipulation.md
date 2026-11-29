# Image manipulation API

> Laravel 13.x · Cần cài `intervention/image:^4.0` và PHP GD hoặc Imagick. Xử lý ảnh tốn CPU/RAM; upload lớn nên chuyển qua queue sau khi lưu source an toàn.

## Đọc ảnh và xử lý pipeline

```php
use Illuminate\Http\Request;

public function updateAvatar(Request $request)
{
    $validated = $request->validate([
        'avatar' => ['required', 'image', 'max:5120', 'dimensions:max_width=6000,max_height=6000'],
    ]);

    $path = $request->image('avatar')
        ->orient()
        ->cover(400, 400)
        ->toWebp()
        ->quality(82)
        ->store(path: 'avatars', disk: 'public');

    return response()->json(['path' => $path]);
}
```

`Request::image($key)` trả `Image|null`; validate key required và image trước khi xử lý. Image instance immutable: mỗi transformation trả instance mới, chain theo thứ tự và encode cuối một lần. `orient()` áp EXIF orientation trước crop/resize; bỏ qua có thể làm ảnh điện thoại xoay sai.

`store()` tạo filename duy nhất và trả path hoặc `false` nếu không lưu được. Kiểm tra kết quả khi `throw` storage chưa bật; lưu path vào DB trong flow có xử lý file orphan nếu transaction metadata rollback.

## Đọc từ disk, path, bytes và remote URL

```php
use Illuminate\Support\Facades\Image;

$image = Image::fromStorage('uploads/source.jpg', disk: 'private')
    ->cover(1200, 800)
    ->optimize(format: 'webp', quality: 78);

$dimensions = $image->dimensions();
$mime = $image->mimeType();
$path = $image->store(path: 'processed', disk: 's3');
```

Các nguồn đọc gồm `Image::fromUpload`, `fromStorage`, `fromPath`, `fromBytes`, `fromBase64`, `fromUrl`; lazy loading nghĩa là nguồn thường được đọc khi transform/encode, không nhất thiết ngay lúc tạo object.

Không gọi `fromUrl` với URL do user tùy ý cung cấp. Nó có thể mở đường SSRF vào localhost, metadata endpoint hoặc mạng nội bộ. Nếu cần remote import, whitelist host/protocol/IP, giới hạn redirect/timeout/bytes và xử lý DNS rebinding theo hạ tầng.

## Transformations và crop semantics

| API | Semantics | Dùng khi / lưu ý |
| --- | --- | --- |
| `resize($width, $height)` | Fit dimensions | Có thể thay tỷ lệ nếu ép cả hai chiều; chọn constrain semantics rõ |
| `scale(width: ...)` | Resize giữ aspect ratio | Thumbnail/preview không crop |
| `cover($width, $height)` | Resize rồi crop để phủ kín box | Avatar/card cần khung cố định; crop mặc định thường lấy tâm, dùng `crop(width, height, x:, y:)` hoặc focal-point logic riêng nếu subject lệch tâm |
| `contain($width, $height)` | Fit toàn ảnh trong khung | Giữ toàn bộ nội dung, có thể có padding/background |
| `crop(width, height, x, y)` | Crop vùng xác định | Tọa độ cần bounds check; input client không được tùy ý truy cập pixels quá lớn |
| `orient()` | Sửa hướng theo EXIF | Thường gọi trước crop/resize |
| `blur`, `sharpen`, `pixelate`, `greyscale` | Effect | Chi phí xử lý; dùng theo yêu cầu product, không phải sanitizer |

Pipeline transformations chạy theo thứ tự; crop trước resize khác resize rồi crop. Giới hạn dimensions, pixel count, animation frames, upload bytes, queue concurrency và timeout để tránh decompression bomb/RAM exhaustion.

Image instance hỗ trợ `when()`/`unless()` (Conditionable) để biến thể pipeline theo option đã validate; không chuyển thẳng input số tùy ý thành crop/resize dimensions vì có thể ép xử lý ảnh cực lớn.

```php
$image = $request->image('avatar')
    ->orient()
    ->when($validated['square'], fn ($image) => $image->cover(400, 400))
    ->unless($validated['keep_original_format'], fn ($image) => $image->toWebp());
```

## Encode, quality và storage

```php
$bytes = $image->toJpg()->quality(85)->toBytes();
$dataUri = $image->toPng()->toDataUri();
$path = $image->toWebp()->optimize()->storePublicly(path: 'thumbnails', disk: 'public');
```

- `toJpg`, `toPng`, `toWebp`, `toAvif` chọn output format; format hỗ trợ còn phụ thuộc driver/extensions/build.
- `quality()` bị clamp trong khoảng `1..100`; chất lượng/size là trade-off, nên đo trên ảnh representative.
- `optimize()` shortcut format/quality (mặc định WebP quality 70 theo docs); đặt tham số rõ nếu output contract cần ổn định.
- `toBytes`, `toBase64`, `toDataUri` materialize output trong memory; tránh base64 cho ảnh lớn qua JSON.
- `storePublicly()` đổi visibility thành public; private media cần `store()` trên private disk và cấp authorized/temporary URL.

JPG không hỗ trợ alpha transparency; chuyển PNG/WebP nếu cần nền trong. Đổi format có thể thay metadata/animation/color profile; kiểm tra ảnh động, EXIF, ICC profile và browser/client support.

## Metadata inspection và giới hạn bảo mật

```php
[$width, $height] = $image->dimensions();
$mime = $image->mimeType();
$extension = $image->extension();
$dominantColor = $image->dominantColor();
```

MIME/extension sau decode mô tả ảnh đã nhận diện, nhưng không thay HTTP validation/quarantine. Không tin filename/extension client; sinh storage key server-side. Scan/quarantine file nếu threat model yêu cầu; strip metadata location/EXIF khi privacy cần.

GD và Imagick có khác biệt capabilities/quality/memory. Local dev chạy được không chứng minh production driver, codec hay memory limit tương thích. Cần pin composer/package version và kiểm tra native extension trên mọi worker/runtime.

### Custom transformation và custom driver

Khi thao tác nghiệp vụ cần tái sử dụng trong pipeline, tạo class implement `Illuminate\Contracts\Image\Transformation` (ví dụ `Pixelate` có `size`), rồi đăng ký handler theo từng driver bằng `Image::transformUsing()`. Handler nhận ảnh Intervention và transformation object; cấu hình trong provider, không đăng ký lặp theo request:

```php
use App\Images\Transformations\Pixelate; // implement Transformation, public int $size
use Illuminate\Support\Facades\Image;
use Intervention\Image\Interfaces\ImageInterface;

Image::transformUsing('gd', Pixelate::class,
    fn (ImageInterface $image, Pixelate $transform) =>
        $image->pixelate($transform->size)
);

$processed = $request->image('photo')
    ->transform(new Pixelate(12))
    ->toWebp();
```

Custom transformation tách logic pipeline, còn custom driver phải implement contract xử lý toàn pipeline, dimensions và dominant color. Chỉ viết driver mới khi cần backend/codec không được GD/Imagick hỗ trợ; sai khác driver dễ làm output không nhất quán.

## Sync trong request hay queue

| Flow | Hợp khi | Trade-off |
| --- | --- | --- |
| Xử lý đồng bộ trước response | Ảnh nhỏ, giới hạn dimensions thấp, cần thumbnail ngay | Tăng latency/RAM web worker |
| Lưu source private rồi queue | Ảnh lớn/variants nhiều | Eventual consistency, cần trạng thái processing/retry/orphan cleanup |
| Client direct upload + xử lý queue | Serverless/băng thông lớn | Cần temporary upload URL, verify object sau upload, chống finalize giả |

Queue job nên truyền file path/ID, không serialize Image object/bytes khổng lồ. Handler idempotent: ghi variant deterministic hoặc versioned key, cập nhật trạng thái sau khi mọi output thành công, cleanup file tạm khi lỗi.

## Nguồn chính thức

- [Image Manipulation Laravel 13](https://laravel.com/docs/13.x/images)
- [Validation file/image](https://laravel.com/docs/13.x/validation#validating-files)
- [File Storage](https://laravel.com/docs/13.x/filesystem)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Custom transformations và drivers](https://laravel.com/docs/13.x/images)
