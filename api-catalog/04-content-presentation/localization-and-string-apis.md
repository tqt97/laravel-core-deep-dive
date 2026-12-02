# Localization, pluralization và String APIs

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Các sample mô tả contract ở mức tài liệu, chưa chạy trong ứng dụng của repo. Hãy khóa PHP/Intl, locale data, translation files và worker reset policy trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Translation line, fallback và placeholder](#translation-line-fallback-va-placeholder)
- [Locale theo request và job](#locale-theo-request-va-job)
- [Date/number formatting](#date-number-formatting)
- [String helpers và fluent `Str::of()`](#string-helpers-va-fluent-str-of)
- [So sánh thao tác chuỗi gần nghĩa](#so-sanh-thao-tac-chuoi-gan-nghia)
- [Kiểm thử localization có giá trị](#kiem-thu-localization-co-gia-tri)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `__()` / `trans()` | Lấy translation line theo key/locale | Không escape/sanitize HTML tự động |
| `trans_choice()` | Chọn message theo plural count | Locale quyết định plural category |
| `Number::currency()` | Format amount cho presentation | Không thay money arithmetic/rounding policy |
| `Number::parse()` | Parse chuỗi số theo locale | Locale phải nằm trong input contract |
| `Str::slug()` | Tạo URL-friendly candidate | Không tự đảm bảo uniqueness |
| `Str::random()` / `Str::password()` | Tạo chuỗi random hoặc password candidate | Không tự quyết định secret storage, expiry hay reset policy |
| `Str::of()` | Fluent string transformation | Không thay validation/encoding policy |
| `Str::markdown()` | Render Markdown thành HTML | User input cần sanitizer/allowlist |
| `Str::headline()` / `title()` | Heuristic human-readable label | Không thay translation/terminology dictionary |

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
// Output: message dùng placeholder; summary chọn segment plural theo locale/count.
```

`__()` lấy translation line, `trans_choice()` áp dụng pluralization rule. Dùng key ổn định thay câu English làm key trong ứng dụng nhiều locale; placeholder phải là dữ liệu đã format/escape đúng context output. HTML translation cần escaping đúng nơi render; translation không phải sanitizer.

#### `__()` / `trans()`

```php
$message = __('orders.placed', ['number' => $order->number]);
$sameMessage = trans('orders.placed', ['number' => $order->number]);
// Output: hai helper lấy cùng translation key; placeholder được thay ở bước translation, không tự HTML-escape.
```

**Bản chất.** `__()` và `trans()` là hai entrypoint tương đương để lấy một translation line, khác `trans_choice()` ở chỗ không chọn plural segment theo count. Translation trả text/HTML theo file ngôn ngữ; sink render vẫn chịu trách nhiệm escaping.

**Khi dùng.** Dùng key ổn định cho label/message theo locale. Dữ liệu placeholder phải được format theo context và không được coi translation file là sanitizer cho HTML từ user.

> [!WARNING]
> Khi kiểm tra, missing key, fallback locale và placeholder mismatch được phát hiện trong test; output HTML không được chèn raw user input chỉ vì nó nằm trong translation string.

Laravel 13 skeleton không tạo sẵn `lang/`; chạy `php artisan lang:publish` khi cần file ngôn ngữ mặc định, hoặc tạo cấu trúc app riêng. Chỉ nhận locale từ allowlist để tránh URL/user preference tùy ý đổi toàn bộ định dạng hoặc truy cập locale chưa được hỗ trợ:

```php
$supported = ['vi', 'en'];
$locale = in_array($user->preferred_locale, $supported, true)
    ? $user->preferred_locale
    : 'vi';

App::setLocale($locale);
// Output: application locale chỉ nhận một trong allowlist `vi`/`en`.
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
// Output: locale được khôi phục dù translation/render throw exception.
```

Locale là mutable application state. Trong long-lived worker/Octane, luôn reset ở lifecycle boundary hoặc dùng middleware/queue locale support; không set locale toàn cục tùy tiện khiến request tiếp theo dùng nhầm ngôn ngữ. Notifications có API locale riêng như `Notification::locale(...)`/`locale(...)` để định tuyến theo recipient; kiểm tra queue serialization và supported locales.

#### `App::setLocale(...)`

```php
$previous = App::currentLocale();
App::setLocale($user->preferred_locale);
$subject = __('mail.invoice_ready');
App::setLocale($previous);
// Output: translation trong scope đọc locale của user; locale trước đó được khôi phục sau call path.
```

**Bản chất.** `App::setLocale()` đổi mutable locale của application context; nó ảnh hưởng các translation/format call sau đó trong cùng execution scope. Nó không tự lưu preference, không đổi timezone và không tự isolate long-lived worker.

**Khi dùng.** Dùng ở request/job boundary sau khi locale đã qua allowlist. Với nhiều locale trong một execution, ưu tiên truyền locale trực tiếp hoặc dùng scoped helper để tránh state leak.

> [!WARNING]
> Khi kiểm tra, request/job kế tiếp trở về locale mặc định hoặc locale riêng của nó; một exception giữa `setLocale()` và restore không được làm worker giữ locale cũ. Dùng `try/finally` hoặc middleware reset.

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
// Output: price/quantity là presentation string; timestamp được hiển thị theo timezone và locale của user.
```

Không dùng formatted currency string trong phép tính; lưu amount dạng integer minor units hoặc decimal theo domain/currency. Currency rounding/scale phụ thuộc tiền tệ và nghiệp vụ; `Number::currency` là presentation, không phải pricing engine, và môi trường cần hỗ trợ Intl phù hợp. Thời gian cần timezone database ID phù hợp DST; locale phải được set rõ trên Carbon nếu muốn tên tháng/ngày dịch; format không thay giá trị timestamp chuẩn.

#### `Number::format(...)`

```php
$quantity = Number::format(1234567.5, locale: 'vi_VN');
// Output: số được format theo locale; kết quả là presentation string, không phải numeric value cho phép tính.
```

**Bản chất.** `Number::format()` format numeric value theo locale và precision/options đã chọn. Nó khác `Number::currency()` ở chỗ không thêm semantics currency nhưng vẫn có rounding/display policy.

**Khi dùng.** Dùng cho quantity, count hoặc number không mang đơn vị tiền. Giữ numeric value trong domain; chỉ gọi format tại response/view boundary.

> [!NOTE]
> Khi kiểm tra, cùng numeric value có grouping/decimal separator khác theo locale và rounding được khóa bằng test. Không parse lại presentation string để làm input domain nếu chưa biết locale.

#### `Carbon::translatedFormat(...)`

```php
$label = Carbon::parse($order->created_at)
    ->setTimezone($user->timezone)
    ->locale($user->preferred_locale)
    ->translatedFormat('d F Y H:i');
// Output: timestamp hiển thị theo timezone và tên tháng/ngày của locale đã chọn.
```

**Bản chất.** `translatedFormat()` format một instant theo locale của Carbon; nó không đổi instant gốc và không tự giải quyết DST nếu timezone không phải IANA ID.

**Khi dùng.** Dùng ở presentation boundary sau khi lưu timestamp chuẩn. Tách timezone conversion khỏi locale selection để không suy diễn ngôn ngữ từ timezone.

> [!NOTE]
> Khi kiểm tra, cùng timestamp có thể đổi ngày/giờ khi timezone đổi nhưng không đổi instant; test boundary DST và locale thiếu translation riêng.

`Number::parse()`, `parseInt()` và `parseFloat()` hiểu dấu thập phân/phân nhóm theo locale; cùng chuỗi có thể cho giá trị khác nhau theo locale. Đây là parser presentation/input, không thay validation: ràng buộc format, range, precision và currency trước khi đưa vào domain. Không chuyển tiền qua float nếu invariant yêu cầu chính xác thập phân.

```php
Number::parse('10,123', locale: 'fr'); // 10.123
Number::parse('10,123', locale: 'en'); // 10123.0
// Output: cùng raw input có thể ra numeric value khác theo locale.
```

### Number locale/currency có scope

#### `Number::withLocale(...)` và `Number::withCurrency(...)`

```php
use Illuminate\Support\Number;

$label = Number::withLocale('vi_VN', fn () =>
    Number::withCurrency('VND', fn () => Number::currency(125000))
);
// Output: callback dùng locale/currency tạm thời; default trước đó được khôi phục sau callback.
```

**Bản chất.** `withLocale()` và `withCurrency()` tạm thay default của Number trong callback rồi restore state trước đó. Chúng tạo scope cho presentation setting, không đổi numeric value, currency arithmetic hoặc rounding policy của domain.

**Khi dùng.** Dùng khi một execution cần render nhiều locale/currency và muốn tránh truyền option lặp lại. Với request/job có locale từ user, ưu tiên truyền option trực tiếp hoặc bao scope thật ngắn; không giữ mutable default trong singleton/worker.

> [!WARNING]
> Khi kiểm tra, exception trong callback vẫn restore locale/currency cũ và callback kế tiếp không thừa hưởng setting của callback trước. `useLocale()`/`useCurrency()` là mutation dài hơn, phải reset ở lifecycle boundary và không được coi là thread/request isolation.

`Number::useLocale()`/`useCurrency()` đổi default dùng về sau trong process; không đặt theo user trong singleton/long-lived worker nếu không reset. `withLocale()`/`withCurrency()` chạy callback với setting tạm rồi khôi phục setting trước đó, phù hợp code có nhiều locale/currency trong cùng execution. Ưu tiên truyền `locale:`/`in:` trực tiếp vào từng API khi muốn dependency hiển thị ngay tại call site; cả hai cách đều chỉ format, không đổi currency arithmetic hay rounding policy.

## String helpers và fluent `Str::of()`

- `Str::slug()` dùng cho slug thân thiện; không đảm bảo unique. Bổ sung unique constraint và collision strategy.
- `Str::random()` tạo chuỗi random cho token-like identifier; với secret/token hãy cân nhắc lifecycle, hashing-at-rest và API `Str::password()`/cryptographic random requirements. Không dùng ID hiển thị làm authorization secret.
- `Str::password()` sinh chuỗi password ngẫu nhiên có ký tự hỗn hợp; nếu dùng làm mật khẩu tài khoản, vẫn phải lưu qua `Hash::make()` và áp chính sách reset/rotation phù hợp.
- `Str::limit()` chỉ cắt chuỗi theo character semantics của helper; không thay grapheme-aware editorial truncation hay HTML-safe truncation.
- Fluent `Str::of()` giúp pipeline string rõ ràng; không biến input thành trusted HTML/SQL.

#### `Str::random(...)`

```php
$publicCode = Str::random(12);
// Output: một chuỗi random dài 12 ký tự; value chưa có expiry hoặc uniqueness guarantee.
```

**Bản chất.** `Str::random()` tạo một chuỗi random dùng cho mã hoặc identifier hiển thị. API chỉ tạo value; nó không cấp expiry, uniqueness database, hashing-at-rest hay authorization.

**Khi dùng.** Dùng cho mã ngắn hạn hoặc candidate identifier sau khi bổ sung collision check, expiry và rate limit. Với bearer token hoặc secret dài hạn, lưu hash và thiết kế revoke/consume policy riêng.

> [!WARNING]
> Khi kiểm tra, hai lần tạo không trả cùng value trong test không deterministic, nhưng database vẫn phải bắt collision. Không ghi value vào log/URL/exception và không coi độ dài random là bằng chứng đã có expiry hoặc authorization.

#### `Str::password(...)`

```php
$temporaryPassword = Str::password(20);
// Output: password candidate dài theo policy; chưa được hash và không được lưu plaintext.
```

**Bản chất.** `Str::password()` tạo password candidate theo policy ký tự của helper, không tạo account credential hoàn chỉnh. Nó không hash, không gửi an toàn, không cấp reset token và không áp dụng password history/rotation.

**Khi dùng.** Dùng cho flow cấp mật khẩu tạm thời khi bước kế tiếp gọi `Hash::make()` và ép đổi mật khẩu. Nếu cần token machine-to-machine, dùng token generator/lifecycle phù hợp thay vì biến password thành bearer credential.

> [!WARNING]
> Khi kiểm tra, plaintext chỉ tồn tại trong scope gửi/ghi hash được kiểm soát, không xuất hiện trong log hoặc exception; credential hết hạn và bị revoke theo policy. Không đưa password candidate vào URL hoặc queue payload không mã hóa.

#### `Str::limit(...)`

```php
$preview = Str::limit($description, 120, '…');
// Output: chuỗi presentation bị cắt theo semantics của helper và thêm ending; source text không bị thay đổi.
```

**Bản chất.** `Str::limit()` tạo preview text theo giới hạn ký tự/ending của helper; nó không hiểu grapheme cluster, HTML tree hay ngữ nghĩa accessibility của nội dung.

**Khi dùng.** Dùng cho plain-text preview tại presentation boundary. Với emoji/ngôn ngữ cần grapheme-aware truncation, HTML/Markdown hoặc nội dung cần giữ nguyên link/tag, dùng formatter chuyên biệt trước khi render.

> [!NOTE]
> Khi kiểm tra, output không vượt policy length nhưng không được cắt giữa HTML tag hoặc coi là bản tóm tắt ngữ nghĩa. Test Unicode combining mark, emoji và text đã chứa HTML trước khi đưa vào UI.

### Markdown thành HTML: API tiện nhưng cần policy XSS

`Str::markdown()` và `inlineMarkdown()` dùng CommonMark. Mặc định parser cho phép raw HTML; không render output của nội dung user bằng `{!! !!}` khi chưa cấu hình an toàn. Với nội dung không cần HTML viết tay, strip raw HTML và tắt unsafe links; nếu phải cho phép một phần HTML thì sanitize bằng allowlist HTML Purifier:

```php
$html = Str::markdown($userContent, [
    'html_input' => 'strip',
    'allow_unsafe_links' => false,
]);
// Output: HTML không giữ raw HTML input và unsafe link policy được áp dụng trước khi render.
```

Markdown parser không thay sanitizer tổng quát khi policy cho phép HTML; lưu source thô và render theo policy hiện hành để có thể đổi parser/sanitizer.

#### `Str::inlineMarkdown(...)`

```php
$inline = Str::inlineMarkdown($userLabel, ['html_input' => 'strip']);
// Output: Markdown được render ở inline context; không tạo block-level HTML như full Markdown renderer.
```

**Bản chất.** `inlineMarkdown()` dùng cho nội dung nằm trong một dòng/inline container; nó vẫn là HTML output và vẫn chịu policy về raw HTML, link và user input.

**Khi dùng.** Dùng cho label/comment ngắn cần emphasis hoặc link inline. Với body content, dùng `markdown()` và sanitize theo policy đầy đủ.

> [!WARNING]
> Khi kiểm tra, input chứa block marker/HTML không làm vỡ layout inline hoặc tạo sink XSS ngoài policy. “Inline” chỉ mô tả output shape, không phải security guarantee.

## So sánh thao tác chuỗi gần nghĩa

#### `trans_choice()`

```php
$label = trans_choice('invoice.items', $itemCount, ['count' => $itemCount]);

// Output: translation segment được chọn theo count và plural rule của locale hiện tại.
```

**Bản chất.** `trans_choice()` chọn translation line theo số lượng và plural rule của locale; nó không chỉ nối số vào một message cố định.

**Khi dùng.** Dùng cho count-aware UI. Test locale có plural rule khác nhau; không dùng cho phép tính hoặc formatting số.

> [!NOTE]
> Khi kiểm tra, count boundary `0`, `1` và nhiều hơn chọn đúng translation segment của locale; placeholder `:count` phải được thay đúng và missing key phải có fallback rõ ràng.

#### `Number::currency()`

```php
$display = Number::currency(1999.5, in: 'USD', locale: 'en_US');

// Output: chuỗi presentation theo locale/currency; giá trị này không dùng để cộng trừ.
```

**Bản chất.** `Number::currency()` dùng Intl để format amount theo currency/locale. Nó không thay money value object, rounding policy hay database precision.

**Khi dùng.** Tính toán bằng minor units/decimal domain service rồi mới format; không parse ngược chuỗi đã format để ghi database.

> [!NOTE]
> Khi kiểm tra, cùng amount nhưng locale/currency khác tạo string khác nhau theo contract hiển thị; không dùng output string để tính tổng hoặc ghi ngược vào database.

#### `Number::parse()`

```php
$amount = Number::parse('1.234,56', locale: 'de_DE');

// Output: chuỗi được parse theo locale thành numeric value; input sai format phải bị validation reject.
```

**Bản chất.** `Number::parse()` diễn giải chuỗi number theo locale, ngược chiều với formatting. Locale là một phần của input contract.

**Khi dùng.** Dùng khi nhận số từ form/UI đã biết locale. Validate range/precision sau parse và không dùng float cho tiền exact.

> [!NOTE]
> Khi kiểm tra, chuỗi `1.234,56` được parse theo `de_DE` khác `en_US`; input sai locale/precision phải trở thành validation error trước domain calculation.

#### `Str::slug()`

```php
$slug = Str::slug('Laravel nâng cao: Queue & Cache', separator: '-');

// Output: candidate slug URL-friendly; uniqueness vẫn do database/collision policy đảm nhiệm.
```

**Bản chất.** `Str::slug()` chuẩn hóa text thành slug bằng transliteration/separator. Đây là heuristic presentation/URL helper, không phải collision-resistant identifier.

**Khi dùng.** Tạo candidate slug rồi enforce unique bằng database constraint/suffix. Không dùng làm secret hoặc authorization token.

> [!NOTE]
> Khi kiểm tra, cùng title tạo candidate slug ổn định theo separator, nhưng hai record trùng title vẫn phải qua unique constraint/collision strategy riêng.

#### `Str::of()`

```php
$normalized = Str::of($title)
    ->squish()
    ->lower()
    ->replaceMatches('/[^a-z0-9 ]+/i', '');

// Output: Stringable chain; gọi ->toString() khi cần scalar string.
```

**Bản chất.** `Str::of()` tạo `Stringable`, cho phép xâu chuỗi transformation mà chưa cần tạo output ở từng bước. Nó không tự validate encoding hay HTML safety.

**Khi dùng.** Dùng cho pipeline biến đổi local; chốt normalization policy trước khi lưu và không dùng thay validation schema.

> [!NOTE]
> Khi kiểm tra, mỗi bước chain trả `Stringable` và output cuối có normalization đúng policy; regex/locale không được bị hiểu nhầm là validation đầy đủ.

#### `Str::markdown()`

```php
$html = Str::markdown($markdown, ['html_input' => 'strip']);

// Output: HTML từ Markdown theo policy; source không tin cậy vẫn cần sanitizer/allowlist phù hợp.
```

**Bản chất.** `Str::markdown()` chuyển Markdown thành HTML theo parser/options. Đây là compiler/parser, không phải XSS sanitizer mặc định cho mọi policy.

**Khi dùng.** Dùng cho content pipeline có policy HTML rõ; user-generated content cần strip/allowlist và sanitize URL/attributes.

> [!NOTE]
> Khi kiểm tra, raw HTML bị strip theo option đã cấu hình và unsafe link bị reject/neutralize theo policy; Markdown render không thay sanitizer cho HTML policy rộng hơn.

#### `Str::headline()`

```php
$label = Str::headline('payment_status');

// Output: nhãn dạng "Payment Status" theo heuristic; acronym/thuật ngữ domain có thể cần override.
```

**Bản chất.** `Str::headline()` chuyển delimiter/case thành nhãn dễ đọc cho UI. Nó không biết acronym, brand name hay grammar của locale.

**Khi dùng.** Dùng cho fallback label/admin tooling; UI public nên dùng translation key hoặc label biên tập thủ công.

> [!NOTE]
> Khi kiểm tra, delimiter được chuyển thành khoảng trắng và label đọc được; acronym/brand/domain term phải có translation hoặc dictionary riêng nếu heuristic cho kết quả sai.

#### `title()`

```php
$label = Str::of('api response status')->title()->toString();

// Output: title case heuristic; đây không phải localization engine.
```

**Bản chất.** `title()` viết hoa từ theo quy tắc đơn giản; nó khác `headline()` ở mục đích normalization và không hiểu thuật ngữ domain.

**Khi dùng.** Dùng cho label tạm/developer-facing text; dùng translation catalog cho nội dung user-facing ổn định.

> [!NOTE]
> Khi kiểm tra, title case chỉ áp dụng cho label tạm; text public cần translation key để không phụ thuộc heuristic viết hoa của helper.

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
// Output: test khóa translation, placeholder và plural branch ở locale `vi`.
```

Thực tế nên test fallback locale, missing key, số nhiều biên (0/1/n), placeholder, locale reset giữa hai request/job, định dạng currency/timezone và notification recipient locale.

## Ví dụ trọng tâm

Luồng này kết hợp locale selection, pluralization và escaping ở đúng boundary presentation.

```php
$message = trans_choice('orders.items', $count, ['count' => $count]);
// Output: chuỗi được chọn theo locale và plural rule hiện hành; count không được nối thủ công vào message.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `__()` / `trans()` | Một translation line | Không chọn plural segment theo count |
| `trans_choice()` | Message phụ thuộc count | Khác `__()` ở plural rule và locale grammar |
| `App::setLocale()` | Đổi locale trong execution scope | Mutable state; phải restore ở worker/request boundary |
| `Number::currency()` | Format amount thành text | Không thay money arithmetic/rounding policy |
| `Number::format()` | Format quantity/number không có currency | Vẫn trả presentation string, không phải domain number |
| `Number::parse()` | Parse input theo locale | Không thay validation range/precision |
| `Carbon::translatedFormat()` | Hiển thị instant theo timezone/locale | Không đổi timestamp gốc hoặc tự giải quyết DST |
| `Str::slug()` | Candidate URL slug | Không phải unique ID hoặc secret |
| `Str::random()` / `Str::password()` | Sinh code/password candidate | Không tự tạo expiry, hashing hay authorization |
| `Str::markdown()` | Compile Markdown thành HTML | Không tự là sanitizer cho mọi HTML policy |

## Lưu ý khi sử dụng

> [!WARNING]
> Tách rõ ba boundary: translation/pluralization quyết định message, Number quyết định format/parse theo locale, còn HTML/Markdown cần escaping và sanitizer theo sink. Không đưa formatted string trở lại domain calculation.

## Tham khảo

- [Localization](https://laravel.com/docs/13.x/localization)
- [Helpers: strings](https://laravel.com/docs/13.x/helpers#strings)
- [Strings API](https://laravel.com/docs/13.x/strings)
- [Number API](https://laravel.com/docs/13.x/helpers#numbers)
- [Markdown security trong String APIs](https://laravel.com/docs/13.x/strings#markdown-security)
- [Notifications và locale](https://laravel.com/docs/13.x/notifications#specifying-delivery-channels)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
