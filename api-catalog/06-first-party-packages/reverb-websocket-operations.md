# Laravel Reverb: WebSocket, bảo mật và vận hành nhiều node

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Phân biệt ba luồng dữ liệu](#phan-biet-ba-luong-du-lieu)
- [Cài đặt và ranh giới host/port](#cai-at-va-ranh-gioi-hostport)
- [Allowed origins không phải CORS hay channel authorization](#allowed-origins-khong-phai-cors-hay-channel-authorization)
- [Reverse proxy, TLS và health](#reverse-proxy-tls-va-health)
- [Capacity: mỗi kết nối tiêu thụ file descriptor và memory](#capacity-moi-ket-noi-tieu-thu-file-descriptor-va-memory)
- [Horizontal scaling bằng Redis Pub/Sub](#horizontal-scaling-bang-redis-pubsub)
- [Queue, payload và delivery contract](#queue-payload-va-delivery-contract)
- [Runbook kiểm tra theo lớp](#runbook-kiem-tra-theo-lop)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `broadcast($event)` | Publish event tới channel | Không bảo đảm browser nhận/replay |
| `PrivateChannel` / `PresenceChannel` | Authorize subscriber | Callback phải scope actor/tenant/resource |
| `php artisan reverb:start` | Chạy WebSocket server | Cần process manager, TLS/proxy và health signal |
| `REVERB_HOST` / `REVERB_SERVER_HOST` | Tách public endpoint và server bind | Nhầm hai giá trị gây connect/publish lỗi |
| `toOthers()` | Bỏ socket phát mutation khỏi fan-out | Cần socket ID; không phải dedup |
| Reverb scaling | Chia tải nhiều server | Cần shared pub/sub và connection draining |

#### `broadcast`

```php
broadcast(new OrderUpdated($order));
// Output: event được đưa vào broadcast pipeline; client nhận hay không còn phụ thuộc queue, channel auth và reconnect.
```

**Bản chất.** Publish event tới channel; authorization, reconnect và replay không tự được bảo đảm.

**Khi dùng.** Dùng để phát event sau khi domain state đã commit và payload đã được allowlist. Với notification quan trọng, lưu state/replay riêng thay vì coi WebSocket là delivery ledger.

> [!WARNING]
> Khi kiểm tra, client không nhận event không đồng nghĩa command thất bại; broadcast cần auth, reconnect và duplicate handling riêng.

#### `PrivateChannel`

```php
new PrivateChannel('orders.'.$order->id);
// Output: channel name được tạo cho resource; quyền subscribe vẫn do authorization callback/server quyết định.
```

**Bản chất.** Private/presence channel cần authorize actor-resource ở server, không tin channel name từ client.

**Khi dùng.** Dùng cho channel cần server authorize actor với resource/tenant. Presence chỉ trả metadata tối thiểu cần cho UX.

> [!WARNING]
> Khi kiểm tra, user không thuộc resource nhận 403 và không subscribe được; allowed origin không thay channel authorization.

#### `toOthers`

```php
broadcast(new OrderUpdated($order))->toOthers();
// Output: socket ID hiện tại bị loại khỏi fan-out; socket khác vẫn nhận event nếu broadcast delivery thành công.
```

**Bản chất.** Loại socket hiện tại khỏi broadcast; không phải dedupe hoặc delivery guarantee cho client khác.

**Khi dùng.** Dùng khi client gửi mutation không cần nhận lại chính event vừa phát. Giữ socket ID đúng request và không dùng API này để chống duplicate.

> [!NOTE]
> Khi kiểm tra, socket hiện tại bị loại khỏi fan-out còn socket khác vẫn có thể nhận; reconnect/retry vẫn có thể tạo event lặp.

#### `reverb:start`

```shell
php artisan reverb:start --host=0.0.0.0 --port=8080
# Output: WebSocket server bind trên host/port nội bộ; process manager chịu restart/health lifecycle.
```

**Bản chất.** `reverb:start` chạy long-lived WebSocket server và giữ connection state trong process. Nó khác `broadcast()` là server runtime, không phải publish operation.

**Khi dùng.** Dùng dưới Supervisor/container process manager với TLS termination, readiness và graceful shutdown rõ. Không chạy foreground không giám sát trong production.

> [!WARNING]
> Khi kiểm tra, public `REVERB_HOST` không bị nhầm với bind `REVERB_SERVER_HOST`; worker restart/drain phải có reconnect policy cho client.

#### `REVERB_HOST` và `REVERB_SERVER_HOST`

```env
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
REVERB_HOST=ws.example.com
REVERB_PORT=443
# Output: server bind nội bộ tách khỏi endpoint public mà backend/client dùng để kết nối.
```

**Bản chất.** `REVERB_SERVER_*` xác định socket bind của Reverb; `REVERB_*` xác định endpoint public/backend broadcast. Nhầm hai cặp gây connect, publish hoặc TLS proxy lỗi.

**Khi dùng.** Dùng giá trị public qua TLS/reverse proxy và bind private trong container/network. Client build-time config phải trỏ public endpoint, không trỏ port nội bộ.

> [!NOTE]
> Khi kiểm tra, backend publish được tới server và browser handshake được qua public origin; không expose app secret trong Vite bundle.

#### `REVERB_SCALING_ENABLED` với Redis Pub/Sub

```env
REVERB_SCALING_ENABLED=true
REVERB_SCALING_CHANNEL=private-reverb
# Output: các Reverb node chia sẻ event fan-out qua Redis; connection state vẫn nằm ở node đang giữ socket.
```

**Bản chất.** Horizontal scaling dùng shared pub/sub để node nhận broadcast có thể phát tới connection đang nằm ở node khác. Redis pub/sub không phải message history hoặc client replay store.

**Khi dùng.** Dùng khi nhiều node cần fan-out đồng nhất, kèm load balancer sticky/draining và capacity budget. Theo dõi Redis latency, channel fan-out và connection count.

> [!WARNING]
> Khi kiểm tra, event tới đúng node/socket trong topology nhiều node nhưng disconnect vẫn mất event nếu không có replay layer; Redis outage không được che bằng cách silently drop broadcast quan trọng.

## Phân biệt ba luồng dữ liệu

1. **Event từ Laravel tới Reverb**: thường là queued broadcasting job, gửi bằng credentials server-side.
2. **WebSocket client tới Reverb**: kết nối dài hạn tới public host/port qua reverse proxy hỗ trợ `Upgrade`.
3. **Private/presence channel authorization**: HTTP request tới Laravel để kiểm tra user và channel callback.

WebSocket handshake thành công không chứng minh user có quyền vào private channel; `allowed_origins` chỉ giới hạn nguồn trình duyệt, không thay authentication/authorization. Channel policy cần ràng buộc actor với resource/tenant và chỉ trả presence metadata tối thiểu.

## Cài đặt và ranh giới host/port

Laravel 13 cung cấp `php artisan install:broadcasting --reverb`; command thiết lập package, frontend dependencies và config phù hợp. Có thể dùng `php artisan reverb:install` khi cài thủ công. Phân biệt `REVERB_SERVER_HOST/PORT` (địa chỉ bind của server) với `REVERB_HOST/PORT` (địa chỉ Laravel backend gửi broadcast): production thường dùng hai cặp giá trị khác nhau. Client Echo thường dùng các biến build-time như `VITE_REVERB_HOST/PORT`, vì vậy cần đồng bộ chúng với public endpoint.

```env
# Reverb process bên trong private network/container:
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080

# Host public phía sau TLS reverse proxy/load balancer:
REVERB_HOST=ws.example.com
REVERB_PORT=443
# Output: Reverb bind `0.0.0.0:8080` trong private network, còn client kết nối qua public TLS host `wss://ws.example.com:443`.
```

Giữ `REVERB_APP_SECRET` ở server-side secret store; browser chỉ cần public app key. Không expose port nội bộ trực tiếp nếu edge proxy là nơi terminate TLS và enforce network policy.

## Allowed origins không phải CORS hay channel authorization

Khai báo `allowed_origins` theo từng app trong `config/reverb.php`; tránh `*` ở production nếu không phục vụ nhiều origin công khai có chủ đích. Origin allowlist giảm cross-site WebSocket abuse nhưng không xác minh user. Private/presence channels vẫn cần `/broadcasting/auth` với middleware/guard và policy kiểm tra ownership/tenant.

```php
// routes/channels.php
Broadcast::channel('orders.{order}', function (User $user, Order $order): bool {
    return $user->tenant_id === $order->tenant_id
        && $user->can('view', $order);
});
// Output: private channel chỉ authorize user cùng tenant và có policy view Order; origin allowlist không thay rule này.
```

Với SPA Sanctum, broadcast auth route phải dùng middleware đúng cho stateful cookie hoặc API bearer flow; không mở endpoint authorization công khai để “sửa” lỗi kết nối.

## Reverse proxy, TLS và health

Proxy phải chuyển tiếp HTTP/1.1 upgrade headers (`Upgrade`, `Connection`), host và thông tin scheme/IP theo cấu hình trusted proxy. Public client dùng `wss://`; app server có thể nói HTTP tới Reverb trên mạng private. Đưa endpoint WebSocket `/app` và API `/apps` qua proxy theo nhu cầu; kiểm tra idle timeout, connection draining và behavior của load balancer.

```nginx
location / {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_pass http://reverb:8080;
}
<!-- Output: Nginx chuyển tiếp WebSocket upgrade tới Reverb private service; TLS termination và reconnect vẫn thuộc hạ tầng/client policy. -->
```

Đây là khung cấu hình, cần rà TLS, trusted proxy, URI routing, header sanitation và timeout theo hạ tầng. Không tin forwarded headers từ client internet trực tiếp. Quản lý process bằng Supervisor/systemd/container orchestrator; dùng `php artisan reverb:restart` khi deploy để đóng kết nối có kiểm soát rồi cho process manager khởi động lại.

## Capacity: mỗi kết nối tiêu thụ file descriptor và memory

- WebSocket giữ connection state trong memory và file descriptor. Kiểm tra `ulimit -n`, giới hạn container/systemd/Supervisor và giới hạn connection của Nginx/LB đồng thời.
- Event loop mặc định `stream_select` bị giới hạn thực tế quanh 1.024 open files; Reverb tự dùng `ext-uv` nếu cài để xử lý tải lớn hơn. Đo tải kết nối thực tế, không suy ra capacity chỉ từ CPU.
- Theo dõi số connection, message rate, reconnect storm, event loop lag, memory, file descriptors, dropped/failed broadcasts và queue backlog.
- Có thể dùng Pulse Reverb recorders/cards; khi Reverb scale ngang, chỉ chạy daemon `pulse:check` trên một node.

## Horizontal scaling bằng Redis Pub/Sub

```env
REVERB_SCALING_ENABLED=true
# Output: các node dùng Redis Pub/Sub để fan-out broadcast; node offline không nhận lại message đã phát.
```

Các Reverb node dùng Redis trung tâm để fan-out message qua Pub/Sub; đặt sau load balancer và bảo đảm mọi node dùng cùng Redis topology. Redis Pub/Sub không durable: consumer/node offline không nhận lại message đã phát. Dữ liệu quan trọng cần nguồn bền vững riêng; client nên tải lại snapshot qua HTTP/API khi reconnect. Đừng nhầm Redis scaling của Reverb với queue connection phát broadcast jobs.

Scaling không tự bảo đảm exactly-once, thứ tự toàn cục, replay sau reconnect hay presence nhất quán khi node/network lỗi. Nếu UI cần phát hiện event bị thiếu, gắn version/sequence; khi reconnect, tải snapshot có thẩm quyền và xử lý event idempotent.

## Queue, payload và delivery contract

Broadcast events thường là queued jobs. Chọn queue riêng khi latency/throughput realtime khác email; chỉ dùng `ShouldBroadcastNow` cho event nhỏ, không cần decouple và chấp nhận request coupling với lỗi/latency của broadcast.

Payload nên chứa identifier và field client cần, tránh serialize model lớn hoặc PII/secret. Broadcast là tín hiệu cập nhật UI, không thay transaction/outbox/domain event bền vững; broadcast fail sau commit không được làm mất dữ liệu nghiệp vụ. Gắn version hoặc `updated_at` để client bỏ event cũ, và query lại server khi nghi ngờ gap.

## Runbook kiểm tra theo lớp

1. Browser WebSocket handshake: DNS, TLS, port, `wss`, upgrade headers và origin.
2. Laravel broadcasting: queue worker, queue name, credentials, `REVERB_HOST/PORT/SCHEME`, lỗi publish.
3. Private channel auth: `/broadcasting/auth`, guard/cookie/CSRF, callback ownership và tenant.
4. Multi-node: Redis connectivity, `REVERB_SCALING_ENABLED`, load balancer health/draining và node logs.
5. Capacity/recovery: FD/memory, event loop, reconnect storm, process restart và `pulse:check` topology.

`--debug` hữu ích khi điều tra nhưng có thể xuất payload/metadata và tạo log lớn; bật ngắn hạn, giới hạn quyền log rồi tắt sau chẩn đoán. Kiểm thử reconnect, Redis outage, queue backlog, deploy restart và auth denial trên staging tương tự production.

## Ví dụ trọng tâm

API này minh họa WebSocket origin, channel authorization and connection capacity.

```php
broadcast(new OrderUpdated($order));
// Output: event được publish tới channel đã authorize; reconnect không đảm bảo replay.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `broadcast()` | Publish event tới channel | Không replay/delivery guarantee khi client disconnect |
| Private/presence channel | Authorize subscription | Origin allowlist không thay resource policy |
| Queue + Reverb | Tách publish khỏi request | Có queue latency/retry/duplicate; client cần reconcile |

## Lưu ý khi sử dụng

> [!WARNING]
> Origin/channel auth, TLS/proxy và Redis scaling là các boundary khác nhau.

## Tham khảo

- [Laravel Reverb](https://laravel.com/docs/13.x/reverb)
- [Broadcasting và channel authorization](https://laravel.com/docs/13.x/broadcasting)
- [Sanctum SPA broadcast authorization](https://laravel.com/docs/13.x/sanctum#authorizing-private-broadcast-channels)
- [Pulse](https://laravel.com/docs/13.x/pulse)

- [Tài liệu Laravel 13 — broadcasting](https://laravel.com/docs/13.x/broadcasting)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
