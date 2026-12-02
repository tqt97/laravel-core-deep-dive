# Laravel MCP: xây server và gọi capabilities

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [MCP giải quyết bài toán gì?](#mcp-giai-quyet-bai-toan-gi)
- [Tools: hành động có schema và authorization](#tools-hanh-ong-co-schema-va-authorization)
- [Resources, templates và prompts](#resources-templates-va-prompts)
- [Xác thực web server: Sanctum hay Passport OAuth](#xac-thuc-web-server-sanctum-hay-passport-oauth)
- [Laravel MCP Client và nối AI SDK](#laravel-mcp-client-va-noi-ai-sdk)
- [MCP Apps và ranh giới browser](#mcp-apps-va-ranh-gioi-browser)
- [Kiểm thử và vận hành](#kiem-thu-va-van-hanh)
- [Chọn primitives](#chon-primitives)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `Mcp::registerClient()` | Đăng ký named MCP client/provider | Token/OAuth config phải tách theo user/tenant và secret boundary |
| `Server::tool()` | Expose tool capability cho AI client | Input không tin cậy; authorize, validate và rate-limit như public endpoint |
| `Server::resource()` / `prompt()` | Expose resource hoặc prompt contract | Không trả secret/tenant data chỉ vì client khám phá được |
| MCP auth/transport | HTTP/SSE hoặc local process transport | Verify origin/credential, timeout và replay/abuse policy |

## MCP giải quyết bài toán gì?

Model Context Protocol chuẩn hóa cách AI client khám phá và gọi **tools**, đọc **resources** và lấy **prompts** từ server. Laravel MCP có thể chạy server qua HTTP cho client từ xa hoặc qua local process cho agent cục bộ. Đây là integration boundary mới vào ứng dụng: mọi capability phải được xem như endpoint công khai có input không tin cậy.

```bash
composer require laravel/mcp
php artisan vendor:publish --tag=ai-routes
php artisan make:mcp-server OrderServer
php artisan make:mcp-tool FindOpenOrders
# Output: package, server và tool skeleton được tạo; cần review route, permission và generated files trước khi expose capability.
```

Server class đăng ký class tool/resource/prompt; route `Mcp::web()` hoặc `Mcp::local()` xác định transport/entry point. Tạo server không tự bảo vệ quyền truy cập: web route cần middleware, và từng capability vẫn phải scope/authorize dữ liệu.

```php
// routes/ai.php
use App\Mcp\Servers\OrderServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/orders', OrderServer::class)
    ->middleware(['auth:sanctum', 'throttle:mcp']);

// Nếu chỉ dùng local AI client, đăng ký local thay cho route web:
// Mcp::local('orders', OrderServer::class);
// Output: remote MCP route có Sanctum identity và throttle; local transport không public qua HTTP.
```

Chỉ expose transport cần dùng. Web phù hợp client truy cập từ xa; local server được client khởi chạy như tiến trình Artisan và thường dùng với coding agent/dev tools. Không mở thêm local process bằng quyền shell cho user request.

## Tools: hành động có schema và authorization

Tool là capability có thể gây side effect. JSON Schema giúp client/model hiểu hình dạng input, nhưng không thay validation nghiệp vụ, authorization, transaction hay idempotency. Mỗi lần gọi phải kiểm tra actor/tenant và trạng thái domain; không dựa vào việc tool đã bị ẩn khỏi danh sách.

```php
namespace App\Mcp\Tools;

use App\Models\Order;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Tìm đơn đang mở thuộc tenant hiện tại.')]
final class FindOpenOrders extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer()
                ->description('Số đơn tối đa cần trả về; mặc định 10.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $input = $request->validate([
            'limit' => ['integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();
        abort_unless($user && $user->can('viewAny', Order::class), 403);

        $orders = Order::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('status', 'open')
            ->limit($input['limit'] ?? 10)
            ->get(['id', 'number', 'status']);

        return Response::structured(['orders' => $orders->toArray()]);
    }
}
// Output: tool trả structured orders đã scope tenant; schema không thay validation/authorization tại domain.
```

Schema là contract mô tả; server phải validate lại vì caller có thể tự gửi JSON trái schema. Giới hạn kích thước output, tránh trả model/secret thô, không đưa exception nội bộ/SQL/token vào `Response::error()`. Với thao tác ghi như tạo invoice hoặc hoàn tiền, yêu cầu confirmation ở product workflow, kiểm tra lại policy và dùng idempotency key ở domain service.

`outputSchema()` có thể khai báo structured result để client parse an toàn hơn; vẫn validate output/domain result trước khi phát ra. `shouldRegister()`/conditional registration loại capability khỏi discovery và protocol invocation khi điều kiện false; vẫn giữ Policy/authorization trong domain service vì quyền có thể đổi sau lúc client đã discover tool hoặc service được gọi qua đường khác.

Với server có nhiều tool, searchable catalog giảm số schema được quảng cáo ban đầu: dùng `Laravel\Mcp\Server\Tools\ToolSearch::class` làm key trong `$tools`, rồi khai báo tool classes làm value. Catalog tìm theo tên/mô tả/schema và cung cấp `search_tools`/`execute_tools`; giới hạn `mcp.tool_search.max_tool_calls` và `max_output_bytes`. Đây là giảm token/khám phá, không phải security boundary.

## Resources, templates và prompts

- **Resource** là dữ liệu client/model có thể đọc làm context; thiết kế URI ổn định, MIME type, kích thước, freshness và quyền truy cập như một API đọc.
- **Resource template** dùng URI có biến cho tài nguyên động; kiểm tra từng ID/tenant khi resolve URI, tránh IDOR qua URI template.
- **Prompt** là mẫu hội thoại tái sử dụng, có arguments/schema riêng; không dùng prompt để thực thi quyền hay giữ bí mật hệ thống.
- **Tool** là hành động được gọi; không dùng Resource cho operation ghi hoặc xem việc model chọn tool là consent của người dùng.

MCP hỗ trợ cache hints cho server discovery, danh sách primitive và resource read. Mặc định cache hints là private với TTL 0; chỉ đánh dấu public/cache lâu khi response thực sự không chứa dữ liệu theo user/tenant. Cache sai scope có thể làm lộ dữ liệu chéo user.

## Xác thực web server: Sanctum hay Passport OAuth

```php
// Token đã phát cho client tin cậy / app nội bộ
Mcp::web('/mcp/internal', OrderServer::class)
    ->middleware('auth:sanctum');

// OAuth discovery + registration cho MCP clients hỗ trợ OAuth
Mcp::oauthRoutes(registration: false);
Mcp::web('/mcp/orders', OrderServer::class)
    ->middleware('auth:api'); // guard Passport theo cấu hình ứng dụng
// Output: OAuth discovery/registration và route MCP dùng guard được cấu hình; registration phải rate-limit hoặc tắt.
```

Sanctum phù hợp khi client dùng được bearer token đã cấp. OAuth 2.1 với Passport thường tương thích rộng hơn cho remote MCP clients, nhưng thêm client consent, redirect/callback, key management và lifecycle OAuth. Docs MCP hiện diễn giải Passport OAuth như lớp ánh xạ client sang authenticatable model; custom scopes chưa được hỗ trợ như một OAuth authorization server đầy đủ.

Endpoint dynamic client registration do `Mcp::oauthRoutes()` bật là public theo MCP protocol và mỗi registration có thể tạo OAuth client trong DB. Rate-limit route này hoặc tắt registration bằng `registration: false` nếu hệ thống chỉ cho client cấu hình trước. Dùng TLS, giới hạn token audience/scope, rotate/revoke credentials và không log `Authorization` header.

Trong `handle(Request $request)`, `$request->user()` cho biết actor đã xác thực. Dù đã có route middleware, vẫn áp Policy/Gate và tenant scope tại từng tool/resource; server-level auth chỉ xác minh danh tính, không tự cấp quyền trên record.

### Hai hướng OAuth có tên gọi gần nhau

- `Mcp::oauthRoutes()` bảo vệ **server của bạn** để remote AI clients đăng nhập vào ứng dụng qua Passport.
- `Client::withOAuth()` + `Mcp::oAuthRoutesFor()` kết nối **user của bạn tới server bên ngoài**, hoàn tất consent/account linking và lưu `TokenSet` cho lần gọi tool sau.

Hướng outbound yêu cầu authorization server advertise PKCE `S256`; lưu access/refresh token và expiry bằng encrypted cast/secret storage, chỉ lấy token theo user đã đăng nhập, refresh trước khi hết hạn và hỗ trợ unlink/revoke. Không gọi `Auth::user()` trong queued agent: truyền participant đã authorize và resolve credential theo participant.

```php
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Client;
use Laravel\Mcp\Client\OAuth\TokenSet;
use Laravel\Mcp\Facades\Mcp;

Mcp::registerClient('projects', fn () => Client::web(config('services.projects.mcp_url'))
    ->withOAuth(
        clientId: config('services.projects.client_id'),
        clientSecret: config('services.projects.client_secret'),
    )
    ->withToken(fn () => Auth::user()->projects_token));

Mcp::oAuthRoutesFor('projects', function (string $client, TokenSet $token) {
    // Ghi token đã mã hóa, expiry và refresh token cho user đang kết nối.
    return redirect('/chat');
}, middleware: ['web', 'auth']);
// Output: token MCP của project được lưu theo expiry/refresh policy; redirect không tự chứng minh client đã được authorize.
```

## Laravel MCP Client và nối AI SDK

#### `Client::web()` và `Client::callTool()`

```php
use Laravel\Mcp\Client;

$client = Client::web(config('services.inventory.mcp_url'))
    ->withToken($user->inventory_mcp_token);

$tools = $client->tools();
$result = $client->callTool('list_inventory', ['sku' => 'SKU-42']);
// Output: client discover tools rồi gọi list_inventory với token đã allowlist host; timeout/response limit vẫn cần áp dụng.
```

**Bản chất.** Named client (`Mcp::registerClient`) giúp cấu hình token/OAuth theo người dùng và tái sử dụng trong app. Khi nhúng tool collection vào Laravel AI SDK, spread collection thành array; queued agent phải resolve credential từ participant/job payload được authorize, không dựa vào `Auth::user()` trong worker.

**Khi dùng.** Dùng `Client::web()` cho MCP server remote đã allowlist; gọi `callTool()` sau khi actor/tenant đã authorize và giới hạn timeout, pagination, response bytes.

> [!NOTE]
> Khi kiểm tra, credential được resolve theo actor/tenant và URL allowlist; không gửi bearer token tới arbitrary MCP host.

#### `Mcp::registerClient()`

```php
Mcp::registerClient('inventory', fn () => Client::web(
    config('services.inventory.mcp_url')
));
// Output: named client được đăng ký để resolve lại theo application lifecycle.
```

**Bản chất.** `Mcp::registerClient()` tạo named client/provider seam; credential và endpoint được resolve theo config/factory thay vì hard-code trong từng tool call.

**Khi dùng.** Dùng cho nhiều MCP server hoặc credential policy khác nhau. Với credential per-user/tenant, factory phải lấy actor đã authorize, không giữ token trong singleton lâu sống.

> [!WARNING]
> Khi kiểm tra, client name không cho phép caller đổi tùy ý thành arbitrary URL và token không bị chia giữa tenant; test cache/container scope trong queued agent.

#### `Server::resource()` và `prompt()`

```php
$server->resource('orders://open', fn (Request $request) =>
    Response::text($request->user()->orders()->open()->limit(20)->get()->toJson())
);
// Output: resource trả dữ liệu đã scope; prompt/resource discovery không tự cấp quyền đọc.
```

**Bản chất.** `resource()` expose dữ liệu đọc theo URI; `prompt()` expose reusable instruction/template. Cả hai là protocol contract, không phải trusted instruction hoặc bypass Policy.

**Khi dùng.** Dùng resource cho data có provenance/URI rõ và prompt cho workflow template không chứa secret. Giới hạn size, paginate, authorize tenant và sanitize khi render ở client.

> [!NOTE]
> Khi kiểm tra, URI ngoài scope bị từ chối, response không chứa raw model/secret và prompt được xem như untrusted content ở phía client.

```php
use Laravel\Mcp\Client;

$client = Client::web(config('services.inventory.mcp_url'))
    ->withToken($user->inventory_mcp_token);

$tools = $client->tools();
$result = $client->callTool('list_inventory', ['sku' => 'SKU-42']);
// Output: result từ MCP server là untrusted content; không render hoặc thực thi như instruction nếu chưa validate.
```

Named client (`Mcp::registerClient`) giúp cấu hình token/OAuth theo người dùng và tái sử dụng trong app. Khi nhúng tool collection vào Laravel AI SDK, spread collection thành array; queued agent phải resolve credential từ participant/job payload được authorize, không dựa vào `Auth::user()` trong worker.

Client kết nối lazy khi lần đầu list/call capability; named client disconnect khi kết thúc request. Dùng `connect()/disconnect()` nếu cần lifecycle tường minh, `withTimeout()` cho giới hạn request và `tools(limit: ...)`/`resources(limit: ...)` để giới hạn pagination.

Client ngoài có thể thay đổi URL/schema/payload. Không cho người dùng tự đặt arbitrary MCP server URL nếu backend fetch thay họ: rủi ro SSRF, truy cập metadata/private network và exfiltration qua bearer token. Dùng host allowlist, chặn IP nội bộ sau DNS resolve/redirect, timeout/response size limit và không gửi credential tới host khác origin.

Ngoài tools, client có thể list/call prompts và list/read resources. Kết quả server ngoài là untrusted content: sanitize khi render, giữ provenance/source URI và không coi resource/prompt là instruction đáng tin. Paginate/limit discovery ở server lớn; dữ liệu trả về có thể chứa nhiều nội dung hơn UI cần.

## MCP Apps và ranh giới browser

MCP Apps ghép tool với HTML resource qua `#[RendersApp]` để hiển thị dashboard/form tương tác trong sandbox iframe của host hỗ trợ. App resource có thể nhận dữ liệu từ tool nhưng không nên được xem như trusted first-party page: kiểm soát nguồn dữ liệu, escape output, tránh nhúng secret, hạn chế navigation/network và xác minh origin/host policy theo MCP client cụ thể.

## Kiểm thử và vận hành

#### `Server::tool(ToolClass::class, $arguments)`

```php
$result = $server->tool(FindOpenOrders::class, [
    'tenant_id' => $tenantId,
    'status' => 'open',
]);

// Output: tool trả structured result sau validation/authorization; không expose raw model graph.
```

**Bản chất.** `Server::tool()` là capability boundary để MCP client gọi tool class. Arguments đến từ client không tin cậy; tool phải tự validate schema, authorize actor/tenant và kiểm soát side effect.

**Khi dùng.** Dùng test tool với input hợp lệ, thiếu field, oversized payload, unauthorized tenant và provider timeout. Write tool cần idempotency/audit; read tool cần field allowlist.

> [!NOTE]
> Khi kiểm tra, input sai/unauthorized bị reject trước side effect; structured response không được chứa raw model graph hoặc secret.

- Unit test tool bằng `Server::tool(ToolClass::class, $arguments)`; assert response, side effect và quyền cho actor/tenant khác nhau.
- Dùng `php artisan mcp:inspector <server>` để kiểm tra discovery, input schema, auth headers, resources và prompts trước khi nối client thật.
- Fake HTTP cho MCP client remote; test timeout, 401/403, malformed/oversized response, rate limit, token expiry và server unavailable.
- Ghi audit event ở domain layer cho write tool; log tool name, actor ID, tenant ID, correlation ID và outcome, tránh log raw arguments/results nếu chứa dữ liệu cá nhân.
- Theo dõi protocol/package version và compatibility từng MCP host; capability như OAuth, structured output, apps và transport không được mọi host hỗ trợ đồng nhất.

## Chọn primitives

| Nhu cầu | MCP primitive | Quyết định thiết kế |
| --- | --- | --- |
| Tra cứu/cập nhật domain state | Tool | Validate, authorize, idempotency cho write |
| Đọc tài liệu/snapshot làm context | Resource | URI ổn định, scope tenant, cache private mặc định |
| Mẫu workflow hội thoại | Prompt | Arguments có schema, không nhúng quyền/secret |
| Giao diện nhúng | MCP App resource + tool | Sandbox, escape output, giảm dữ liệu gửi xuống client |

## Ví dụ trọng tâm

API này minh họa tool/resource authorization and protocol lifecycle.

```php
$server->tool('orders.lookup', fn (OrderLookup $tool) => $tool->handle());
// Output: tool có schema và authorization boundary trước khi truy cập dữ liệu.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `Server::tool()` | Expose action có schema | Input không tin cậy, cần authorize ngay lúc gọi |
| `Server::resource()` | Expose dữ liệu đọc | Resource không phải instruction đáng tin; phải scope tenant |
| `Client::callTool()` | Gọi MCP server ngoài | URL/credential/response đều là trust boundary và SSRF risk |

## Lưu ý khi sử dụng

> [!WARNING]
> MCP tool/resource/prompt có lifecycle khác nhau; OAuth/Sanctum và audit cần được kiểm tra riêng.

## Tham khảo

- [Laravel MCP 13.x](https://laravel.com/docs/13.x/mcp)
- [Laravel AI SDK: MCP tools](https://laravel.com/docs/13.x/ai-sdk#mcp-tools)
- [Laravel Passport](https://laravel.com/docs/13.x/passport)
- [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
