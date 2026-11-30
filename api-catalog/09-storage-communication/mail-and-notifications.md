# Mail và Notifications

## Chọn abstraction

Mail phù hợp khi message là email-specific. Notification phù hợp khi cùng một event cần route tới mail, database, broadcast hoặc custom channel. Cả hai có thể queue; queue chỉ thay thời điểm delivery, không đảm bảo provider nhận đúng một lần.

```php
$user->notify(new InvoiceReadyNotification($invoice));

Mail::to($user)->queue(new InvoiceMail($invoice));
```

## Những điều phải khai báo

- `via()` là routing policy, không phải authorization.
- `toMail`, `toDatabase` và `toBroadcast` nên tạo payload nhỏ, versioned.
- `ShouldQueue` cần retry/backoff/failure handling và idempotency policy.
- Locale của notification phải được giữ khi queue để worker không dùng locale mặc định.

`Notification::fake()` chứng minh code đã yêu cầu gửi; không chứng minh SMTP/provider đã deliver. Với email nghiệp vụ quan trọng, lưu delivery intent/status và quan sát provider response.

## Quyết định về hợp đồng

API này đáng học vì the mechanism described by mail and notifications. Ghi rõ input, authorization/context, representation và side-effect boundary; không dùng một happy path để suy ra contract đầy đủ.

## Tình huống phản chứng

Thiết kế request/fixture khiến a queued notification retries after the provider accepted the first delivery. Quyết định explicit là reject, conflict, retry, compensate hay eventual consistency; assert cả status/exception lẫn state sau request.

## Bằng chứng kiểm chứng

Proof riêng của mail and notifications là the state transition and correlation evidence for mail and notifications. Kiểm tra response cùng DB/cache/job/event/audit liên quan; nếu phụ thuộc version/driver, ghi matrix. Khi chưa có runtime, chỉ bàn giao recipe và expected evidence.
