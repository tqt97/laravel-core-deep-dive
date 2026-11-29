# Localization, pluralization và String APIs

> Laravel 13.x · Ưu tiên locale theo request/user, dịch qua language line và format theo locale/timezone đã chọn. Không nối chuỗi dịch bằng cách tự xử lý số nhiều.

## Translation line, fallback và placeholder

```php
// lang/vi/orders.php
return [
    'placed' => 'Đơn hàng :number đã được tạo.',
    'items' => '{0} Chưa có sản phẩm|{1} :count sản phẩm|[2,*] :count sản phẩm',
];

// Application code
$message = __('orders.placed', ['number' => $order->number]);
$summary = trans_choice('orders.items', $itemCount, ['count' => $itemCount]);
```

`__()` lấy translation line, `trans_choice()` áp dụng pluralization rule. Dùng key ổn định thay câu English làm key trong ứng dụng nhiều locale; placeholder phải là dữ liệu đã format/escape đúng context output. HTML translation cần escaping đúng nơi render; translation không phải sanitizer.

Laravel 13 skeleton không tạo sẵn `lang/`; chạy `php artisan lang:publish` khi cần file ngôn ngữ mặc định, hoặc tạo cấu trúc app riêng. Chỉ nhận locale từ allowlist để tránh URL/user preference tùy ý đổi toàn bộ định dạng hoặc truy cập locale chưa được hỗ trợ:

```php
$supported = ['vi', 'en'];
$locale = in_array($user->preferred_locale, $supported, true)
    ? $user->preferred_locale
    : 'vi';

App::setLocale($locale);
```

## Locale theo request và job

```php
use Illuminate\Support\Facades\App;

$previousLocale = App::currentLocale();
App::setLocale($user->preferred_locale);

try {
    $subject = __('mail.invoice_ready');
} finally {
    App::setLocale($previousLocale);
}
```

Locale là mutable application state. Trong long-lived worker/Octane, luôn reset ở lifecycle boundary hoặc dùng middleware/queue locale support; không set locale toàn cục tùy tiện khiến request tiếp theo dùng nhầm ngôn ngữ. Notifications có API locale riêng như `Notification::locale(...)`/`locale(...)` để định tuyến theo recipient; kiểm tra queue serialization và supported locales.

| Cơ chế | Phạm vi phù hợp | Lưu ý |
| --- | --- | --- |
| `App::setLocale()` | Ngôn ngữ hiện thời của app/request | Phải reset trong persistent worker |
| `App::setFallbackLocale()` / config fallback | Khi thiếu translation line | Không thay thế quy trình phát hiện key thiếu |
| `Notification::locale($locale)` | Locale riêng cho notification recipient | Tách khỏi global mutable locale |
| Carbon locale | Tên tháng/ngày, relative time | Locale format không tự đổi timezone |
| `Number::currency/format` | Format số/tiền | Locale/currency và precision là lựa chọn khác nhau |

Locale và timezone là hai dimension khác nhau. Lưu thời điểm chuẩn (thường UTC) rồi convert theo timezone user khi hiển thị; đừng suy locale từ timezone hoặc currency.

## Date/number formatting

```php
use Illuminate\Support\Number;
use Illuminate\Support\Carbon;

$price = Number::currency($order->total, in: 'VND', locale: 'vi_VN');
$quantity = Number::format($itemCount, locale: 'vi_VN');
$createdAt = Carbon::parse($order->created_at)
    ->setTimezone($user->timezone)
    ->locale($user->preferred_locale)
    ->translatedFormat('d F Y H:i');
```

Không dùng formatted currency string trong phép tính; lưu amount dạng integer minor units hoặc decimal theo domain/currency. Currency rounding/scale phụ thuộc tiền tệ và nghiệp vụ; `Number::currency` là presentation, không phải pricing engine, và môi trường cần hỗ trợ Intl phù hợp. Thời gian cần timezone database ID phù hợp DST; locale phải được set rõ trên Carbon nếu muốn tên tháng/ngày dịch; format không thay giá trị timestamp chuẩn.

`Number::parse()`, `parseInt()` và `parseFloat()` hiểu dấu thập phân/phân nhóm theo locale; cùng chuỗi có thể cho giá trị khác nhau theo locale. Đây là parser presentation/input, không thay validation: ràng buộc format, range, precision và currency trước khi đưa vào domain. Không chuyển tiền qua float nếu invariant yêu cầu chính xác thập phân.

```php
Number::parse('10,123', locale: 'fr'); // 10.123
Number::parse('10,123', locale: 'en'); // 10123.0
```

### Number locale/currency có scope

