# Validation, Form Request và dữ liệu đầu vào

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample chưa chạy trong ứng dụng của repo. Validation chỉ kiểm tra input shape/constraint; authorization, transaction, unique constraint và domain invariant vẫn phải nằm ở boundary riêng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Luồng quyết định](#luong-quyet-dinh)
- [API cốt lõi](#api-cot-loi)
- [`sometimes`, `nullable`, `present`, `prohibited`](#sometimes-nullable-present-prohibited)
- [Rules nâng cao](#rules-nang-cao)
- [Form Request](#form-request)
- [`after` hook và lỗi liên trường](#after-hook-va-loi-lien-truong)
- [Validation nhiều file và nested arrays](#validation-nhieu-file-va-nested-arrays)
- [Error response contract](#error-response-contract)
- [Chọn nhanh](#chon-nhanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Khác biệt quan trọng |
| --- | --- | --- |
| `$request->input()` / `query()` | Đọc input theo nguồn | `input()` hợp nhất payload/query; `query()` chỉ đọc query string |
| `$request->validate()` | Validate ngay tại HTTP boundary | Tự ném lỗi redirect hoặc JSON 422; không thay authorization |
| `Validator::make()` | Tạo validator thủ công | Hợp với flow nhiều bước, custom response hoặc ngoài controller |
| `passes()` / `fails()` | Kiểm tra kết quả validator | Chỉ là boolean; đọc `errors()` khi fail |
| `validated()` / `safe()` | Lấy dữ liệu đã qua rules | `safe()` trả `ValidatedInput`, hỗ trợ `only()`/`except()` |
| `sometimes` / `nullable` / `present` / `prohibited` | Mô tả presence/nullability/allowlist | Đừng dùng `nullable` để biểu đạt field được phép bỏ qua |
| `Rule::unique()` / `exists()` | Kiểm tra quan hệ database | Không thay unique/FK constraint và vẫn có race trước khi write |
| `Rule::forEach()` / `after()` | Validation theo phần tử hoặc invariant liên trường | Callback không nên âm thầm tạo side effect |
| `FormRequest::authorize()` / `rules()` | Gom quyền và validation theo operation | `authorize()` chạy trước rules; phải scope actor/tenant rõ |

## Luồng quyết định

```text
Request input → normalize/validate → validated payload → authorize/use case
                                      ↘ error contract (redirect hoặc JSON 422)
// Output: chỉ validated payload đi vào use case; input lỗi dừng ở HTTP error contract trước authorization/use case.
```

Validation trả lời “dữ liệu có đúng dạng/điều kiện khai báo không?”. Nó không thay policy, domain rule, transaction hay constraint chống race trong database.

## API cốt lõi


#### `Request`

```php
$email = $request->string('email')->trim()->toString();
$sort = $request->query('sort', 'created_at');
// Output: payload và query string được đọc từ đúng input bag; chưa có nghĩa đã validate.
```

**Bản chất.** Request là nguồn input thô. `input()` có thể hợp nhất payload/query, `query()` chỉ đọc query, còn typed accessor như `string()` trả wrapper đã ép kiểu.

**Khi dùng.** Chọn accessor theo contract của field và validate trước persistence/authorization. Không dùng input client cho tenant/user identity nếu identity phải lấy từ route/policy/session.

> [!NOTE]
> Test `age` absent, `null`, `''`, `'abc'` và `'18'`: typed accessor chỉ chuẩn hóa cách đọc, không quyết định input có hợp lệ. Identity từ `route('project')`/`user()` phải tách khỏi mọi `user_id`/`tenant_id` client gửi lên.

#### `Validator::make($data, $rules)`

```php
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

$validator = Validator::make($data, [
    'email' => ['required', 'email'],
    'project_id' => [Rule::exists('projects', 'id')->where('tenant_id', $tenantId)],
]);

if ($validator->fails()) {
    return response()->json(['errors' => $validator->errors()], 422);
}
// Output: validation result và error bag được caller kiểm soát; database vẫn bảo vệ invariant.
```

**Bản chất.** `Validator::make()` tạo validator thủ công, phù hợp nhiều phase hoặc custom response. Nó không tự authorize user và không khóa race giữa validation với write.

**Khi dùng.** Dùng Form Request cho HTTP operation chuẩn; dùng factory khi validation là một bước trong command/service và cần kiểm soát failure path.

> [!NOTE]
> `exists`/`unique` chạy trước write nên hai request vẫn có thể cùng pass. Bắt lỗi constraint ở service/repository và map lại error contract; đừng coi validation query là lock.

#### `passes()` và `fails()`

```php
$validator = Validator::make($input, $rules);
$accepted = $validator->passes();
$rejected = $validator->fails();
// Output: passes() và fails() trả hai boolean đối nghịch; lỗi chi tiết nằm trong $validator->errors().
```

**Bản chất.** `passes()` chạy validator và trả `true` khi không có lỗi; `fails()` là nhánh phủ định để đọc flow thất bại. Cả hai chỉ trả boolean, không tự redirect, throw hay tạo JSON response; chúng cũng không làm write sau đó trở nên atomic.

**Khi dùng.** Dùng cho flow cần tự chọn response hoặc gom nhiều kết quả; chọn một nhánh kiểm tra rõ ràng thay vì gọi cả hai trong production code. Luôn đọc `errors()` khi fail và không coi boolean pass là authorization.

> [!NOTE]
> Sau `passes()`, đọc `errors()` khi fail và `validated()` khi pass. Test duplicate/concurrent write riêng vì `unique`/`exists` chỉ là pre-check trước database constraint.

#### `input()`

```php
$email = $request->input('email');
$sort = $request->input('sort', 'created_at');

// Output: đọc input theo request contract; chưa có nghĩa là dữ liệu đã hợp lệ.
```

**Bản chất.** `input()` đọc một key từ input hợp nhất của request; nó không tự ép kiểu, whitelist hay validate. Khi nguồn dữ liệu phải là query string, dùng `query()` để tránh nhập nhằng contract.

**Khi dùng.** Dùng trước validation chỉ cho normalization nhẹ; sau đó chuyển sang `validated()`/`safe()` để ghi dữ liệu. Không dùng `$request->all()` làm payload mass assignment.

> [!NOTE]
> Accessor chỉ đọc dữ liệu; trước khi gọi service hãy xác định rõ field nào đến từ route/session và field nào do client cung cấp. Không cho client gửi `user_id`, `tenant_id` hoặc ownership key rồi dùng nó làm identity đã tin cậy.

#### `$request->query($key, $default)`

```php
$sort = $request->query('sort', 'created_at');
$page = $request->query('page', 1);
// Output: chỉ đọc giá trị từ query string; body cùng tên không ghi đè kết quả.
```

**Bản chất.** `query()` đọc riêng query bag của request và trả giá trị mặc định khi key vắng mặt. Nó không ép kiểu, không validate và không biến query parameter thành một phần của authorization decision.

**Khi dùng.** Dùng cho filter, sort, pagination hoặc signed URL khi contract chỉ cho phép tham số trên URL. Nếu field có thể đến từ body hoặc query theo cùng tên, dùng accessor riêng và reject ambiguity thay vì dùng `input()` một cách ngầm định.

> [!NOTE]
> Test key absent, query có giá trị rỗng, body có cùng key và query bị sửa sau khi ký URL. `query()` giữ đúng nguồn dữ liệu nhưng không chứng minh giá trị đã được ký, hợp lệ hoặc caller có quyền dùng nó.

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

#### `sometimes`, `nullable`, `present` và `prohibited`

```php
$rules = [
    'nickname' => ['sometimes', 'nullable', 'string', 'max:80'],
    'timezone' => ['present', 'nullable', 'timezone'],
    'is_admin' => ['prohibited'],
];
// Output: nickname có thể vắng mặt/null; timezone phải xuất hiện; is_admin xuất hiện sẽ fail.
```

**Bản chất.** `sometimes` điều khiển việc field có được validate khi vắng mặt; `nullable` cho phép null sau khi field được xét; `present` yêu cầu key tồn tại; `prohibited` loại field khỏi contract. Chúng điều khiển input/payload, không cấp quyền hay quyết định ownership.

**Khi dùng.** Dùng `sometimes|nullable` cho PATCH có semantics “không gửi = giữ nguyên, gửi null = xóa”; dùng `present` khi cần phân biệt missing với null; dùng `prohibited*` để reject field không được phép theo trạng thái. Xác định middleware convert empty string thành null trước khi thiết kế rule.

> [!NOTE]
> Test bốn trạng thái: field absent, null, empty string và value hợp lệ; test thêm `validated()` output để biết field bị loại hay bị reject. Không dùng `nullable` để thay thế authorization hoặc allowlist persistence.


#### `validated()`

```php
$payload = $request->validated();
$order = $service->create($payload);

// Output: chỉ các field đi qua rules được đưa vào use case.
```

**Bản chất.** `validated()` trả array các field validator đã chấp nhận. Nó không tự authorize actor, kiểm tra invariant nghiệp vụ hay biến nested input thành domain object.

**Khi dùng.** Dùng làm boundary giữa HTTP và application service; review rules để mọi field được phép ghi đều là allowlist, đặc biệt với nested arrays và update patch.

> [!NOTE]
> Assert chính xác field nào xuất hiện trong `validated()` khi input absent, excluded hoặc prohibited. Payload này chỉ là allowlist từ HTTP; service vẫn phải dựng command có actor/tenant từ server và database vẫn phải xử lý race ở write boundary.

#### `$request->safe()`

```php
$payload = $request->safe()->only(['email', 'name']);
$service->updateProfile($request->user(), $payload);
// Output: ValidatedInput chỉ chứa field đã qua rules và được chọn trong allowlist.
```

**Bản chất.** `safe()` trả `ValidatedInput`, một wrapper cho dữ liệu đã qua validation với các phép lấy `only()`, `except()` và `all()`. Nó giới hạn payload đi tiếp nhưng không thêm actor, tenant, policy hoặc invariant domain vào dữ liệu.

**Khi dùng.** Dùng khi use case chỉ nhận một tập field rõ ràng hoặc cần tách payload đã validate khỏi raw request. Với command nghiệp vụ, hãy chuyển wrapper này thành DTO/command có identity và context do server dựng; không truyền toàn bộ `safe()->all()` vào mass assignment nếu rules có thể thay đổi.

> [!NOTE]
> Test field absent, excluded, prohibited và field hợp lệ nhưng không được chọn trong `only()`. `safe()` là allowlist của HTTP payload, không phải bằng chứng actor được phép sửa resource hoặc database đã chống race.

#### `validate()`

```php
$payload = $request->validate([
    'name' => ['required', 'string', 'max:120'],
]);

// Output: thành công trả array; thất bại ném ValidationException và chọn redirect/JSON.
```

**Bản chất.** `validate()` là shortcut xử lý failure ở HTTP layer. Nó khác `Validator::make()` ở chỗ caller không giữ validator để tự quyết định response.

**Khi dùng.** Dùng cho controller/Form Request đơn giản. Với batch, nhiều bước hoặc error envelope riêng, dùng `Validator::make()` rồi kiểm soát `fails()`/`errors()`.

> [!NOTE]
> `validate()` phù hợp khi redirect/422 mặc định là contract mong muốn. Nếu cần gom nhiều phase, giữ lỗi theo từng batch item hoặc trả envelope riêng, chuyển sang `Validator::make()` để caller tự kiểm soát `fails()`, `errors()` và transaction boundary.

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


#### `Rule::enum(Status::class)`

```php
use Illuminate\Validation\Rule;

$rules = [
    'status' => [Rule::enum(Status::class)],
];
// Output: value ngoài Status bị lỗi validation; value hợp lệ đi tiếp vào validated payload.
```

**Bản chất.** `Rule::enum()` đối chiếu input với backing value/case của enum được chỉ định; nó không tự cast arbitrary string thành domain object và không kiểm tra quyền của state đó.

**Khi dùng.** Dùng khi miền giá trị hữu hạn và cần một contract thống nhất giữa request/service. Sau validation vẫn map về enum/domain value trước persistence và kiểm tra transition hợp lệ, ví dụ không cho `cancelled → paid` chỉ vì enum hợp lệ.

> [!NOTE]
> Test backing value sai kiểu, case khác nhau và transition nghiệp vụ. “Enum hợp lệ” chỉ nói input thuộc tập giá trị, không nói actor được phép chọn giá trị đó.

#### `Rule::when($condition, $then, $else)`

```php
use Illuminate\Validation\Rule;

$rules = [
    'company_name' => [
        'string',
        Rule::when($isBusiness, ['required', 'max:160'], ['nullable', 'max:80']),
    ],
];
// Output: validator chỉ nhận branch rule tương ứng với condition.
```

**Bản chất.** `Rule::when()` conditionally thêm rule vào validator lúc rules được build; nó không phải conditional authorization và không trì hoãn việc kiểm tra tới khi field khác đã được normalize.

**Khi dùng.** Dùng cho khác biệt contract theo request context đã tin cậy, chẳng hạn account type hoặc route action. Với điều kiện phụ thuộc actor/resource, resolve context từ server và giữ query/policy ngoài closure.

> [!NOTE]
> Test condition lấy từ server-trusted context ở cả hai nhánh, cùng absent/null field. `Rule::when()` chỉ compose rules; nó không authorize actor và không được dùng để âm thầm cho phép field nhạy cảm — dùng `prohibited_if`/allowlist khi field phải bị cấm.

#### `Rule::forEach($callback)`

```php
use Illuminate\Validation\Rule;

$rules = [
    'items' => ['required', 'array', 'min:1'],
    'items.*.sku' => Rule::forEach(function (string|null $value, string $attribute): array {
        return [
            'required',
            'string',
            Rule::exists('product_variants', 'sku')->where('active', true),
        ];
    }),
];
// Output: mỗi phần tử nested có rule riêng; lỗi được gắn đúng attribute index.
```

**Bản chất.** `Rule::forEach()` nhận từng value/attribute của mảng nested để tạo rule riêng; callback chạy theo phần tử và có thể làm chi phí tăng tuyến tính hoặc N+1 nếu query bên trong.

**Khi dùng.** Dùng khi rule phụ thuộc index/item như SKU theo loại sản phẩm. Preload lookup cần thiết trước validation, giới hạn số phần tử và để callback chủ yếu compose rule thuần.

> [!NOTE]
> Test empty array, duplicate item, malformed element và payload lớn. Đừng để mỗi callback tự query tenant/resource vì validation sẽ thành một fan-out database không kiểm soát.

#### `Rule::unique(...)->ignore($model)`

```php
use Illuminate\Validation\Rule;

$rules = [
    'email' => [
        'required',
        'email',
        Rule::unique('users', 'email')->ignore($user),
    ],
];
// Output: bản ghi hiện tại không tự đụng unique; bản ghi khác cùng value vẫn bị từ chối.
```

**Bản chất.** `ignore($model)` loại trừ đúng model đang update; model phải được resolve từ server, không lấy ID ignore từ request.

**Khi dùng.** Dùng update khi bỏ qua chính record hiện tại đã resolve/authorize. Nếu unique key có tenant scope, thêm `where()` tương ứng; vẫn cần unique index để thắng race.

> [!NOTE]
> Truyền model/key từ server, không truyền raw request ID vào `ignore()`. Test đổi tenant, đổi record và hai request cùng chiếm một giá trị unique.

#### `Rule::exists(...)->where(...)`

```php
use Illuminate\Validation\Rule;

$rules = [
    'project_id' => [
        'required',
        Rule::exists('projects', 'id')->where('tenant_id', $tenantId),
    ],
];
// Output: chỉ ID tồn tại trong scope bổ sung mới pass validation.
```

**Bản chất.** `exists()->where()` kiểm tra tồn tại trong scope bổ sung; nó không thay foreign key, authorization hoặc constraint lúc ghi.

**Khi dùng.** Dùng để reject sớm foreign ID ngoài tenant/parent scope trước service. Query phải dùng cùng connection/tenant context với write và database vẫn cần FK/constraint phù hợp.

> [!NOTE]
> Test ID có tồn tại nhưng khác tenant, soft-deleted và record vừa bị đổi trạng thái. `exists()` pass không khóa race giữa validation và insert/update.

#### `after()`

```php
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

$validator = Validator::make($data, [
    'starts_at' => ['required', 'date'],
    'ends_at' => ['required', 'date'],
]);

$validator->after(function ($validator): void {
    if ($validator->errors()->isNotEmpty()) {
        return;
    }

    $startsAt = CarbonImmutable::parse($validator->getData()['starts_at']);
    $endsAt = CarbonImmutable::parse($validator->getData()['ends_at']);

    if ($endsAt->lessThanOrEqualTo($startsAt)) {
        $validator->errors()->add('ends_at', 'Thời điểm kết thúc phải sau thời điểm bắt đầu.');
    }
});
// Output: errors() chứa lỗi ends_at nếu invariant liên trường bị vi phạm.
```

**Bản chất.** `after()` thêm lỗi sau rule cơ bản; callback không được ghi dữ liệu vì validation failure không rollback side effect.

**Khi dùng.** Dùng cho invariant liên field cần error gắn đúng attribute, ví dụ tổng dòng bằng tổng hóa đơn. Callback chỉ nên đọc validated context và thêm lỗi; transaction/write vẫn thuộc service.

> [!NOTE]
> Test khi field nền thiếu/sai và khi nhiều lỗi cùng xảy ra. Không gọi payment, gửi mail hoặc ghi DB trong `after()` vì validator có thể fail sau đó.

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
// Output: rules được tạo bằng fluent Rule objects; validator vẫn quyết định pass/fail khi được chạy.
```

Builder tăng khả năng khám phá nhưng không làm rule semantics “an toàn hơn” tự động. Kiểm tra regex trên Unicode/locale phù hợp, xác định giá trị tham chiếu cho conditional rule, và dùng `Rule::enum`/allowlist nếu miền giá trị hữu hạn. Chuỗi rule vẫn hợp lệ khi cần cấu hình động hoặc tương thích version cũ.

### Giới hạn numeric input trước rule so sánh

Không để input numeric không giới hạn đi thẳng vào `multiple_of` hoặc các rule `gt`/`gte`/`lt`/`lte` khi so sánh với **field numeric khác**. Scientific notation với exponent cực lớn/nhỏ từng có thể làm tiêu tốn CPU/bộ nhớ ở framework cũ. Bản vá Laravel `13.44.1` (và `12.74.0`) giới hạn exponent; vẫn nên đặt `bail` và bounds theo nghiệp vụ trước rule tốn kém:

```php
'amount' => ['bail', 'numeric', 'min:0', 'max:100', 'multiple_of:2'],
// Output: input ngoài miền 0..100 bị loại trước khi multiple_of xử lý.
```

**Bản chất.** Bounds numeric trước rule so sánh giới hạn miền giá trị và tránh để parser/coercion xử lý input cực đoan trước khi so sánh. Đây là lớp input hardening, không thay thế invariant ở domain hoặc database.

**Khi dùng.** Đặt `bail`, kiểu dữ liệu và min/max thực tế trước `multiple_of` hoặc `gt/gte/lt/lte`, đặc biệt khi so sánh hai field numeric. Với tiền, ưu tiên integer minor units/decimal chính xác và constraint ở persistence thay vì float.

> [!IMPORTANT]
> Kiểm tra cả hai operand và format số theo locale/API contract. `bail` trên một field không giới hạn field còn lại; rate limit, request-size limit và framework patch vẫn cần có trong defense in depth.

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
// Output: payload chỉ chứa dữ liệu vượt rules; product ID được kiểm tra trong tenant scope đã xác thực.
```

Trong code production, `$tenantId` phải lấy từ principal/scope đã xác thực, không tin tenant ID do client gửi. Kiểm tra quyền cho từng product và invariant inventory trong use case/transaction.

## Form Request


#### `authorize()`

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
// Output: authorize=false tạo authorization failure trước controller; chỉ payload đã pass rules mới được đưa vào action.
```

**Bản chất.** `authorize()` quyết định actor có được thực hiện operation hay không trước khi rules chạy; nó không thay thế Policy cho mọi resource.

**Khi dùng.** Dùng cho check request-level như user đã đăng nhập hoặc route action phù hợp; với model/tenant hãy gọi Policy bằng route-bound resource. `authorize()` false xảy ra trước rules nên không dùng nó để trả field validation errors.

> [!NOTE]
> Test `authorize()` false riêng với invalid payload: response phải là authorization failure, không phải validation 422. Không lấy `user_id`/`tenant_id` từ input để quyết định quyền.

#### `rules()`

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
// Output: trả rule set để validator tạo validated/safe payload.
```

**Bản chất.** `rules()` mô tả input contract và được dùng để tạo validator; không đặt query write hoặc side effect nghiệp vụ trong method này.

**Khi dùng.** Dùng khai báo input contract của Form Request; tách lookup/side effect nghiệp vụ ra service.

> [!NOTE]
> Test cùng Form Request ở create/update và actor khác tenant để phát hiện rules động bị dùng sai context. Resolve route/action/actor từ server trước `rules()`; method này không được query/write side effect, và payload pass validation vẫn phải qua policy/use case.

#### `prepareForValidation()`

```php
protected function prepareForValidation(): void
{
    $this->merge([
        'username' => mb_strtolower(trim((string) $this->input('username'))),
    ]);
}
// Output: normalization chạy trước rules; username đã canonicalize theo domain policy.
```

**Bản chất.** `prepareForValidation()` chỉ nên normalize/canonicalize input trước validation; không dùng nó để tin hoặc ghi đè actor, tenant hay ownership.

**Khi dùng.** Dùng cho canonicalization không có side effect, như trim, chuẩn hóa case hoặc ghép field phụ trợ. Không query/write DB, không thay actor/tenant từ client và không biến normalization thành business decision.

> [!NOTE]
> Test raw input trước/sau merge, field null/absent và duplicate representation. Giá trị được normalize vẫn phải qua rules; `prepareForValidation()` không phải sanitizer toàn diện.

Form Request gom `authorize()` và `rules()` cho một operation HTTP. Nó tự được container resolve trước khi controller method chạy. Dùng khi validation/authorization đủ đặc thù cho action; nếu nhiều entrypoint gọi cùng use case, giữ domain validation trong application/domain service thay vì chỉ đặt trong Form Request.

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
// Output: action chỉ nhận request sau khi policy của post và toàn bộ field contract cùng pass.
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
// Output: chỉ project thuộc tenant hiện tại được resolve; ID khác tenant thành lỗi not found.
```

**Bản chất.** `modelOrFail()` resolve ID thành model nhưng không tự chứng minh actor được phép truy cập model đó. Tenant scope phải được áp ngay ở query/binding boundary để object không thuộc tenant lọt vào controller trước khi policy chạy.

**Khi dùng.** Dùng callback query để giới hạn tenant, sau đó vẫn authorize action/resource. Với nhiều ID dùng `models()` cần kiểm tra đủ cardinality và tránh silently bỏ qua ID không resolve; binding global phải được review riêng nếu route có tenant context.

> [!WARNING]
> Validation tồn tại không đóng lỗ hổng IDOR hay race condition. Không resolve theo ID toàn cục rồi mới “lọc” ở UI; test cross-tenant ID, tenant switch, missing record và request đồng thời với policy/database constraint.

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
// Output: validation pass nhưng `ends_at <= starts_at` thêm lỗi vào `ends_at`; hook không tự persist hay gọi side effect.
```

Giả sử rules đã yêu cầu và xác thực `starts_at`/`ends_at` là ngày hợp lệ. Hook chạy sau rules cơ bản. Nếu kiểm tra cần lock, trạng thái có thể đổi đồng thời hoặc side effect, chuyển logic vào transaction/use case. Dùng custom rule khi một predicate được tái sử dụng độc lập và có contract rõ.

## Validation nhiều file và nested arrays


#### `attributes()`

```php
public function attributes(): array
{
    return [
        'profile.name' => 'tên hồ sơ',
        'attachments.*' => 'tệp đính kèm',
    ];
}
// Output: "The tên hồ sơ field is required."; payload vẫn dùng key profile.name.
```

**Bản chất.** `attributes()` chỉ đổi tên field trong message; key dữ liệu, rule và payload trả về không thay đổi.

**Khi dùng.** Dùng đổi tên field trong validation message; không thay đổi key dữ liệu hoặc policy.

> [!NOTE]
> Với wildcard như `attachments.*`, kiểm tra message của từng index và giữ error key ổn định cho client. Nếu cần đổi nội dung lỗi theo locale, dùng `messages()`/lang files; đừng nhét dữ liệu người dùng vào label.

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
// Output: attachment/avatar bị reject theo MIME/size/dimensions trước khi được promote khỏi quarantine.
```

Chỉ bật `allowSvg` khi có nhu cầu và pipeline sanitize/serve SVG an toàn. Lưu file với key do server sinh (ví dụ `hashName()`), ngoài web root hoặc trên private disk; MIME validation không chặn payload thực thi nếu tên file nguy hiểm được phục vụ như PHP.

Với file được chia sẻ hoặc xử lý tự động, cân nhắc upload vào vùng quarantine private, ghi metadata trạng thái `pending_scan`, scan bằng worker, rồi mới promote sang vị trí có thể download/parse. Kiểm tra quyền ở cả upload và finalize; đừng để client tự chọn storage path hay tự đánh dấu file “đã scan”.

## Error response contract

Với request mong JSON, `ValidationException` thường chuyển thành HTTP 422 cùng errors map. Form web thường redirect về trang trước, flash errors và input cũ. Không dựa vào `Accept` mơ hồ từ client: tài liệu hóa content negotiation, không flash trường nhạy cảm và kiểm tra exception renderer đã cấu hình.

## Chọn nhanh

- Endpoint nhỏ, muốn giữ response mặc định: `$request->validate()`.
- Cần nhiều phase, error envelope riêng hoặc xử lý ngoài controller: `Validator::make()`.
- Cần tách authorization/rules khỏi controller: Form Request.
- Cần payload allowlist có chọn lọc: `$request->safe()->only(...)`.
- Cần invariant phụ thuộc database hiện hành: kiểm tra lại trong transaction và constraint/lock.

#### `sometimes()`

```php
$validator = Validator::make($data, [
    'discount_code' => ['nullable', 'string'],
]);

$validator->sometimes('discount_amount', ['required', 'numeric', 'min:0'], function (Fluent $input) {
    return $input->discount_code !== null;
});

// Output: discount_amount chỉ bắt buộc khi discount_code hiện diện.
```

**Bản chất.** `sometimes()` thêm rules conditionally dựa trên toàn bộ input đã đưa vào validator. Nó khác `sometimes` rule: method này quyết định có gắn rules hay không.

**Khi dùng.** Callback chỉ nên đọc input và trả boolean. Nếu cần invariant sau toàn bộ rules, dùng `after()`; nếu field bị cấm trong một trạng thái, dùng `prohibited_if`.

> [!NOTE]
> Test callback condition với field absent, `null`, empty string và giá trị hợp lệ; đồng thời phân biệt method `sometimes()` với rule string `sometimes`. Callback chỉ quyết định gắn rule, không phải nơi thực hiện authorization hay ghi database.

- Endpoint đơn giản: `$request->validate()` rồi truyền validated DTO/payload.
- Action có policy và rules riêng: Form Request.
- Rule dùng lại ở nhiều boundary: custom Rule class.
- Invariant cần database state hiện hành: kiểm tra lại trong transaction và constraint/lock.
- Payload có nested arrays: validate key shape, field whitelist và từng item.
- Multi-step wizard: `Validator::make()`/`sometimes()` hoặc validate từng bước, tránh một rule bag khó hiểu.

## Ví dụ trọng tâm

API này minh họa input allowlist sau validation, authorization và application use case.

```php
$validated = $request->safe()->only(['email', 'name']);
$service->updateProfile($request->user(), $validated);
// Output: chỉ field đã validate được đưa vào use case; identity lấy từ session, không từ payload.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `$request->validate()` | HTTP flow nhỏ, failure mặc định | Shortcut, caller ít kiểm soát error envelope |
| `Validator::make()` | Nhiều phase/custom response | Caller tự điều khiển `fails()`/errors |
| Form Request | Tách authorize/rules/lifecycle | Tốt cho endpoint có input contract ổn định |
| `exists`/`unique` và DB constraint | Pre-check và invariant ghi dữ liệu | Validation không khóa race condition |

## Lưu ý khi sử dụng

> [!WARNING]
> Hãy coi `safe()`/`validated()` là allowlist của HTTP payload, không phải domain command hoàn chỉnh. Trước khi ghi dữ liệu vẫn phải authorize actor, scope tenant/resource, kiểm tra invariant ở service và để database khóa race bằng constraint/transaction.

## Tham khảo

- [Validation](https://laravel.com/docs/13.x/validation) · [Requests](https://laravel.com/docs/13.x/requests) · [Precognition](https://laravel.com/docs/13.x/precognition)
- [Laravel 13 fluent file rules](https://laravel.com/docs/13.x/validation#validating-files)
- [GHSA-c25c-x5r7-2v5m: numeric validation resource exhaustion](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m)
- Mã nguồn: `Illuminate\Validation\Validator`, `Illuminate\Validation\Rule`, `Illuminate\Foundation\Http\FormRequest`, `Illuminate\Support\ValidatedInput`.

- [Tài liệu Laravel 13 — authentication](https://laravel.com/docs/13.x/authentication)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
