# Cashier Billing: subscription, checkout và webhook reconciliation

> Laravel 13 · Cashier Stripe và Cashier Paddle là hai package riêng, mỗi package có schema/API/provider lifecycle riêng. Xác minh phiên bản package và loại API tài khoản provider trước khi áp dụng; snippets dưới đây chưa chạy trên app cụ thể.

## Chọn Cashier Stripe hay Paddle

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

## Nguồn chính thức

- [Cashier Stripe / Billing](https://laravel.com/docs/13.x/billing)
- [Cashier Paddle](https://laravel.com/docs/13.x/cashier-paddle)
- [Webhook signatures - Stripe Cashier](https://laravel.com/docs/13.x/billing#verifying-webhook-signatures)
- [Webhook signatures - Paddle Cashier](https://laravel.com/docs/13.x/cashier-paddle#verifying-webhook-signatures)
