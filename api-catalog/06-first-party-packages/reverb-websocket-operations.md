# Laravel Reverb: WebSocket, bảo mật và vận hành nhiều node

> Reverb là server WebSocket first-party, tích hợp Laravel Broadcasting/Echo. Package, phiên bản Echo và cấu hình hạ tầng phải được khóa/kiểm tra riêng; ví dụ tập trung vào ranh giới vận hành, không thay cấu hình cụ thể của Nginx, load balancer hay cloud.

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

## Nguồn chính thức

- [Laravel Reverb](https://laravel.com/docs/13.x/reverb)
- [Broadcasting và channel authorization](https://laravel.com/docs/13.x/broadcasting)
- [Sanctum SPA broadcast authorization](https://laravel.com/docs/13.x/sanctum#authorizing-private-broadcast-channels)
- [Pulse](https://laravel.com/docs/13.x/pulse)
