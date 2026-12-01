# Cashier Billing: subscription, checkout và webhook reconciliation

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn Cashier Stripe hay Paddle](#chon-cashier-stripe-hay-paddle)
- [Package làm billing projection, không thay entitlement model](#package-lam-billing-projection-khong-thay-entitlement-model)
- [Checkout: allowlist price ID phía server](#checkout-allowlist-price-id-phia-server)
- [Webhook xác minh chữ ký nhưng vẫn phải idempotent](#webhook-xac-minh-chu-ky-nhung-van-phai-idempotent)
- [Plan change, proration và quantity](#plan-change-proration-va-quantity)
- [Trial, payment failure và hoàn tiền](#trial-payment-failure-va-hoan-tien)
- [Kiểm thử và vận hành](#kiem-thu-va-van-hanh)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `noProrate()->swap()` | Đổi subscription price/plan mà không tạo prorated charge | Billing provider vẫn là source of truth; webhook reconciliation cần thiết |
| `newSubscription()->create()` | Tạo subscription mới qua Cashier | Cần idempotency/customer state và xử lý payment failure |
| `invoice()` / `invoices()` | Đọc hóa đơn từ provider | Không giả định local DB là ledger đầy đủ |
| `WebhookController` | Đồng bộ trạng thái provider về app | Verify signature, deduplicate event và xử lý out-of-order |

## Chọn Cashier Stripe hay Paddle

#### `noProrate()->swap`

```php
$subscription = $user->subscription('default');

$subscription->noProrate()->swap('price_premium_monthly');

// Output: provider đổi price mà không tạo proration invoice cho phần thời gian còn lại.
```

**Bản chất.** Không trộn trait, webhook route hay migration giữa hai package. Chọn theo provider/contract tài khoản, quốc gia, tax/checkout flow và nhu cầu vận hành; chuyển provider là migration dữ liệu/billing riêng, không phải chỉ đổi `driver`.

**Khi dùng.** Dùng khi business muốn đổi plan nhưng không tính credit/debit giữa kỳ. Xác nhận provider price, currency, tax và entitlement mapping; webhook vẫn là nguồn đồng bộ trạng thái cuối cùng.

> [!NOTE]
> Oracle là provider price đổi đúng nhưng không tạo proration charge; local entitlement chỉ đổi sau webhook/reconciliation.

#### `newSubscription()->create()`

```php
$subscription = $user->newSubscription('default', $priceId)->create($paymentMethodId);
// Output: provider customer/subscription được tạo hoặc exception payment; entitlement chưa nên coi là durable trước webhook.
```

**Bản chất.** `newSubscription()->create()` tạo subscription provider và ghi projection Cashier. Payment failure, SCA, duplicate request và customer state có thể làm flow không hoàn tất.

**Khi dùng.** Dùng sau khi server đã allowlist price/payment method và có idempotency strategy. Để webhook/reconciliation quyết định trạng thái cuối cùng.

> [!WARNING]
> Oracle là retry không tạo hai subscription cho cùng intent; local row và provider state phải reconcile khi response timeout sau khi provider đã tạo charge.

#### `invoice()` và `invoices()`

```php
$latest = $user->subscription('default')?->latestInvoice();
$history = $user->invoices();
// Output: đọc invoice projection/provider result; không đồng nghĩa app đã có immutable accounting ledger.
```

**Bản chất.** `invoice()`/`invoices()` phục vụ đọc hóa đơn theo provider/Cashier contract. Pagination, currency, tax và status semantics thuộc provider; local subscription table không phải toàn bộ invoice history.

**Khi dùng.** Dùng cho UI billing hoặc reconciliation read model. Với accounting/compliance, lưu ledger riêng và map provider invoice ID/receipt.

> [!NOTE]
> Oracle là invoice ngoài tenant/user scope không được trả; provider pagination/temporary failure phải có fallback thay vì biến empty response thành “không có hóa đơn”.

#### `WebhookController`

```php
Route::post('/billing/webhook', [WebhookController::class, 'handleWebhook']);
// Output: webhook chỉ được xử lý sau signature verification; duplicate/out-of-order event phải đi qua idempotent handler.
```

**Bản chất.** Cashier webhook controller nhận provider event sau khi middleware verify signature và đồng bộ package state. Nó không biến webhook delivery thành exactly-once hoặc đảm bảo event order.

**Khi dùng.** Dùng package controller/route contract làm ingestion boundary, rồi phát application event/reconciliation job hẹp cho side effect nội bộ.

> [!WARNING]
> Oracle là event trùng không lặp side effect và event cũ không ghi đè trạng thái mới; lưu event receipt khi cần audit/replay và không log raw signature/payload chứa PII.

| Nhu cầu | Cashier Stripe | Cashier Paddle |
| --- | --- | --- |
| Tích hợp provider | Stripe Billing, Customer, Price, Invoice, PaymentIntent | Paddle Billing; Cashier Paddle 2.x không phải Paddle Classic |
| Subscription lifecycle | Trial, quantity, multi-product, swap/proration, invoices, metered usage | Trial, quantity, multi-product, pause/resume, price preview, transaction |
| Đổi plan | `swap`, `noProrate()->swap`, `swapAndInvoice` | `swap`, Paddle transaction/checkout flow theo API hiện hành |
| Webhook | Cashier middleware xác minh Stripe signature | Cashier middleware xác minh Paddle signature |

Không trộn trait, webhook route hay migration giữa hai package. Chọn theo provider/contract tài khoản, quốc gia, tax/checkout flow và nhu cầu vận hành; chuyển provider là migration dữ liệu/billing riêng, không phải chỉ đổi `driver`.

## Package làm billing projection, không thay entitlement model

Billable model giữ provider customer ID và Cashier subscription state. Quyền dùng sản phẩm nên được tính từ subscription status + plan mapping + grace/trial policy của ứng dụng; không suy ra từ `success_url`, giá do client gửi hay việc user đã từng checkout.

```php
// Ví dụ Stripe Cashier: kiểm tra access ở Policy/middleware/service.
$subscription = $user->subscription('default');

$canUsePaidFeatures = $user->subscribed('default')
    && ! $subscription?->ended();

if ($subscription?->onGracePeriod()) {
    // Quyền vẫn còn đến hết billing period nếu đó là chính sách app.
}

if ($user->hasIncompletePayment('default')) {
    // Điều hướng user hoàn tất SCA/payment; chưa cấp entitlement mới.
}
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

`subscribed()` vẫn true khi subscription bị hủy nhưng đang trong grace period. Phân biệt trial, active, past due, incomplete, paused, canceled-at-period-end và ended; đừng tự ánh xạ tất cả thành một boolean `is_paid` mà không định nghĩa thời điểm chuyển trạng thái. Với Paddle, `paused()`/`onPausedGracePeriod()` có semantics riêng; app phải quyết định có giữ quyền trong thời gian pause hay không.

Giữ một entitlement projection dễ truy vấn cho authorization, nhưng cập nhật nó từ trạng thái provider đã xác minh và reconciliation job. Khi access nhạy cảm, kiểm tra trạng thái/timestamp gần nhất và có đường xử lý webhook trễ; cache cứng quyền vô thời hạn sẽ làm user giữ access sau refund/cancel.

## Checkout: allowlist price ID phía server

```php
$priceId = config("billing.plans.{$validatedPlan}.stripe_price_id");

abort_unless($priceId, 422);

$checkout = $request->user()
    ->newSubscription('default', $priceId)
    ->checkout([
        'success_url' => route('billing.return'),
        'cancel_url' => route('billing.plans'),
    ]);

return $checkout;
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Validate plan key rồi ánh xạ sang price ID cấu hình phía server; không để client truyền tùy ý price, quantity, trial days, tax behavior hoặc customer ID. URL quay về chỉ là UX: provider có thể chưa capture/confirm payment, checkout có thể yêu cầu SCA, và webhook có thể đến sau redirect.

Paddle Checkout Sessions/overlay và Cashier Stripe Checkout có request/response khác nhau. Không dùng một payload shape chung rồi giả định hai provider có cùng semantics về trial, payment collection, proration hoặc completion.

## Webhook xác minh chữ ký nhưng vẫn phải idempotent

Cashier tự xác minh chữ ký webhook bằng middleware của package. Cấu hình secret qua `STRIPE_WEBHOOK_SECRET` hoặc `PADDLE_WEBHOOK_SECRET` trong môi trường; không giả định có cấu trúc `webhook.secret` chung trong `config/cashier.php`, vì hai package có cấu hình riêng. Giữ verification bật trên endpoint production; không nới middleware để làm webhook test qua. Đảm bảo proxy không sửa raw body/header signature và secret được provision ngoài source control.

Cashier tự xử lý nhiều event để đồng bộ bảng của package; handler tùy chỉnh nên chỉ phát lệnh nghiệp vụ hẹp. Provider có thể retry, gửi event trùng hoặc event cũ sau event mới. Thiết kế side effect theo event ID/idempotency key, lưu receipt nếu cần exactly-once effect ở ứng dụng, và so timestamp/version/state trước khi ghi projection để event đến trễ không hoàn nguyên trạng thái mới hơn.

```php
// Phác thảo application handler sau khi signature đã được xác minh:
DB::transaction(function () use ($event): void {
    if (WebhookReceipt::query()->whereKey($event->id)->exists()) {
        return;
    }

    WebhookReceipt::create(['id' => $event->id, 'type' => $event->type]);
    ReconcileBillingState::dispatch($event->customerId)->afterCommit();
});
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Nếu transaction ghi receipt commit nhưng dispatch gặp lỗi, dùng outbox hoặc scheduled reconciliation để không mất công việc. Không gọi provider network API trong transaction đang giữ row lock. Acknowledge nhanh sau durable receipt/queue handoff, rồi xử lý state và entitlement tách biệt.

## Plan change, proration và quantity

```php
// Đổi giá có prorate theo provider mặc định:
$subscription->swap($nextPriceId);

// Stripe: đổi giá không prorate:
$subscription->noProrate()->swap($nextPriceId);

// Stripe: tạo invoice ngay; invoice luôn được phát hành:
$subscription->swapAndInvoice($nextPriceId);
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Plan change có thể tạo invoice tức thời, credit, proration hoặc yêu cầu xác thực thêm; trình bày tổng tiền/chu kỳ hiệu lực trước khi xác nhận. `noProrate()` không có tác dụng trước `swapAndInvoice()` vì phương thức sau luôn phát invoice. Giữ mapping plan nội bộ ↔ provider price/version và audit thay đổi để support có thể giải thích hóa đơn.

Quantity/usage không nên nhận giá trị cuối từ browser. Tính số seat/resource từ dữ liệu có thẩm quyền, dùng API increment/decrement hoặc usage reporting đúng billing model, và bảo vệ chống ghi trùng do retry. Đối với usage-based metering, phát sự kiện usage với identity/idempotency ổn định; tổng hợp nội bộ để đối soát invoice.

## Trial, payment failure và hoàn tiền

- Có payment method upfront và trial không yêu cầu phương thức thanh toán là hai flow khác nhau; xác định rõ lúc nào user được vào sản phẩm và lúc nào bắt đầu thu tiền.
- `incomplete` / `past_due` thường yêu cầu user xác nhận thanh toán; có màn hình resume/SCA và thông báo phù hợp thay vì đánh dấu account đã active chỉ vì checkout được tạo.
- Cancellation at period end khác cancel ngay; Paddle pause khác cancellation. Ghi rõ quyền trong grace period và cách resume.
- Refund/chargeback không tự động đồng nghĩa tài khoản nên bị xóa; áp dụng policy nghiệp vụ, giữ audit trail và tránh xóa dữ liệu kế toán cần đối soát.
- Dùng webhook để đồng bộ trạng thái provider, nhưng chạy reconciliation định kỳ cho subscription mắc ở trạng thái pending/failed do mất webhook hoặc downtime.

## Kiểm thử và vận hành

- Dùng Cashier test helpers/fakes cho app behavior; giữ một sandbox integration check cho signature, checkout, SCA, webhook và migration package.
- Test event trùng, sai chữ ký, event đến sai thứ tự, payment incomplete, retry sau crash và duplicate dispatch.
- Alert webhook failure/backlog, age của receipt chưa xử lý, drift giữa provider và local projection, failed invoice và reconciliation mismatch.
- Không log secret, payment method, raw webhook body hoặc PII không cần thiết; giới hạn quyền dashboard/provider key theo môi trường.
- Khi nâng Cashier, đọc migration/upgrade guide của chính package và backup trước khi migration thay schema.

## Ví dụ trọng tâm

API này minh họa billing provider state, entitlement projection and webhook reconciliation.

```php
$checkout = $user->newSubscription('default', ['price_basic'])->checkout();
// Output: checkout tạo flow provider; entitlement chỉ nên cập nhật từ webhook/reconciliation.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| Stripe Cashier | Stripe subscription/customer/invoice contract | Webhook signature, proration and provider state remain external contracts |
| Paddle Cashier | Paddle transaction/subscription contract | Payload/status semantics differ; không dùng Stripe assumptions |
| Local entitlement projection | App authorization/read model | Must reconcile from verified webhook/provider state; not billing source of truth |

## Lưu ý khi sử dụng

> [!WARNING]
> Checkout tạo intent; webhook là source of truth cho trạng thái billing; không cấp quyền chỉ từ redirect thành công.

## Tham khảo

- [Cashier Stripe / Billing](https://laravel.com/docs/13.x/billing)
- [Cashier Paddle](https://laravel.com/docs/13.x/cashier-paddle)
- [Webhook signatures - Stripe Cashier](https://laravel.com/docs/13.x/billing#verifying-webhook-signatures)
- [Webhook signatures - Paddle Cashier](https://laravel.com/docs/13.x/cashier-paddle#verifying-webhook-signatures)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
