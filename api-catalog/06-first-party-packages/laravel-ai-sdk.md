# Laravel AI SDK: agents, tools và multimodal APIs

> Laravel 13 · Cài riêng bằng `composer require laravel/ai`; publish config/migrations và chạy migration theo docs đúng phiên bản package. AI SDK là first-party package, không phải API có sẵn chỉ vì cài `laravel/framework`.

## Chọn abstraction: prompt, agent hay tool

- Dùng prompt trực tiếp cho một lần gọi không có state hoặc tool.
- Dùng class `Agent` cho instructions, context, tool set, provider/model và output contract có tên, có thể inject qua container.
- Dùng tool chỉ để gọi một hành động nghiệp vụ hẹp. Model đề xuất lời gọi; tool của ứng dụng vẫn phải xác thực input, tenant, quyền và trạng thái domain.
- Dùng structured output khi caller cần schema ổn định; không dùng văn xuôi rồi tự parse bằng regex.

```php
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

final class TicketTriage implements Agent, HasStructuredOutput
{
    use Promptable;

    public function instructions(): string
    {
        return 'Phân loại ticket. Không tự thay đổi trạng thái hoặc gửi phản hồi.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'category' => $schema->string()->enum(['billing', 'bug', 'other'])->required(),
            'priority' => $schema->integer()->min(1)->max(5)->required(),
            'summary' => $schema->string()->required(),
        ];
    }
}

$result = (new TicketTriage)->prompt($ticketText);
$data = $result->toArray();
```

Schema bảo đảm shape/type theo khả năng provider, không chứng minh nội dung đúng sự thật hay được phép áp dụng. Validate output như input bên ngoài; domain service quyết định transition cuối cùng.

## Tools: ranh giới quyền và human approval

Tool method nên nhỏ, typed, có mô tả rõ, trả kết quả tối thiểu. Với refund, xóa dữ liệu, gửi tiền hoặc gửi thông báo bên ngoài, yêu cầu approval và kiểm tra lại quyền/trạng thái ngay lúc thực thi. Không coi prompt/instructions là authorization.

```php
// Phác thảo: khai báo Tool theo contract của package đang cài.
// Trong handle(): validate arguments, authorize actor + tenant,
// kiểm tra trạng thái hiện tại, rồi gọi domain service idempotent.
```

Laravel AI SDK hỗ trợ tool approval và dispatch các event liên quan. Sub-agent có thể được dùng như tool, nhưng tool cần approval nên đặt ở agent top-level: sub-agent hiện không truyền pending approval lên parent theo cùng semantics. Khi tool ném exception, agent có thể tiếp tục và model nhận lỗi làm tool result; không đưa thông tin nhạy cảm trong exception message.

## Conversation, lịch sử và queued agent

Package có conversation persistence khi publish migration; trước khi tải lịch sử, luôn ràng buộc conversation với user/tenant hiện tại. Giới hạn số message, redact dữ liệu nhạy cảm, đặt retention/deletion policy, và tránh gửi toàn bộ lịch sử không cần thiết.

Nếu tool có sẵn từ một MCP server, package `laravel/mcp` cung cấp client để discover/call tool rồi expose vào agent; xem bài [Laravel MCP](laravel-mcp.md) cho auth, client lifecycle, resources/prompts và kiểm soát SSRF.

Không nhận conversation ID từ client rồi tiếp tục vô điều kiện. Trước `continue($id, as: $user)`, kiểm tra conversation thuộc participant hiện tại bằng store contract `VerifiesConversationOwnership` (database store mặc định có `conversationBelongsTo`). Conversation được scope theo agent và participant; vẫn cần authorization theo quyền nghiệp vụ/tenant của ứng dụng. Giới hạn lịch sử/context trước khi gửi để kiểm soát token và dữ liệu.

Queued agent cần tái tạo provider trong method `provider()` nếu credential cấu hình theo user; không serialize secret hoặc SDK client trong job. Job phải idempotent và có trạng thái pending/running/failed để retry không tạo tác dụng phụ trùng.

## Streaming, queue và vận hành

- `stream()` phù hợp phản hồi tương tác; nếu trả stream từ route, thiết kế auth, timeout, disconnect cleanup và proxy buffering cho SSE.
- `queue()` phù hợp tác vụ dài; phản hồi bất đồng bộ cần trạng thái/job ID và polling/broadcast có authorization.
- Tool-call nhiều bước làm tăng latency, token và chi phí. Đặt giới hạn steps/tokens/timeout; ghi nhận `usage`, provider/model, latency và failover event.
- Streaming response có thể không có raw HTTP response; không phụ thuộc `$response->raw` để lấy telemetry cho mọi mode.
- Không log prompt/attachment nguyên văn mặc định. Redact PII, API key, credentials và nội dung tenant trước logging/tracing.