```php
use Illuminate\Support\Number;

$label = Number::withLocale('vi_VN', fn () =>
    Number::withCurrency('VND', fn () => Number::currency(125000))
);
```

`Number::useLocale()`/`useCurrency()` đổi default dùng về sau trong process; không đặt theo user trong singleton/long-lived worker nếu không reset. `withLocale()`/`withCurrency()` chạy callback với setting tạm rồi khôi phục setting trước đó, phù hợp code có nhiều locale/currency trong cùng execution. Ưu tiên truyền `locale:`/`in:` trực tiếp vào từng API khi muốn dependency hiển thị ngay tại call site; cả hai cách đều chỉ format, không đổi currency arithmetic hay rounding policy.

## String helpers và fluent `Str::of()`

```php
use Illuminate\Support\Str;

$slug = Str::slug($title);
$safeToken = Str::random(40);
$excerpt = Str::of($plainText)
    ->squish()
    ->limit(160)
    ->toString();
```

- `Str::slug()` dùng cho slug thân thiện; không đảm bảo unique. Bổ sung unique constraint và collision strategy.
- `Str::random()` tạo chuỗi random cho token-like identifier; với secret/token hãy cân nhắc lifecycle, hashing-at-rest và API `Str::password()`/cryptographic random requirements. Không dùng ID hiển thị làm authorization secret.
- `Str::password()` sinh chuỗi password ngẫu nhiên có ký tự hỗn hợp; nếu dùng làm mật khẩu tài khoản, vẫn phải lưu qua `Hash::make()` và áp chính sách reset/rotation phù hợp.
- `Str::limit()` chỉ cắt chuỗi theo character semantics của helper; không thay grapheme-aware editorial truncation hay HTML-safe truncation.
- Fluent `Str::of()` giúp pipeline string rõ ràng; không biến input thành trusted HTML/SQL.

### Markdown thành HTML: API tiện nhưng cần policy XSS

`Str::markdown()` và `inlineMarkdown()` dùng CommonMark. Mặc định parser cho phép raw HTML; không render output của nội dung user bằng `{!! !!}` khi chưa cấu hình an toàn. Với nội dung không cần HTML viết tay, strip raw HTML và tắt unsafe links; nếu phải cho phép một phần HTML thì sanitize bằng allowlist HTML Purifier:

```php
$html = Str::markdown($userContent, [
    'html_input' => 'strip',
    'allow_unsafe_links' => false,
]);
```

Markdown parser không thay sanitizer tổng quát khi policy cho phép HTML; lưu source thô và render theo policy hiện hành để có thể đổi parser/sanitizer.

## So sánh thao tác chuỗi gần nghĩa

| API | Kết quả | Dùng khi | Không nên nhầm với |
| --- | --- | --- | --- |
| `__()` | Translation string | UI/message theo locale | Escape/sanitize HTML |
| `trans_choice()` | Translation theo plural rule | Số lượng có grammar khác nhau | `count . ' items'` thủ công |
| `Number::currency()` | Chuỗi hiển thị tiền | Presentation | Phép tính/rounding domain |
| `Number::parse()` | Numeric value theo locale | Nhập chuỗi đã biết locale | Validation/tiền chính xác |
| `Str::slug()` | Slug | URL label | Unique key/authorization token |
| `Str::of()` | Fluent string object | Chuỗi biến đổi tuần tự | Validation/escaping boundary |
| `Str::markdown()` | HTML từ Markdown | Nội dung có policy HTML rõ | Sanitizer mặc định cho input không tin cậy |
| `Str::headline()` / `title()` | Human-readable title heuristic | Nhãn tạm | Từ điển thuật ngữ/brand editorial |

## Kiểm thử localization có giá trị

```php
app()->setLocale('vi');

$this->assertSame('Đơn hàng ORD-1 đã được tạo.', __('orders.placed', ['number' => 'ORD-1']));
$this->assertSame('1 sản phẩm', trans_choice('orders.items', 1, ['count' => 1]));
```

Thực tế nên test fallback locale, missing key, số nhiều biên (0/1/n), placeholder, locale reset giữa hai request/job, định dạng currency/timezone và notification recipient locale.

## Nguồn chính thức

- [Localization](https://laravel.com/docs/13.x/localization)
- [Helpers: strings](https://laravel.com/docs/13.x/helpers#strings)
- [Strings API](https://laravel.com/docs/13.x/strings)
- [Number API](https://laravel.com/docs/13.x/helpers#numbers)
- [Markdown security trong String APIs](https://laravel.com/docs/13.x/strings#markdown-security)
- [Notifications và locale](https://laravel.com/docs/13.x/notifications#specifying-delivery-channels)
