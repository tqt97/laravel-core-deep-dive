# Validation, Form Request và dữ liệu đầu vào

> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026 · Ví dụ chưa chạy trong ứng dụng của repo. Phân biệt input thô, dữ liệu đã validate, authorization và invariant database.

## Luồng quyết định

```text
Request input → normalize/validate → validated payload → authorize/use case
                                      ↘ error contract (redirect hoặc JSON 422)
```

Validation trả lời “dữ liệu có đúng dạng/điều kiện khai báo không?”. Nó không thay policy, domain rule, transaction hay constraint chống race trong database.

## API cốt lõi

| API | Object | Giá trị/hiệu ứng | Dùng khi và lưu ý |
| --- | --- | --- | --- |
| `$request->validate($rules)` | `Request` | Validated array; lỗi redirect hoặc JSON 422 theo request | Endpoint nhỏ; không lấy `$request->all()` làm persistence payload |
| `$request->validated()` | `FormRequest` hoặc validator | Mảng dữ liệu đã validate | Dùng cho use case; kiểm tra rules có bao hết nested fields cần thiết |
| `$request->safe()` | `FormRequest` hoặc validator | `ValidatedInput` với `only`, `except`, `all` | Chọn allowlist field rõ ràng trước mass assignment |
| `Validator::make($data, $rules)` | Facade/factory | Validator có thể kiểm tra thủ công | Luồng cần nhiều bước, custom response hoặc validation ngoài HTTP |
| `$validator->fails()` / `passes()` | Validator | Boolean; có thể đọc errors | Chỉ kiểm tra kết quả, không phải authorization |
| `$validator->validated()` | Validator | Mảng đã qua rules | Gọi sau khi validation thành công; failure path đọc errors |
| `$validator->after($callback)` | Validator | Đăng ký kiểm tra hậu kỳ | Dùng cho invariant liên-field cần tổng hợp; tránh nhét truy vấn/side effect nặng |
| `$request->boolean($key)` | Request | Boolean đã parse | An toàn hơn `(bool) 'false'`, nhưng field vẫn cần rule/allowlist |
| `$request->enum($key, $enum)` | Request | Enum case hoặc `null` | Chuyển scalar sang backed enum; validate required/allowed trước |
| `$request->query($key)` | Request | Giá trị query string | Khi chỉ chấp nhận query parameter; khác `input()` gồm request input nguồn khác |
| `$request->only([...])` | Request | Các field được yêu cầu từ input | Chỉ lọc tên field, không chứng minh chúng hợp lệ |
| `$request->integer/float/string/boolean($key, strict: true)` | Request | Giá trị ép kiểu có default | `strict` không thay validation; default có thể che input sai nếu dùng cho quyết định quan trọng |
| `$request->date($key, $format, $timezone)` / `interval()` | Request | Carbon / CarbonInterval hoặc `null` | Validate trước; input hiện diện nhưng sai format có thể ném `InvalidArgumentException` |
| `$request->uuid()` / `ulid()` / `enum()` / `enums()` | Request | Value object / enum hoặc `null` | Validate required/allowed trước khi dựa vào kết quả |
| `$request->collect($key)` | Request | Collection từ input | Không làm payload hợp lệ; validate shape/keys trước khi transform |

Chọn đúng input bag theo contract: `input()` bao gồm payload và query string, `query()` chỉ đọc query, còn `post()` đọc request payload. Với field có ảnh hưởng quyền/giá/đích xử lý, đừng để client chuyển cùng giá trị giữa query và body ngoài ý muốn; validate đúng nguồn và không dùng dynamic property khi route parameter có cùng tên.

## `sometimes`, `nullable`, `present`, `prohibited`

| Rule | Ý nghĩa |
| --- | --- |
| `sometimes` | Chỉ validate field khi field hiện diện trong input |
| `nullable` | Cho phép giá trị `null`; hữu ích khi middleware chuẩn hóa empty string thành null |
| `present` | Field phải có mặt, dù có thể rỗng nếu rule khác cho phép |
| `required` | Field phải hiện diện và không rỗng theo semantics validator |
| `prohibited` | Field không được hiện diện hoặc phải empty theo rule semantics |
| `exclude`, `exclude_if` / `exclude_unless` | Không từ chối request chỉ vì field có mặt; loại field khỏi dữ liệu trả về bởi `validated()`/`validate()` theo điều kiện |
| `prohibited_if` / `prohibited_unless` | Từ chối field nếu xuất hiện trong ngữ cảnh không được phép; dùng để báo payload sai contract |
| `bail` | Dừng các rule còn lại trên field sau lỗi đầu tiên |

Với update patch, `sometimes|nullable` khác `sometimes|required`: omission giữ nguyên dữ liệu; null có thể xóa; empty string thường được `TrimStrings`/`ConvertEmptyStringsToNull` chuẩn hóa. Hãy quyết định semantics riêng cho từng field.

`exclude*` là công cụ định hình validated payload có điều kiện, không phải kiểm soát quyền. Nếu client gửi field như `is_admin` hoặc `tenant_id`, lựa chọn an toàn thường là không khai báo field đó trong rules/persistence allowlist; nếu muốn reject payload chứa field đó thì dùng `prohibited*`.