## Failover và lỗi provider

```php
use Laravel\Ai\Enums\Lab;

$response = (new TicketTriage)->prompt(
    $ticketText,
    provider: [Lab::OpenAI, Lab::Anthropic],
);
```

Failover chỉ chạy với `FailoverableException` như rate limit, provider overloaded/unavailable hoặc thiếu credits; lỗi request/validation thông thường không tự fallback. Provider dự phòng có thể khác model, chính sách lưu dữ liệu, vùng xử lý và giá. Không retry mù thao tác có side effect; tách quyết định model khỏi lệnh thực thi domain.

## Embeddings, vector search và cache

```php
use Laravel\Ai\Embeddings;

$vectors = Embeddings::for($documents)->generate();
```

Vector search cần embedding model/dimension nhất quán giữa ingest và query, vector column/index phù hợp driver, cùng kế hoạch re-embedding khi đổi model. Laravel 13 hỗ trợ truy vấn vector trên PostgreSQL + `pgvector` và MariaDB 11.7+; docs có `Schema::ensureVectorExtensionExists()` và vector index HNSW/cosine. Cast `AsVector` nằm ở Eloquent core; xem [bài casts](../01-eloquent-database/eloquent-casts-scopes-and-hooks.md). Kiểm tra metric, index, filter tenant và query plan. Không xem similarity score là authorization hoặc bằng chứng đủ để truy cập record.

Cache embeddings có thể giảm chi phí nhưng cần key theo provider/model/dimensions/normalization và policy dữ liệu. Thay model hoặc preprocessing có thể làm cache/vector corpus không tương thích.

## Classification, reranking và media

`Classification::of(...)->questions(...)->classify()` trả câu trả lời typed kèm probability/score; hữu ích cho routing/moderation có ngưỡng. Classification hiện được đánh dấu experimental trong docs, nên pin version và không coi probability là bảo đảm. `Collection::rerank(...)` dùng model reranker sắp xếp lại candidates sau bước retrieval; giới hạn `limit`, đo relevance/latency, và chỉ đưa candidates đã lọc theo tenant/quyền.

```php
use Laravel\Ai\Classification;
use Laravel\Ai\Classification\Boolean;
use Laravel\Ai\Classification\Choice;

$result = Classification::of($supportRequest)
    ->questions([
        'urgent' => new Boolean('Có cần phản hồi ngay không?', [
            'true' => 'Có dấu hiệu khẩn cấp',
            'false' => 'Không thể hiện tính khẩn cấp',
        ]),
        'department' => new Choice('Chuyển yêu cầu cho nhóm nào?', [
            'billing' => 'Hóa đơn và thanh toán',
            'technical' => 'Lỗi và tích hợp',
        ]),
    ])
    ->classify();

$urgent = $result['urgent']->isTrue(threshold: 0.85);
```

SDK còn có `Image::of(...)->generate()`, audio generation/transcription, multimodal attachments, file stores và provider vector stores. Năng lực phụ thuộc provider/model; xử lý output như untrusted content, kiểm tra file/URL và lưu ở storage có ACL. Gọi media API có chi phí/latency cao; queue hóa tác vụ dài, giới hạn bytes/duration, và không cho input user tùy ý tải URL nội bộ.

## Provider-native tools và ranh giới dữ liệu

Provider tools chạy phía nhà cung cấp thay vì gọi tool trong ứng dụng. Đây là khác biệt quan trọng về nơi dữ liệu được truy cập/xử lý và khả năng kiểm toán. Laravel AI SDK cung cấp `WebSearch`, `WebFetch`, `FileSearch` và `CodeExecution`; mỗi tool chỉ dùng được với một số provider/model nhất định.

```php
use Laravel\Ai\Providers\Tools\WebFetch;
use Laravel\Ai\Providers\Tools\WebSearch;

public function tools(): iterable
{
    return [
        (new WebSearch)->max(5)->allow(['laravel.com', 'php.net']),
        (new WebFetch)->max(3)->allow(['docs.laravel.com']),
    ];
}
```

