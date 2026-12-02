# Image manipulation API

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample mô tả contract ở mức tài liệu, chưa chạy trong ứng dụng của repo. Hãy khóa image driver, codec, giới hạn resource và storage policy trước khi đưa pipeline vào production.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Đọc ảnh và xử lý pipeline](#oc-anh-va-xu-ly-pipeline)
- [Đọc từ disk, path, bytes và remote URL](#oc-tu-disk-path-bytes-va-remote-url)
- [Transformations và crop semantics](#transformations-va-crop-semantics)
- [Encode, quality và storage](#encode-quality-va-storage)
- [Metadata inspection và giới hạn bảo mật](#metadata-inspection-va-gioi-han-bao-mat)
- [Sync trong request hay queue](#sync-trong-request-hay-queue)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `resize()` / `scale()` | Đổi kích thước, giữ hoặc ép tỷ lệ theo API | Xác định aspect ratio và giới hạn pixel trước khi xử lý |
| `cover()` | Resize rồi crop để lấp đầy khung | Có thể cắt nội dung ở cạnh |
| `contain()` | Resize để nằm gọn trong khung | Có thể tạo vùng nền/letterbox |
| `crop()` | Cắt vùng tọa độ hoặc kích thước cụ thể | Tọa độ phụ thuộc orientation và kích thước ảnh đã decode |
| `orient()` | Áp EXIF orientation vào pixel | Nên chạy trước crop/resize |
| `when()` / `unless()` | Chọn pipeline theo điều kiện | Callback phải trả image pipeline, không giấu I/O |
| `Image::fromUrl(...)` / `Image::fromStorage(...)` | Đọc source từ remote hoặc disk | Remote URL là SSRF boundary; disk path là authorization boundary |
| MIME/extension validation | Kiểm tra file trước decode | Không tin extension client; cần giới hạn bytes/pixels/frames |
| Driver/handler registration | Chọn GD/Imagick hoặc image handler | Driver khác nhau có thể khác màu, metadata và memory behavior |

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
// Output: response chứa storage path của variant đã encode; lỗi decode/storage phải đi qua error policy của endpoint.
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
// Output: source private được transform; dimensions/mime đọc từ image object và path là key trên disk `s3`.
```

Các nguồn đọc gồm `Image::fromUpload`, `fromStorage`, `fromPath`, `fromBytes`, `fromBase64`, `fromUrl`; lazy loading nghĩa là nguồn thường được đọc khi transform/encode, không nhất thiết ngay lúc tạo object.

Không gọi `fromUrl` với URL do user tùy ý cung cấp. Nó có thể mở đường SSRF vào localhost, metadata endpoint hoặc mạng nội bộ. Nếu cần remote import, whitelist host/protocol/IP, giới hạn redirect/timeout/bytes và xử lý DNS rebinding theo hạ tầng.

#### `Image::fromStorage(...)`

```php
$image = Image::fromStorage('uploads/source.jpg', disk: 'private');
$preview = $image->scale(width: 800)->toWebp()->toBytes();
// Output: source được đọc từ disk đã chọn; bytes preview được tạo từ image object, không expose path private.
```

**Bản chất.** `fromStorage()` tạo image từ filesystem disk abstraction, tách nguồn lưu trữ khỏi transformation pipeline. Đọc thành công không đồng nghĩa file đã được authorize theo tenant hoặc đã an toàn để public.

**Khi dùng.** Dùng cho source đã được server resolve bằng path/ID và disk private. Với path từ request, kiểm tra ownership, canonical path và symlink boundary trước khi đọc.

> [!WARNING]
> Khi kiểm tra, tenant A không thể đọc path của tenant B dù biết filename; disk read lỗi phải có outcome rõ và không leak absolute path. Không thay `fromUrl()` bằng path user tùy ý để né SSRF mà bỏ qua authorization.

#### `Image::fromUrl(...)`

```php
$image = Image::fromUrl($trustedUrl, timeout: 3)
    ->scale(width: 1200);
// Output: image được đọc từ remote source đã allowlist rồi đưa vào transformation pipeline.
```

**Bản chất.** `fromUrl()` mở network boundary trước khi image handler decode bytes. Nó không tự biến URL thành trusted input, không tự chống SSRF đầy đủ và không bảo đảm remote server trả đúng MIME/size đã quảng cáo.

**Khi dùng.** Chỉ dùng với URL được server resolve từ provider/allowlist. Với user-provided URL, dùng import service có DNS/IP policy, redirect limit, connect/read timeout, byte/pixel limit và quarantine.

> [!WARNING]
> Khi kiểm tra, request tới localhost, private IP, metadata endpoint, redirect chain và response vượt byte limit đều bị chặn trước decode. Timeout không thay allowlist; DNS resolution/redirect cần được kiểm soát ở network layer.

#### `Image::read(...)`

```php
$image = Image::read($uploadedFile);
$preview = $image->cover(1200, 800)->toWebp()->toBytes();
// Output: source bytes/upload object được decode thành image; preview chỉ được tạo sau validation/resource checks.
```

**Bản chất.** `read()` là entrypoint decode từ một input đã có trong application boundary, khác `fromUrl()` ở chỗ caller chịu trách nhiệm lấy bytes. Decode vẫn có thể tiêu tốn CPU/RAM trước transformation.

**Khi dùng.** Dùng sau file validation/quarantine và khi input đã được server kiểm soát. Tách decode khỏi storage persistence để có thể reject trước khi ghi file public.

> [!NOTE]
> Khi kiểm tra, input không đúng format, vượt pixel/byte/frame budget hoặc decode lỗi bị reject với error contract rõ; không trả 500 kèm raw parser path/exception cho client.

#### `Image::fromUpload(...)`

```php
$image = Image::fromUpload($request->file('avatar'));
// Output: uploaded file được đưa vào image pipeline; validation/ownership vẫn thuộc caller.
```

**Bản chất.** `fromUpload()` lấy một uploaded-file object làm source và nối nó vào decoder. API này nhận boundary từ HTTP upload, nên không tự đảm bảo MIME, byte size, pixel budget, virus scan hoặc tenant ownership đã được kiểm tra.

**Khi dùng.** Dùng sau request validation và trước khi lưu variant. Giữ file upload ở quarantine/private location cho tới khi decode, policy và persistence đều thành công.

> [!WARNING]
> Khi kiểm tra, upload giả extension, quá giới hạn hoặc không decode được bị reject trước public storage; lỗi không trả absolute path/parser detail. `fromUpload()` không thay thế validation rule hoặc malware scanning.

#### `Image::fromPath(...)`

```php
$image = Image::fromPath($absolutePath);
$size = $image->dimensions();
// Output: file tại path server-controlled được decode; dimensions chỉ có sau khi handler đọc source.
```

**Bản chất.** `fromPath()` đọc file từ filesystem path cụ thể, bỏ qua abstraction disk của Laravel. Path resolution, permission, symlink policy và cleanup thuộc application boundary trước khi API được gọi.

**Khi dùng.** Dùng cho file tạm hoặc artifact đã được server tạo trong thư mục allowlist. Với object storage, dùng disk API/`fromStorage()` để không biến storage key thành local path giả định.

> [!WARNING]
> Khi kiểm tra, path ngoài allowlist, symlink tới secret hoặc file của tenant khác không được đọc. Không nối path từ request; canonicalize và kiểm tra ownership trước decode.

#### `Image::fromBytes(...)`

```php
$image = Image::fromBytes($downloadedBytes);
$preview = $image->scale(width: 640)->toWebp()->toBytes();
// Output: bytes đã được caller tải và kiểm soát được decode; remote fetch policy không nằm trong API này.
```

**Bản chất.** `fromBytes()` decode raw bytes đã nằm trong memory. Nó tách network/storage fetch khỏi image decoder, nhưng không làm mất rủi ro decompression bomb, malformed payload hoặc memory exhaustion.

**Khi dùng.** Dùng khi HTTP client/storage adapter đã áp timeout, allowlist, byte limit và quarantine. Tránh truyền payload không giới hạn từ request hoặc queue trực tiếp vào decoder.

> [!WARNING]
> Khi kiểm tra, input vượt byte/pixel/frame budget bị reject trước transformation; không log raw bytes và không coi việc fetch thành công là bằng chứng content an toàn.

#### `Image::fromBase64(...)`

```php
$image = Image::fromBase64($dataUri);
$bytes = $image->toPng()->toBytes();
// Output: data URI/base64 được decode thành image; base64 overhead và MIME policy vẫn phải được kiểm soát.
```

**Bản chất.** `fromBase64()` nhận text encoding thay vì file/bytes trực tiếp, nên phải xử lý prefix, alphabet, padding và giới hạn kích thước trước khi decode. MIME trong data URI là metadata không đáng tin nếu chưa đối chiếu bytes thật.

**Khi dùng.** Dùng cho payload inline nhỏ đã có size limit và schema rõ. Với ảnh lớn, dùng multipart/object upload để tránh nhân đôi memory do base64 và không đưa data URI tùy ý vào public HTML.

> [!WARNING]
> Khi kiểm tra, base64 malformed, payload vượt limit hoặc MIME không allowlist bị reject trước image decode; không dùng MIME prefix để cấp quyền lưu public hay bỏ qua content sniffing.

## Transformations và crop semantics

#### `resize($width, $height)`

```php
$thumbnail = $request->image('avatar')->resize(1200, 800);

// Output: pipeline tạo ảnh 1200x800 theo contract của driver; ảnh có thể bị méo nếu tỷ lệ nguồn khác tỷ lệ đích.
```

**Bản chất.** `resize()` yêu cầu kích thước đích cụ thể và có thể ép cả chiều rộng lẫn chiều cao. Nó không tự biểu đạt ý định “giữ tỷ lệ” hay “lấp đầy khung”; hai ý định đó thuộc `scale()` và `cover()`.

**Khi dùng.** Dùng khi kích thước đích đã biết và chấp nhận semantics fit của driver. Nếu phải giữ tỷ lệ, dùng `scale()`; nếu phải lấp đầy khung, dùng `cover()`.

> [!NOTE]
> Khi kiểm tra, ảnh output có đúng dimensions đã yêu cầu; nếu tỷ lệ nguồn khác tỷ lệ đích, test riêng việc có chấp nhận distortion hay phải đổi sang `scale()`/`cover()`. Pixel limit đầu vào vẫn phải được áp dụng trước decode.

#### `scale(width: ...)`

```php
$thumbnail = $request->image('avatar')->scale(width: 1200);

// Output: chiều rộng là 1200; chiều cao được suy ra để giữ aspect ratio của ảnh nguồn.
```

**Bản chất.** `scale()` thay đổi kích thước theo một chiều và giữ tỷ lệ nguồn, nên phù hợp preview không crop. Kết quả không nhất thiết có đúng box dimensions như `cover()`.

**Khi dùng.** Dùng cho preview không được phép méo ảnh. So với `resize()`, API này ưu tiên tỷ lệ; vẫn cần giới hạn pixel count đầu vào.

> [!NOTE]
> Khi kiểm tra, một chiều được giữ tỷ lệ theo nguồn và không có pixel ở cạnh bị cắt. Ảnh panorama/ảnh cực lớn vẫn cần giới hạn pixel trước khi gọi `scale()`.

#### `cover($width, $height)`

```php
$avatar = $request->image('avatar')->cover(400, 400);

// Output: ảnh output phủ kín box 400x400; vùng ngoài crop box bị loại bỏ.
```

**Bản chất.** `cover()` scale ảnh đủ lớn để lấp đầy box rồi crop phần dư. Nó ưu tiên kích thước box hơn việc giữ toàn bộ nội dung; focal point mặc định không phải lúc nào cũng nằm ở tâm chủ thể.

**Khi dùng.** Dùng cho avatar/card cần box cố định. Nếu nội dung ở rìa quan trọng, chọn `contain()` hoặc crop theo focal point thay vì crop tâm mặc định.

> [!NOTE]
> Khi kiểm tra, output luôn đủ 400x400 và test ảnh có chủ thể sát mép. Nếu crop tâm làm mất nội dung, chuyển sang `crop(..., x:, y:)` sau khi tính focal point từ server-side metadata.

#### `crop(width, height, x:, y:)`

```php
$face = $request->image('avatar')->crop(width: 400, height: 400, x: 120, y: 80);
$legacyFace = $request->image('avatar')->crop(400, 400, 120, 80);

// Output: cả hai invocation tạo crop box (120, 80, 400x400) sau khi orientation đã được chuẩn hóa.
```

**Bản chất.** `crop()` chọn một vùng pixel cụ thể; `x`/`y` là tọa độ trên ảnh tại thời điểm gọi. Named arguments làm rõ ý nghĩa tọa độ, còn positional arguments giữ tương thích với code legacy nhưng dễ đảo thứ tự. Gọi `orient()` trước đó nếu tọa độ đến từ editor hiển thị ảnh đã xoay.

**Khi dùng.** Dùng khi crop box đến từ focal point/editor. Ưu tiên named arguments ở code mới; chỉ dùng positional khi contract của driver/legacy đã cố định. Validate tọa độ không âm và không vượt bounds; không tin crop coordinates từ client nếu chúng ảnh hưởng resource khác.

> [!NOTE]
> Khi kiểm tra, named và positional invocation phải tạo cùng crop box; crop ngoài bounds phải bị reject trước decode/transform và không được thay đổi resource hoặc tenant scope.

#### `contain($width, $height)`

```php
$poster = $request->image('poster')->contain(1200, 630, background: 'ffffff');

// Output: toàn bộ ảnh nằm trong box 1200x630; phần trống dùng background đã chọn.
```

**Bản chất.** `contain()` scale ảnh để toàn bộ nội dung nằm trong box, nên một chiều có thể nhỏ hơn kích thước box. Background/letterbox là một phần của output contract và cần ổn định giữa driver.

**Khi dùng.** Dùng cho poster/document preview cần giữ toàn bộ nội dung. So với `cover()`, nó không hy sinh pixel ở cạnh nhưng output có thể không đầy khung.

> [!NOTE]
> Khi kiểm tra, không có pixel nội dung bị crop và output có background đúng policy. Nếu client yêu cầu ảnh lấp đầy tile, `contain()` là lựa chọn sai; dùng `cover()`.

#### `blur()`, `sharpen()`, `pixelate()` và `greyscale()`

```php
$soft = $image->blur(8);
$crisp = $image->sharpen(10);
$redactionPreview = $image->pixelate(12);
$monochrome = $image->greyscale();

// Output: mỗi call trả về pipeline đã biến đổi pixel; không tạo file và không xóa source.
```

**Bản chất.** Đây là nhóm transformation trên pixel: `blur()` làm mềm chi tiết, `sharpen()` tăng tương phản cạnh, `pixelate()` thay vùng bằng các ô pixel và `greyscale()` bỏ thông tin màu. Chúng thường giữ dimensions nhưng thứ tự gọi, driver, alpha và encoder có thể ảnh hưởng output.

**Khi dùng.** Dùng cho hiệu ứng UI, thumbnail hoặc preview đã có policy rõ. Không dùng `blur()`/`pixelate()` để che secret, khuôn mặt hoặc dữ liệu cá nhân như một biện pháp bảo mật; nếu cần loại bỏ dữ liệu, crop/xóa vùng hoặc không phát hành pixel gốc. `sharpen()` cũng không khôi phục chi tiết đã mất và có thể khuếch đại artefact.

> [!WARNING]
> Khi kiểm tra, dimensions/alpha và vùng biến đổi phải đúng trên fixture đại diện, còn output sau encode phải đo thêm byte size và thời gian xử lý. Negative case phải chứng minh dữ liệu nhạy cảm không còn trong output; một ảnh “nhìn mờ” không phải bằng chứng redaction an toàn.

#### `orient()`

```php
$normalized = $request->image('camera-upload')->orient();

// Output: pixel được normalize theo EXIF orientation để crop/resize dùng hệ tọa độ nhìn thấy.
```

**Bản chất.** `orient()` chuyển orientation metadata thành hướng pixel mà các transformation tiếp theo nhìn thấy. Nó không tự strip toàn bộ EXIF và không thay validation/quarantine.

**Khi dùng.** Gọi trước `crop()`/`resize()` khi ảnh từ camera có EXIF orientation. Metadata EXIF có thể bị giữ/xóa riêng; không coi `orient()` là metadata sanitizer.

> [!NOTE]
> Khi kiểm tra, ảnh chụp portrait không bị crop theo hệ tọa độ chưa xoay; test cả file không có EXIF và file có từng orientation value. Gọi trước crop/resize khi coordinates được tính từ UI.

#### `when()`

```php
$processed = $image->when(
    $validated['square'],
    fn ($image) => $image->cover(400, 400),
    fn ($image) => $image->scale(width: 800),
);

// Output: chỉ nhánh square hoặc nhánh preview được áp dụng; callback còn lại không chạy.
```

**Bản chất.** `when()` chọn callback theo điều kiện và trả lại image pipeline để chain tiếp. Nó không trì hoãn I/O theo nghĩa queue và không nên chứa upload/query/dispatch ẩn.

**Khi dùng.** Dùng để biểu đạt pipeline theo policy đã validate. Callback nên thuần transformation; không upload, query hoặc dispatch job ẩn trong chain.

> [!NOTE]
> Khi kiểm tra, điều kiện `true` chỉ chạy callback nhánh đầu, `false` chạy nhánh fallback; cả hai nhánh phải trả cùng loại pipeline. Validate boolean/policy trước khi đưa vào transformation.

#### `unless()`

```php
$processed = $image->unless(
    $validated['keep_original_format'],
    fn ($image) => $image->toWebp()->quality(82),
);
// Output: transformation chỉ chạy khi điều kiện là false; true giữ nguyên format pipeline hiện tại.
```

**Bản chất.** `unless()` là nhánh phủ định của `when()`: callback chính chạy khi điều kiện false. Nó chỉ điều khiển composition của pipeline, không tạo queue/deferred execution và không validate input thay caller.

**Khi dùng.** Dùng cho policy kiểu “trừ khi giữ format gốc”; nếu điều kiện có nhiều nhánh nghiệp vụ, dùng service/policy rõ ràng thay vì chain boolean khó đọc.

> [!NOTE]
> Khi kiểm tra, `true` không encode lại và `false` chỉ encode một lần; test cả hai nhánh để tránh vô tình làm mất metadata hoặc tăng chi phí xử lý.

| API | Semantics | Dùng khi / lưu ý |
| --- | --- | --- |
| `resize($width, $height)` | Fit dimensions | Có thể thay tỷ lệ nếu ép cả hai chiều; chọn constrain semantics rõ |
| `scale(width: ...)` | Resize giữ aspect ratio | Thumbnail/preview không crop |
| `cover($width, $height)` | Resize rồi crop để phủ kín box | Avatar/card cần khung cố định; crop mặc định thường lấy tâm, dùng `crop(width, height, x:, y:)` hoặc focal-point logic riêng nếu subject lệch tâm |
| `contain($width, $height)` | Fit toàn ảnh trong khung | Giữ toàn bộ nội dung, có thể có padding/background |
| `crop(width, height, x, y)` | Crop vùng xác định | Tọa độ cần bounds check; input client không được tùy ý truy cập pixels quá lớn |
| `orient()` | Sửa hướng theo EXIF | Thường gọi trước crop/resize |
| `blur()`, `sharpen()`, `pixelate()`, `greyscale()` | Effect trên pixel | Chi phí xử lý; không phải sanitizer hay cơ chế ẩn dữ liệu nhạy cảm |

Pipeline transformations chạy theo thứ tự; crop trước resize khác resize rồi crop. Giới hạn dimensions, pixel count, animation frames, upload bytes, queue concurrency và timeout để tránh decompression bomb/RAM exhaustion.

Image instance hỗ trợ `when()`/`unless()` (Conditionable) để biến thể pipeline theo option đã validate; không chuyển thẳng input số tùy ý thành crop/resize dimensions vì có thể ép xử lý ảnh cực lớn.

```php
$image = $request->image('avatar')
    ->orient()
    ->when($validated['square'], fn ($image) => $image->cover(400, 400))
    ->unless($validated['keep_original_format'], fn ($image) => $image->toWebp());
// Output: pipeline giữ orientation, chỉ chọn một branch kích thước và đổi format khi policy cho phép.
```

## Encode, quality và storage

```php
$bytes = $image->toJpeg()->quality(85)->toBytes();
$dataUri = $image->toPng()->toDataUri();
$path = $image->toWebp()->optimize()->storePublicly(path: 'thumbnails', disk: 'public');
// Output: bytes/data URI được materialize trong memory; path là storage key của file public.
```

- `toJpeg`, `toPng`, `toWebp`, `toAvif` chọn output format; format hỗ trợ còn phụ thuộc driver/extensions/build.
- `quality()` bị clamp trong khoảng `1..100`; chất lượng/size là trade-off, nên đo trên ảnh representative.
- `optimize()` shortcut format/quality (mặc định WebP quality 70 theo docs); đặt tham số rõ nếu output contract cần ổn định.
- `toBytes`, `toBase64`, `toDataUri` materialize output trong memory; tránh base64 cho ảnh lớn qua JSON.
- `storePublicly()` đổi visibility thành public; private media cần `store()` trên private disk và cấp authorized/temporary URL.

JPG không hỗ trợ alpha transparency; chuyển PNG/WebP nếu cần nền trong. Đổi format có thể thay metadata/animation/color profile; kiểm tra ảnh động, EXIF, ICC profile và browser/client support.

#### `toWebp()`

```php
$webp = $image->toWebp();
$bytes = $webp->toBytes();
// Output: image được materialize thành bytes WebP; chưa có file nào được ghi vào storage.
```

**Bản chất.** `toWebp()` chọn WebP encoder cho image pipeline và trả về image instance đã đổi format. API này chỉ quyết định representation; nó chưa quyết định quality, storage visibility hay URL phân phối.

**Khi dùng.** Dùng khi client/browser target hỗ trợ WebP hoặc application có fallback rõ ràng. Nếu cần giữ alpha, animation hoặc color profile, phải kiểm tra driver/codec cụ thể thay vì coi mọi input đều chuyển đổi losslessly.

> [!NOTE]
> Khi kiểm tra, MIME/extension của bytes cuối là WebP và output chỉ được encode khi pipeline materialize (`toBytes`, `store`, response...). `toWebp()` không chứng minh output đã được lưu thành công và không nên được dùng để bỏ qua kiểm tra browser compatibility.

#### `quality(...)`

```php
$preview = $image->toWebp()->quality(82);
$bytes = $preview->toBytes();
// Output: WebP được encode với quality policy 82 khi bytes được materialize; kích thước thực tế phụ thuộc input/driver.
```

**Bản chất.** `quality()` đặt tham số chất lượng cho encoder kế tiếp trong pipeline; đây là trade-off giữa kích thước, chi tiết và thời gian encode, không phải một tiêu chuẩn chất lượng tuyệt đối giữa JPEG/WebP/AVIF hoặc giữa các driver.

**Khi dùng.** Dùng quality profile theo loại asset, ví dụ thumbnail và ảnh gốc có ngưỡng khác nhau. Đặt giá trị từ server-side policy, đo trên fixture đại diện và không lấy số quality từ request làm giới hạn tài nguyên duy nhất.

> [!NOTE]
> Khi kiểm tra, phải kiểm tra byte size, visual tolerance và thời gian encode trên driver production; cùng một số `82` không đảm bảo cùng kích thước hoặc chất lượng cảm nhận. Quality cao hơn cũng có thể làm queue/memory cost tăng.

#### `storePublicly(...)`

```php
$path = $image->toWebp()->quality(82)->storePublicly(
    path: 'thumbnails',
    disk: 'public',
);
// Output: file được ghi với visibility public và trả storage key; đây mới là bằng chứng persistence, không phải encode riêng lẻ.
```

**Bản chất.** `storePublicly()` materialize image, ghi bytes vào disk và yêu cầu visibility public. Đây là storage side effect tách biệt với transformation; nó không tự tạo transaction chung với việc ghi metadata vào database hoặc invalidate CDN.

**Khi dùng.** Dùng cho asset thực sự public, không chứa PII/secret và có cache policy phù hợp. Media private nên dùng private disk rồi cấp URL có authorization/expiry; job retry cần key/version/idempotency strategy rõ ràng.

> [!WARNING]
> Khi kiểm tra, retry cùng source/version không tạo variant rác hoặc ghi DB trỏ tới file chưa tồn tại; khi DB commit thất bại phải có cleanup/reconciliation. Không dùng visibility public để thay thế authorization ở application layer.

#### `toBytes()`

```php
$bytes = $image->toWebp()->quality(82)->toBytes();
// Output: raw encoded bytes được trả về trong memory; chưa có storage side effect.
```

**Bản chất.** `toBytes()` materialize encoded representation thành chuỗi bytes để trả về response, queue payload nội bộ hoặc adapter khác. Nó giữ toàn bộ output trong memory và không cung cấp persistence, retry hay content-disposition policy.

**Khi dùng.** Dùng cho ảnh nhỏ có giới hạn kích thước rõ, nơi caller cần kiểm soát response hoặc upload tiếp sang provider. Với ảnh lớn/variants nhiều, ưu tiên ghi stream/storage và tránh đặt bytes vào log, session hoặc queue payload.

> [!WARNING]
> Khi kiểm tra, memory usage tăng theo kích thước encoded output và exception xảy ra trước khi có file nào tồn tại. Không dùng thành công của `toBytes()` làm bằng chứng upload đã durable hoặc client đã nhận đủ bytes.

#### `store(...)`

```php
$path = $image->toWebp()->store(path: 'thumbnails', disk: 'private');
// Output: image được materialize và ghi vào private disk; trả storage key để caller lưu/đối soát.
```

**Bản chất.** `store()` encode rồi ghi file vào disk abstraction với visibility mặc định của disk. Đây là side effect persistence; kết quả path không tự bảo đảm metadata database đã commit, CDN đã invalidate hoặc job retry không tạo duplicate.

**Khi dùng.** Dùng cho media private hoặc workflow cần xử lý visibility riêng sau khi lưu. Khi cần public asset, chọn `storePublicly()` có chủ đích; khi metadata DB và file phải nhất quán, thiết kế cleanup/reconciliation hoặc outbox thay vì giả định transaction xuyên storage.

> [!WARNING]
> Khi kiểm tra, storage failure không tạo bản ghi DB trỏ tới key chưa tồn tại và retry không làm phình variant không kiểm soát. Cần kiểm tra return/exception theo disk driver; local disk thành công không chứng minh S3-compatible behavior.

#### `toJpeg()`, `toPng()` và `toAvif()`

```php
$jpeg = $image->toJpeg()->quality(82)->toBytes();
$png = $image->toPng()->toBytes();
$avif = $image->toAvif()->quality(60)->toBytes();
// Output: ba representation khác nhau; alpha, animation, quality và browser support phụ thuộc format/driver.
```

**Bản chất.** Các API chọn encoder/representation, không chỉ đổi extension. JPEG thường không giữ alpha; PNG phù hợp lossless/alpha nhưng có thể lớn; AVIF có thể giảm bytes nhưng phụ thuộc codec và client support. Mỗi encoder có quality/metadata/animation semantics riêng.

**Khi dùng.** Chọn format theo asset contract và client matrix, không chọn chỉ vì file extension. Nếu cần fallback, lưu/serve variant có content negotiation rõ; không ép user upload format mới vào mọi browser hoặc worker.

> [!NOTE]
> Khi kiểm tra, phải kiểm tra MIME, alpha/animation, kích thước bytes và decode được trên driver/browser mục tiêu. Một format conversion thành công ở local không chứng minh codec production tương thích.

#### `optimize(...)`

```php
$optimized = $image->optimize(format: 'webp', quality: 78);
$bytes = $optimized->toBytes();
// Output: pipeline chọn format/quality optimization rồi mới materialize bytes.
```

**Bản chất.** `optimize()` là shortcut phối hợp format và quality theo policy của package/driver; nó không phải một chuẩn nén bất biến và có thể thay đổi output khi version hoặc native codec thay đổi.

**Khi dùng.** Dùng khi chấp nhận policy mặc định của package và đã đo trên fixture đại diện. Nếu output là contract cache/hash hoặc cần reproducibility giữa worker, truyền tham số explicit hoặc khóa driver/version thay vì phụ thuộc default.

> [!NOTE]
> Khi kiểm tra, golden fixture có ngưỡng byte-size/visual tolerance và version được ghi nhận; không dùng hash của output optimized làm identity ổn định nếu driver/codec chưa được pin.

#### `toBase64()` và `toDataUri()`

```php
$base64 = $image->toPng()->toBase64();
$dataUri = $image->toPng()->toDataUri();
// Output: base64 raw và data URI cùng giữ encoded bytes nhưng data URI có thêm MIME prefix.
```

**Bản chất.** Hai API chuyển encoded bytes thành text; `toDataUri()` thêm scheme/MIME để nhúng trực tiếp vào HTML/CSS, còn `toBase64()` chỉ trả payload base64. Base64 làm payload lớn hơn và không tạo storage/delivery guarantee.

**Khi dùng.** Dùng cho icon/preview rất nhỏ hoặc protocol bắt buộc text. Không dùng cho ảnh upload lớn, email/JSON payload lớn hoặc dữ liệu user chưa có content policy; lưu object và trả URL thường tiết kiệm memory hơn.

> [!WARNING]
> Khi kiểm tra, payload tăng kích thước đáng kể và không bị nối vào HTML/attribute tùy ý. Data URI không biến bytes thành trusted content; vẫn phải kiểm soát MIME, CSP, size limit và cache policy ở sink.

## Metadata inspection và giới hạn bảo mật

#### `dimensions()`

```php
[$width, $height] = $image->dimensions();
// Output: trả width/height của ảnh đã decode; đây là input cho bounds và aspect-ratio policy.
```

**Bản chất.** `dimensions()` đọc kích thước pixel của image object sau decode. Nó không thay thế giới hạn kích thước trước decode và không chứng minh file an toàn.

**Khi dùng.** Dùng để tính crop box, kiểm tra aspect ratio hoặc ghi metadata đã xác minh. Không dùng width/height từ client để bỏ qua validation của upload.

> [!WARNING]
> Khi kiểm tra, ảnh vượt `max_width`/`max_height` bị từ chối trước transformation và ảnh hợp lệ trả đúng dimensions sau orientation policy. Pixel count cực lớn vẫn có thể làm tốn RAM trước khi API này được gọi.

#### `mimeType()`

```php
$mime = $image->mimeType();
// Output: MIME type được image handler nhận diện từ image object sau decode.
```

**Bản chất.** `mimeType()` trả MIME type mà handler nhận diện từ image object đã decode. Nó là metadata quan sát được sau bước đọc/parse, không phải bằng chứng authorization, quarantine hoặc an toàn tuyệt đối của bytes.

**Khi dùng.** Dùng để chọn encoder/response policy sau khi đã kiểm tra allowlist format. Với upload, reject trước khi lưu public nếu MIME không nằm trong policy; không lấy `Content-Type` do client gửi làm nguồn sự thật.

> [!WARNING]
> Khi kiểm tra, file giả extension nhưng nội dung không hợp lệ bị reject ở validation/decode; `mimeType()` không thay giới hạn bytes/pixels và không tự strip EXIF/location metadata. Failure response không được leak parser path.

#### `extension()`

```php
$extension = $image->extension();
// Output: extension canonical do handler suy ra từ image format; không lấy từ filename upload.
```

**Bản chất.** `extension()` trả phần mở rộng phù hợp với format mà image object đang đại diện, thường dùng để tạo tên output hoặc chọn encoder. Nó không kiểm tra filename gốc và không phải allowlist validator độc lập.

**Khi dùng.** Dùng sau decode thành công để tạo storage key server-side hoặc đồng bộ extension với bytes đã encode. Nếu chỉ cần HTTP `Content-Type`, dùng `mimeType()`; nếu cần quyết định được phép upload, dùng validation/decode policy trước đó.

> [!WARNING]
> Khi kiểm tra, tên file client như `avatar.php` không làm output thành PHP file và format không hợp lệ bị reject trước storage. Không nối extension từ request vào path hoặc dùng extension đơn lẻ để cấp quyền public.

#### `dominantColor()`

```php
$dominantColor = $image->dominantColor();
// Output: màu đại diện dùng cho placeholder/preview; không phải màu chính xác của mọi pixel.
```

**Bản chất.** `dominantColor()` là phép phân tích hình ảnh phục vụ presentation, có thể phụ thuộc driver, sampling và color profile. Nó không phải bằng chứng nội dung ảnh hoặc phân loại an toàn.

**Khi dùng.** Dùng cho background placeholder, palette preview hoặc UI loading. Cache kết quả theo content hash/version nếu tính toán tốn CPU.

> [!NOTE]
> Khi kiểm tra, cùng input/driver cho kết quả ổn định trong tolerance đã định; không dùng màu đại diện để quyết định moderation, quyền truy cập hoặc business classification.

GD và Imagick có khác biệt capabilities/quality/memory. Local dev chạy được không chứng minh production driver, codec hay memory limit tương thích. Cần pin composer/package version và kiểm tra native extension trên mọi worker/runtime.

### Custom transformation và custom driver

Khi thao tác nghiệp vụ cần tái sử dụng trong pipeline, tạo class implement `Illuminate\Contracts\Image\Transformation` và đăng ký handler theo từng driver bằng `Image::transformUsing()`. Handler nhận image object và transformation object; cấu hình trong provider, không đăng ký lặp theo request.

Custom transformation tách logic pipeline, còn custom driver phải implement contract xử lý toàn pipeline, dimensions và dominant color. Chỉ viết driver mới khi cần backend/codec không được GD/Imagick hỗ trợ; sai khác driver dễ làm output không nhất quán.

#### `Image::transformUsing(...)`

```php
Image::transformUsing('gd', Pixelate::class, function (ImageInterface $image, Pixelate $transform) {
    return $image->pixelate($transform->size);
});
// Output: khi pipeline gặp Pixelate trên driver `gd`, handler đã đăng ký được gọi.
```

**Bản chất.** `transformUsing()` đăng ký implementation của một transformation cho driver cụ thể. Đây là application boot configuration; đăng ký trong request có thể lặp handler và làm behavior phụ thuộc thứ tự boot.

**Khi dùng.** Dùng khi transformation domain cần tái sử dụng và driver mặc định chưa có operation tương ứng. Tách custom transformation khỏi custom driver: chỉ tạo driver mới khi cần thay toàn bộ backend/codec contract.

> [!WARNING]
> Khi kiểm tra, cùng transformation có handler trên mọi driver production cần hỗ trợ và không bị đăng ký hai lần. Nếu GD/Imagick cho output khác nhau, khóa golden fixture/tolerance hoặc chỉ định một driver duy nhất cho contract đó.

## Sync trong request hay queue

| Flow | Hợp khi | Trade-off |
| --- | --- | --- |
| Xử lý đồng bộ trước response | Ảnh nhỏ, giới hạn dimensions thấp, cần thumbnail ngay | Tăng latency/RAM web worker |
| Lưu source private rồi queue | Ảnh lớn/variants nhiều | Eventual consistency, cần trạng thái processing/retry/orphan cleanup |
| Client direct upload + xử lý queue | Serverless/băng thông lớn | Cần temporary upload URL, verify object sau upload, chống finalize giả |

Queue job nên truyền file path/ID, không serialize Image object/bytes khổng lồ. Handler idempotent: ghi variant deterministic hoặc versioned key, cập nhật trạng thái sau khi mọi output thành công, cleanup file tạm khi lỗi.

## Ví dụ trọng tâm

Luồng này minh họa boundary giữa bytes không tin cậy, giới hạn tài nguyên và transformation pipeline.

```php
$image = Image::read($uploadedFile)->cover(1200, 800)->toJpeg();
// Output: ảnh được decode/transform theo giới hạn; file input vẫn phải quarantine và validate.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `scale()` | Giữ tỷ lệ, không crop | Không đảm bảo box cố định |
| `cover()` | Lấp đầy box, chấp nhận crop | Cần focal point nếu subject lệch tâm |
| `contain()` | Giữ toàn bộ nội dung | Có thể tạo letterbox/background |
| `crop()` | Chọn vùng pixel cụ thể | Phải validate bounds sau orientation |
| `toBytes()` / `store()` | Trả bytes hoặc ghi storage | Khác memory pressure và retry/orphan cleanup |

## Lưu ý khi sử dụng

> [!WARNING]
> Không xem xử lý ảnh thành công là upload workflow hoàn tất: cần kiểm tra storage write, ghi metadata sau khi file tồn tại và có cleanup/retry cho file orphan. Queue giúp tách latency nhưng không tự tạo idempotency cho variant.

## Tham khảo

- [Image Manipulation Laravel 13](https://laravel.com/docs/13.x/images)
- [Validation file/image](https://laravel.com/docs/13.x/validation#validating-files)
- [File Storage](https://laravel.com/docs/13.x/filesystem)
- [Queues](https://laravel.com/docs/13.x/queues)
- [Custom transformations và drivers](https://laravel.com/docs/13.x/images)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