## Rules nâng cao

| API/rule | Trường hợp |
| --- | --- |
| `Rule::enum(Status::class)` | Backed enum allowlist thay vì tự viết `in:` |
| `Rule::when($condition, $then, $else)` | Quy tắc có điều kiện theo trạng thái/context |
| `Rule::forEach($callback)` | Rules cho từng phần tử mảng; callback nhận value và attribute name đã expand |
| `Rule::unique(...)->ignore($model)` | Unique validation khi update; chỉ truyền model lấy từ DB, tuyệt đối không truyền ID ignore do client kiểm soát |
| `Rule::exists(...)->where(...)` | Kiểm tra bản ghi liên quan có thêm scope, ví dụ tenant |
| `distinct:strict` | Phát hiện phần tử duplicate trong array theo so sánh strict |
| `list` | Xác nhận array có key liên tiếp từ 0; khác associative object |
| `required_array_keys:a,b` | Yêu cầu các key cụ thể bên trong array |
| `after()` / `after:date` | Ràng buộc ngày giữa các field |
| `numeric:strict` | Chỉ nhận int/float, không nhận numeric string |

`unique`/`exists` rule có thể truy vấn database nhưng vẫn có race giữa validation và write. Unique/FK/check constraints phải bảo vệ invariant bền vững.

Laravel 13 bổ sung Rule builder cho nhiều rule vốn hay viết dưới dạng chuỗi; IDE có thể gợi ý tham số và giảm lỗi cú pháp:

```php
use Illuminate\Validation\Rule;

$rules = [
    'name' => ['required', Rule::regex('/^[A-Za-z ]+$/')],
    'phone' => [Rule::requiredWith('email'), 'string', 'max:30'],
    'accepted_terms' => [Rule::acceptedIf('account_type', 'business')],
    'timezone' => [Rule::timezone()],
];
```

Builder tăng khả năng khám phá nhưng không làm rule semantics “an toàn hơn” tự động. Kiểm tra regex trên Unicode/locale phù hợp, xác định giá trị tham chiếu cho conditional rule, và dùng `Rule::enum`/allowlist nếu miền giá trị hữu hạn. Chuỗi rule vẫn hợp lệ khi cần cấu hình động hoặc tương thích version cũ.

### Giới hạn numeric input trước rule so sánh

Không để input numeric không giới hạn đi thẳng vào `multiple_of` hoặc các rule `gt`/`gte`/`lt`/`lte` khi so sánh với **field numeric khác**. Scientific notation với exponent cực lớn/nhỏ từng có thể làm tiêu tốn CPU/bộ nhớ ở framework cũ. Bản vá Laravel `13.44.1` (và `12.74.0`) giới hạn exponent; vẫn nên đặt `bail` và bounds theo nghiệp vụ trước rule tốn kém:

```php
'amount' => ['bail', 'numeric', 'min:0', 'max:100', 'multiple_of:2'],
```

Với so sánh field-to-field, giới hạn cả hai field trước khi so sánh. `min`, `max`, `between` và `size`, cũng như `gt/gte/lt/lte` so với literal số, không thuộc nhóm rule bị ảnh hưởng theo advisory. `bail` ở field này không thay bounds cho field kia. Hãy nâng framework lên bản đã vá và giới hạn request size/rate theo threat model; PHP memory limit thấp chỉ giảm blast radius, không sửa nguyên nhân.

```php
use Illuminate\Validation\Rule;

$validated = $request->validate([
    'status' => ['required', Rule::enum(OrderStatus::class)],
    'items' => ['required', 'array', 'min:1'],
    'items.*' => ['required', 'array:product_id,quantity'],
    'items.*.product_id' => [
        'required',
        'integer',
        Rule::exists('products', 'id')->where('tenant_id', $tenantId),
    ],
    'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
    'note' => ['sometimes', 'nullable', 'string', 'max:500'],
]);
```

Trong code production, `$tenantId` phải lấy từ principal/scope đã xác thực, không tin tenant ID do client gửi. Kiểm tra quyền cho từng product và invariant inventory trong use case/transaction.

## Form Request

Form Request gom `authorize()` và `rules()` cho một operation HTTP. Nó tự được container resolve trước khi controller method chạy. Dùng khi validation/authorization đủ đặc thù cho action; nếu nhiều entrypoint gọi cùng use case, giữ domain validation trong application/domain service thay vì chỉ đặt trong Form Request.

`prepareForValidation()` chạy trước rules và phù hợp để canonicalize input theo đúng semantics domain (ví dụ username được định nghĩa là case-insensitive):

```php
protected function prepareForValidation(): void
{
    $this->merge([
        'username' => mb_strtolower(trim((string) $this->input('username'))),
    ]);
}
```

Chỉ normalize những field mà domain quy định rõ; không tự lowercase email/identifier nếu hệ thống cần giữ nguyên biểu diễn. Normalize không thay validation, authorization hay allowlist persistence; đừng merge derived trust flag/tenant ID từ input client.