`allow()` giới hạn domain, không chứng minh nội dung trang đáng tin hay an toàn. Xem kết quả web/file như input không tin cậy; chống prompt injection, không để model tự quyết định truy cập tenant hoặc thực thi side effect. Với `FileSearch`, scope store và metadata filter theo tenant trước khi expose; không giả định metadata filter thay được ACL ở tầng ứng dụng. `CodeExecution` chạy trong sandbox provider, nhưng dữ liệu/file đưa vào vẫn có thể rời hệ thống của bạn; chỉ bật khi chấp nhận data residency và policy của provider.

Với agent có nhiều tool, `ToolSearch` có thể defer một nhóm tool để provider chỉ nạp định nghĩa khi cần, giảm token và nhiễu lựa chọn. Laravel docs hiện liệt kê hỗ trợ OpenAI, Azure và Anthropic; đây là provider capability, không phải mọi backend đều hỗ trợ. SDK ném exception nếu provider không hỗ trợ, vì vậy cần kiểm tra provider khi đổi model/failover. Tool vẫn phải tự authorize và validate như tool thông thường. `FileStorage::readOnly($disk)` là lựa chọn least privilege khi agent chỉ cần đọc; `FileStorage::all($disk)` còn có thể tạo/sửa/xóa/di chuyển file, nên chỉ expose qua disk sandbox và allowlist tool. MCP tools cũng cần package MCP, credentials giới hạn quyền và kiểm soát dữ liệu gửi sang server.

Khi dùng `#[UseCheapestModel]` hoặc `#[UseSmartestModel]`, package có thể chọn model khác sau lần nâng cấp SDK/provider; hành vi, tham số và chi phí có thể đổi. Dùng model tường minh qua `#[Model(...)]` khi cần output và ngân sách ổn định, đồng thời ghi nhận provider/model thực tế trong telemetry.

## Khôi phục conversation bị gián đoạn

Store đánh dấu turn lỗi là `MessageStatus::Failed` nhưng vẫn giữ các bước đã hoàn tất. Tool call không có result được gửi lại như interrupted khi tiếp tục vì SDK không thể biết tool đã chạy trước khi process/provider lỗi hay chưa. Với tác vụ có side effect, đừng retry mù: dùng idempotency key, truy vấn trạng thái domain/reconcile trước khi chạy lại, hoặc yêu cầu người vận hành xử lý trạng thái không xác định. UI có thể đọc `$message->status`, `$message->providerToolCalls()` và `$message->toolResults()` để trình bày trạng thái, nhưng quyết định retry phải thuộc orchestration/domain layer.

## Kiểm thử mà không gọi provider thật

AI SDK cung cấp fakes cho agent và các tác vụ như embeddings; dùng assertion trên prompt/tool/output để test orchestration, đồng thời có một contract/smoke check riêng cho credential, rate limit, model availability và provider behavior ở môi trường kiểm soát.

```php
TicketTriage::fake([
    ['category' => 'billing', 'priority' => 2, 'summary' => 'Không nhận được hóa đơn'],
]);

$response = (new TicketTriage)->prompt('Khách báo không nhận được hóa đơn.');

TicketTriage::assertPrompted(fn (\Laravel\Ai\Prompts\AgentPrompt $prompt) => $prompt->contains('hóa đơn'));
```

Structured-output fake có thể sinh dữ liệu theo schema nếu không khai báo response; điều đó chỉ kiểm tra wiring/schema, không chứng minh model thật tuân thủ. Fake embeddings không kiểm tra quality, dimensions của provider, vector index hay retrieval relevance.

## Checklist trước production

1. Scope actor/tenant cho conversation, documents, tools và vector retrieval.
2. Phân biệt model suggestion với authorized domain command; approval phải được kiểm tra lại khi thực thi.
3. Giới hạn input/context/attachments, timeout, steps, token, queue concurrency và chi phí theo user.
4. Redact logs, xác định retention và consent/data residency theo provider.
5. Idempotency cho queued work và mọi tool có side effect; retry/failover không được nhân đôi hành động.
6. Quan sát `AgentFailed`, `AgentFailedOver`, `ToolFailed`, usage và latency; không phát payload nhạy cảm ra broadcast.
7. Pin package/provider/model configuration; kiểm tra khả năng provider khác nhau cho structured output, tools, streaming và media.
8. Với provider-native tool/MCP/file tool, xác định nơi xử lý dữ liệu, tool permissions, domain/store allowlist, retention và cách xử lý kết quả không tin cậy.

## Nguồn chính thức

- [Laravel AI SDK 13.x](https://laravel.com/docs/13.x/ai-sdk)
- [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Laravel AI SDK v1](https://laravel.com/blog/introducing-laravel-ai-sdk-v1)
