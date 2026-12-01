# Laravel AI SDK: agents, tools và multimodal APIs

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Chọn abstraction: prompt, agent hay tool](#chon-abstraction-prompt-agent-hay-tool)
- [Tools: ranh giới quyền và human approval](#tools-ranh-gioi-quyen-va-human-approval)
- [Conversation, lịch sử và queued agent](#conversation-lich-su-va-queued-agent)
- [Streaming, queue và vận hành](#streaming-queue-va-van-hanh)
- [Failover và lỗi provider](#failover-va-loi-provider)
- [Embeddings, vector search và cache](#embeddings-vector-search-va-cache)
- [Classification, reranking và media](#classification-reranking-va-media)
- [Provider-native tools và ranh giới dữ liệu](#provider-native-tools-va-ranh-gioi-du-lieu)
- [Khôi phục conversation bị gián đoạn](#khoi-phuc-conversation-bi-gian-oan)
- [Kiểm thử mà không gọi provider thật](#kiem-thu-ma-khong-goi-provider-that)
- [Checklist trước production](#checklist-truoc-production)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API/nhóm API | Vai trò | Điểm cần phân biệt |
| --- | --- | --- |
| `continue($id, as: $user)` | Tiếp tục conversation persisted | Scope conversation theo actor/tenant trước khi tải history |
| `provider()` | Chọn provider/model capability | Không giấu cost, timeout, token budget hoặc fallback policy |
| `stream()` | Stream model output về client | Backpressure, disconnect và partial output cần xử lý |
| `queue()` | Đưa generation vào queue | Không trả kết quả sync; cần status/retry/idempotency |
| `Classification::of()->questions()->classify()` | Structured classification flow | Validate schema/output và kiểm soát provider cost |
| `Collection::rerank()` | Rerank candidates theo model | Rerank không thay authorization/filter tenant |
| `MessageStatus::Failed` | Biểu diễn turn/generation thất bại | Giữ completed steps; retry không được nhân đôi side effect |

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
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Schema bảo đảm shape/type theo khả năng provider, không chứng minh nội dung đúng sự thật hay được phép áp dụng. Validate output như input bên ngoài; domain service quyết định transition cuối cùng.

## Tools: ranh giới quyền và human approval

Tool method nên nhỏ, typed, có mô tả rõ, trả kết quả tối thiểu. Với refund, xóa dữ liệu, gửi tiền hoặc gửi thông báo bên ngoài, yêu cầu approval và kiểm tra lại quyền/trạng thái ngay lúc thực thi. Không coi prompt/instructions là authorization.

```php
// Phác thảo: khai báo Tool theo contract của package đang cài.
// Trong handle(): validate arguments, authorize actor + tenant,
// kiểm tra trạng thái hiện tại, rồi gọi domain service idempotent.
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Laravel AI SDK hỗ trợ tool approval và dispatch các event liên quan. Sub-agent có thể được dùng như tool, nhưng tool cần approval nên đặt ở agent top-level: sub-agent hiện không truyền pending approval lên parent theo cùng semantics. Khi tool ném exception, agent có thể tiếp tục và model nhận lỗi làm tool result; không đưa thông tin nhạy cảm trong exception message.

## Conversation, lịch sử và queued agent

#### `continue($id, as: $user)`

```php
$conversation = Agent::continue($conversationId, as: $user);

// Output: history được khôi phục trong participant scope đã chỉ định.
```

**Bản chất.** Package có conversation persistence khi publish migration; trước khi tải lịch sử, luôn ràng buộc conversation với user/tenant hiện tại. Giới hạn số message, redact dữ liệu nhạy cảm, đặt retention/deletion policy, và tránh gửi toàn bộ lịch sử không cần thiết.

**Khi dùng.** Authorize conversation theo user/tenant trước khi gọi, giới hạn history/token và redact dữ liệu. Không nhận ID từ client rồi tiếp tục vô điều kiện.

> [!NOTE]
> Oracle là conversation chỉ được load khi `$user` sở hữu đúng tenant; history vượt budget hoặc ID ngoài scope phải bị từ chối.

#### `provider()`

```php
$agent = Agent::make()
    ->provider('openai')
    ->model('gpt-4.1-mini');

// Output: provider/model được resolve tại execution time, không serialize SDK client vào job.
```

**Bản chất.** Package có conversation persistence khi publish migration; trước khi tải lịch sử, luôn ràng buộc conversation với user/tenant hiện tại. Giới hạn số message, redact dữ liệu nhạy cảm, đặt retention/deletion policy, và tránh gửi toàn bộ lịch sử không cần thiết.

**Khi dùng.** Dùng để cấu hình capability, timeout, token budget và failover rõ ràng. Ghi telemetry provider/model/cost; không để model tự quyết định secret hoặc tenant scope.

> [!NOTE]
> Oracle là provider/model được resolve ở execution time với timeout và token budget rõ; không serialize client credential vào job.

Package có conversation persistence khi publish migration; trước khi tải lịch sử, luôn ràng buộc conversation với user/tenant hiện tại. Giới hạn số message, redact dữ liệu nhạy cảm, đặt retention/deletion policy, và tránh gửi toàn bộ lịch sử không cần thiết.

Nếu tool có sẵn từ một MCP server, package `laravel/mcp` cung cấp client để discover/call tool rồi expose vào agent; xem bài [Laravel MCP](laravel-mcp.md) cho auth, client lifecycle, resources/prompts và kiểm soát SSRF.

Không nhận conversation ID từ client rồi tiếp tục vô điều kiện. Trước `continue($id, as: $user)`, kiểm tra conversation thuộc participant hiện tại bằng store contract `VerifiesConversationOwnership` (database store mặc định có `conversationBelongsTo`). Conversation được scope theo agent và participant; vẫn cần authorization theo quyền nghiệp vụ/tenant của ứng dụng. Giới hạn lịch sử/context trước khi gửi để kiểm soát token và dữ liệu.

Queued agent cần tái tạo provider trong method `provider()` nếu credential cấu hình theo user; không serialize secret hoặc SDK client trong job. Job phải idempotent và có trạng thái pending/running/failed để retry không tạo tác dụng phụ trùng.

## Streaming, queue và vận hành

#### `stream()`

```php
$stream = Agent::make()->stream('Summarize this invoice', as: $user);

foreach ($stream as $chunk) {
    echo $chunk->text;
}

// Output: client nhận partial output; disconnect có thể để generation dang dở.
```

**Bản chất.** `stream()` phát partial model output trong khi generation đang chạy. Đây không phải atomic response; output trước khi lỗi có thể đã tới client và cần UI reconcile.

**Khi dùng.** Dùng cho UX tương tác; đặt timeout, backpressure và cleanup khi client disconnect. Không đưa tool side effect vào stream mà thiếu idempotency/approval.

> [!NOTE]
> Oracle là partial output có thể đã gửi trước disconnect/error; client phải xử lý incomplete turn và backpressure.

#### `queue()`

```php
$job = GenerateAnswer::dispatch($conversationId)->onQueue('ai');

return response()->json(['job_id' => $job->job?->getJobId()]);

// Output: caller nhận job/status reference; generation chạy bất đồng bộ.
```

**Bản chất.** Queue hóa generation tách latency/provider failure khỏi HTTP request. Nó đổi response contract thành trạng thái pending/running/completed/failed; không trả answer ngay.

**Khi dùng.** Dùng cho tác vụ dài hoặc cần retry. Persist job/conversation status, authorize polling endpoint và dùng idempotency key để retry không tạo duplicate tool side effect.

> [!NOTE]
> Oracle là caller nhận status/job reference thay vì answer sync; retry phải dùng idempotency key và polling authorization.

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
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Failover chỉ chạy với `FailoverableException` như rate limit, provider overloaded/unavailable hoặc thiếu credits; lỗi request/validation thông thường không tự fallback. Provider dự phòng có thể khác model, chính sách lưu dữ liệu, vùng xử lý và giá. Không retry mù thao tác có side effect; tách quyết định model khỏi lệnh thực thi domain.

## Embeddings, vector search và cache

```php
use Laravel\Ai\Embeddings;

$vectors = Embeddings::for($documents)->generate();
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

Vector search cần embedding model/dimension nhất quán giữa ingest và query, vector column/index phù hợp driver, cùng kế hoạch re-embedding khi đổi model. Laravel 13 hỗ trợ truy vấn vector trên PostgreSQL + `pgvector` và MariaDB 11.7+; docs có `Schema::ensureVectorExtensionExists()` và vector index HNSW/cosine. Cast `AsVector` nằm ở Eloquent core; xem [bài casts](../01-eloquent-database/eloquent-casts-scopes-and-hooks.md). Kiểm tra metric, index, filter tenant và query plan. Không xem similarity score là authorization hoặc bằng chứng đủ để truy cập record.

Cache embeddings có thể giảm chi phí nhưng cần key theo provider/model/dimensions/normalization và policy dữ liệu. Thay model hoặc preprocessing có thể làm cache/vector corpus không tương thích.

## Classification, reranking và media

#### `Classification::of(...)->questions(...)->classify()`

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
// Output: đối chiếu với contract và output được mô tả trong section này.
```

**Bản chất.** `Classification::of(...)->questions(...)->classify()` trả câu trả lời typed kèm probability/score; hữu ích cho routing/moderation có ngưỡng. Classification experimental không biến probability thành sự thật hoặc authorization.

**Khi dùng.** Dùng khi cần output typed để route/moderate sau đó; validate schema và đặt threshold domain trước khi biến kết quả thành workflow hoặc notification.

> [!NOTE]
> Oracle là output đúng schema và threshold; probability không phải sự thật tuyệt đối hay authorization decision.

#### `Collection::rerank(...)`

```php
$candidates = $retriever->search($query, limit: 50);
$ranked = $candidates->rerank($query, limit: 8);
// Output: candidates được sắp xếp lại theo relevance score; tenant filter vẫn phải chạy trước.
```

**Bản chất.** `Collection::rerank()` gọi model reranker trên tập candidates đã retrieval để đổi thứ tự theo relevance. Nó không tự search toàn corpus, filter authorization hoặc bảo đảm score tuyệt đối.

**Khi dùng.** Dùng sau retrieval để cải thiện top-k với candidate set bounded. Lọc tenant/permission trước, giới hạn candidate count và đo provider latency/cost.

> [!NOTE]
> Oracle là thứ tự candidate thay đổi theo score nhưng tenant/authorization filter đã chạy trước rerank.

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
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
```

`allow()` giới hạn domain, không chứng minh nội dung trang đáng tin hay an toàn. Xem kết quả web/file như input không tin cậy; chống prompt injection, không để model tự quyết định truy cập tenant hoặc thực thi side effect. Với `FileSearch`, scope store và metadata filter theo tenant trước khi expose; không giả định metadata filter thay được ACL ở tầng ứng dụng. `CodeExecution` chạy trong sandbox provider, nhưng dữ liệu/file đưa vào vẫn có thể rời hệ thống của bạn; chỉ bật khi chấp nhận data residency và policy của provider.

Với agent có nhiều tool, `ToolSearch` có thể defer một nhóm tool để provider chỉ nạp định nghĩa khi cần, giảm token và nhiễu lựa chọn. Laravel docs hiện liệt kê hỗ trợ OpenAI, Azure và Anthropic; đây là provider capability, không phải mọi backend đều hỗ trợ. SDK ném exception nếu provider không hỗ trợ, vì vậy cần kiểm tra provider khi đổi model/failover. Tool vẫn phải tự authorize và validate như tool thông thường. `FileStorage::readOnly($disk)` là lựa chọn least privilege khi agent chỉ cần đọc; `FileStorage::all($disk)` còn có thể tạo/sửa/xóa/di chuyển file, nên chỉ expose qua disk sandbox và allowlist tool. MCP tools cũng cần package MCP, credentials giới hạn quyền và kiểm soát dữ liệu gửi sang server.

Khi dùng `#[UseCheapestModel]` hoặc `#[UseSmartestModel]`, package có thể chọn model khác sau lần nâng cấp SDK/provider; hành vi, tham số và chi phí có thể đổi. Dùng model tường minh qua `#[Model(...)]` khi cần output và ngân sách ổn định, đồng thời ghi nhận provider/model thực tế trong telemetry.

## Khôi phục conversation bị gián đoạn

#### `MessageStatus::Failed`

```php
$message->status = MessageStatus::Failed;
$message->save();

// Output: turn lỗi được lưu; completed tool steps vẫn giữ để reconciliation.
```

**Bản chất.** Store đánh dấu turn lỗi là `MessageStatus::Failed` nhưng vẫn giữ các bước đã hoàn tất. Tool call không có result được gửi lại như interrupted khi tiếp tục vì SDK không thể biết tool đã chạy trước khi process/provider lỗi hay chưa.

**Khi dùng.** Dùng để biểu diễn terminal failure, không tự retry. Trước khi retry tool side effect, kiểm tra idempotency key/provider state hoặc chuyển sang manual reconciliation.

> [!NOTE]
> Oracle là turn failed giữ completed steps; retry interrupted tool phải kiểm tra provider state trước side effect.

Store đánh dấu turn lỗi là `MessageStatus::Failed` nhưng vẫn giữ các bước đã hoàn tất. Tool call không có result được gửi lại như interrupted khi tiếp tục vì SDK không thể biết tool đã chạy trước khi process/provider lỗi hay chưa. Với tác vụ có side effect, đừng retry mù: dùng idempotency key, truy vấn trạng thái domain/reconcile trước khi chạy lại, hoặc yêu cầu người vận hành xử lý trạng thái không xác định. UI có thể đọc `$message->status`, `$message->providerToolCalls()` và `$message->toolResults()` để trình bày trạng thái, nhưng quyết định retry phải thuộc orchestration/domain layer.

## Kiểm thử mà không gọi provider thật

AI SDK cung cấp fakes cho agent và các tác vụ như embeddings; dùng assertion trên prompt/tool/output để test orchestration, đồng thời có một contract/smoke check riêng cho credential, rate limit, model availability và provider behavior ở môi trường kiểm soát.

```php
TicketTriage::fake([
    ['category' => 'billing', 'priority' => 2, 'summary' => 'Không nhận được hóa đơn'],
]);

$response = (new TicketTriage)->prompt('Khách báo không nhận được hóa đơn.');

TicketTriage::assertPrompted(fn (\Laravel\Ai\Prompts\AgentPrompt $prompt) => $prompt->contains('hóa đơn'));
// Output: sample thực thi trong application boundary của bài; side effect/return value phải được assert ở boundary tương ứng.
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

## Ví dụ trọng tâm

API này minh họa provider tool boundary, structured output and recovery.

```php
$response = $agent->prompt('Summarize this ticket');
// Output: response có structured/content contract theo provider; tool call cần approval boundary.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `stream()` | Interactive response cần partial output | Disconnect/partial failure phải reconcile; không durable |
| `queue()` | Generation dài cần retry/status | Caller nhận job state; worker/provider cost cần idempotency |
| Tool call | Model đề xuất action hẹp | App vẫn validate/authorize/approve; prompt không phải permission |

## Lưu ý khi sử dụng

> [!WARNING]
> Structured output giúp parse ổn định; tool/MCP/file access cần authorization và budget riêng.

## Tham khảo

- [Laravel AI SDK 13.x](https://laravel.com/docs/13.x/ai-sdk)
- [Laravel 13 release notes](https://laravel.com/docs/13.x/releases)
- [Laravel AI SDK v1](https://laravel.com/blog/introducing-laravel-ai-sdk-v1)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