```php
final class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('post')) ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:160'],
            'body' => ['sometimes', 'required', 'string'],
            'published_at' => ['sometimes', 'nullable', 'date'],
        ];
    }
}
```

### Resolve model mà vẫn scope theo tenant

Laravel 13 Form Request có `model()`, `modelOrFail()` và `models()` để map input IDs sang Eloquent model. API này tiện cho request có nhiều foreign IDs; callback closure có thể ràng buộc query trước khi resolve:

```php
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

$project = $request->modelOrFail(
    'project_id',
    Project::class,
    fn (Builder $query) => $query->where('tenant_id', $request->user()->tenant_id),
);
```

Không resolve theo ID không scope rồi cho rằng model tồn tại là user có quyền. Kết quả vẫn cần policy/authorization; validate input array count/shape trước `models()` và kiểm tra các IDs thuộc tenant.

Trên một số đường lỗi, Form Request authorization false chuyển thành authorization exception (403) trước controller. Không dùng request object làm DTO domain dài hạn nếu domain cần chạy từ queue/CLI.

## `after` hook và lỗi liên trường

```php
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;

public function after(): array
{
    return [function (Validator $validator): void {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $input = $validator->validated();
        $startsAt = CarbonImmutable::parse($input['starts_at']);
        $endsAt = CarbonImmutable::parse($input['ends_at']);

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            $validator->errors()->add('ends_at', 'Thời điểm kết thúc phải sau thời điểm bắt đầu.');
        }
    }];
}
```

Giả sử rules đã yêu cầu và xác thực `starts_at`/`ends_at` là ngày hợp lệ. Hook chạy sau rules cơ bản. Nếu kiểm tra cần lock, trạng thái có thể đổi đồng thời hoặc side effect, chuyển logic vào transaction/use case. Dùng custom rule khi một predicate được tái sử dụng độc lập và có contract rõ.

## Validation nhiều file và nested arrays

- Đặt allowlist key cho array object (`items` rule với key được phép) để chặn nested input dư thừa.
- File: validate MIME/content, kích thước và dimensions theo use case; không tin extension/tên file từ client.
- Password: dùng rule chuyên biệt và password hashing framework; không log dữ liệu đã nhập.
- Date/enum/boolean: parse có chủ đích; không dựa vào cast truthiness của PHP.
- Error messages: `attributes()` để đặt nhãn dễ đọc; giữ error key ổn định cho API/client.

Fluent file rule đọc MIME từ nội dung file để đoán loại, nhưng extension phía client là một tín hiệu riêng; với file ảnh, Laravel mặc định không nhận SVG:

```php
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

'attachment' => ['required', File::types(['pdf'])->max('10mb')],
'avatar' => [
    'required',
    File::image()->max('5mb')->dimensions(Rule::dimensions()->maxWidth(2400)->maxHeight(2400)),
],
```

Chỉ bật `allowSvg` khi có nhu cầu và pipeline sanitize/serve SVG an toàn. Lưu file với key do server sinh (ví dụ `hashName()`), ngoài web root hoặc trên private disk; MIME validation không chặn payload thực thi nếu tên file nguy hiểm được phục vụ như PHP.

Với file được chia sẻ hoặc xử lý tự động, cân nhắc upload vào vùng quarantine private, ghi metadata trạng thái `pending_scan`, scan bằng worker, rồi mới promote sang vị trí có thể download/parse. Kiểm tra quyền ở cả upload và finalize; đừng để client tự chọn storage path hay tự đánh dấu file “đã scan”.

## Error response contract

Với request mong JSON, `ValidationException` thường chuyển thành HTTP 422 cùng errors map. Form web thường redirect về trang trước, flash errors và input cũ. Không dựa vào `Accept` mơ hồ từ client: tài liệu hóa content negotiation, không flash trường nhạy cảm và kiểm tra exception renderer đã cấu hình.

## Chọn nhanh

- Endpoint đơn giản: `$request->validate()` rồi truyền validated DTO/payload.
- Action có policy và rules riêng: Form Request.
- Rule dùng lại ở nhiều boundary: custom Rule class.
- Invariant cần database state hiện hành: kiểm tra lại trong transaction và constraint/lock.
- Payload có nested arrays: validate key shape, field whitelist và từng item.
- Multi-step wizard: `Validator::make()`/`sometimes()` hoặc validate từng bước, tránh một rule bag khó hiểu.

## Nguồn tham khảo

- [Validation](https://laravel.com/docs/13.x/validation) · [Requests](https://laravel.com/docs/13.x/requests) · [Precognition](https://laravel.com/docs/13.x/precognition)
- [Laravel 13 fluent file rules](https://laravel.com/docs/13.x/validation#validating-files)
- [GHSA-c25c-x5r7-2v5m: numeric validation resource exhaustion](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m)
- Mã nguồn: `Illuminate\Validation\Validator`, `Illuminate\Validation\Rule`, `Illuminate\Foundation\Http\FormRequest`, `Illuminate\Support\ValidatedInput`.
