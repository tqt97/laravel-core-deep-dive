# Laravel Boost: guidelines, skills, MCP và an toàn cho agent

> [!NOTE]
> Laravel 13.44.1 · Đối chiếu ngày 29-11-2026. Ví dụ trong bài chưa chạy trong ứng dụng của repo.

> [!IMPORTANT]
> Kiểm tra PHP, composer.lock, driver và package version trước khi áp dụng.

## Mục lục

- [Bảng tổng quan API](#bang-tong-quan-api)
- [Boost gồm những lớp nào?](#boost-gom-nhung-lop-nao)
- [Cài đặt, bootstrap và update](#cai-at-bootstrap-va-update)
- [MCP tools và permission boundary](#mcp-tools-va-permission-boundary)
- [Guidelines, skills và project rules](#guidelines-skills-va-project-rules)
- [Version-aware documentation và hallucination control](#version-aware-documentation-va-hallucination-control)
- [Workflow an toàn để dùng Boost trong team](#workflow-an-toan-e-dung-boost-trong-team)
- [Ví dụ trọng tâm](#vi-du-trong-tam)
- [So sánh API gần nghĩa](#so-sanh-api-gan-nghia)
- [Lưu ý khi sử dụng](#luu-y-khi-su-dung)
- [Tham khảo](#tham-khao)

## Bảng tổng quan API

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `boost:install` | Cài/generate Boost project assets | Review generated files trước commit |
| `boost:validate` | Kiểm tra Boost configuration/guidelines | Không thay PHP/test/static analysis |
| Guidelines | Định nghĩa context/rules cho agent | Không chứa secret hoặc policy mâu thuẫn |
| Agent tools/workflows | Cho agent thao tác repo | Cần allowlist capability, audit và approval boundary |

#### `boost:install`

```php
// php artisan boost:install
// Output: Boost tạo guideline/tool resources trong project; generated diff cần được review trước khi commit.
```

**Bản chất.** Sinh guidelines/tools theo project; phải review file generated trước commit.

**Khi dùng.** Dùng khi khởi tạo Boost trong repo mới; review danh sách file được tạo, loại local-only config và không commit credential/tool permission ngoài policy.

> [!WARNING]
> Khi kiểm tra, generated files đúng allowlist và không ghi đè local customization; chạy install trong branch riêng để diff trước khi commit.

#### `boost:validate`

```shell
php artisan boost:validate
# Output: configuration/guideline/tool contract được kiểm tra; lỗi trả exit code khác 0 để CI chặn.
```

**Bản chất.** `boost:validate` kiểm tra Boost assets/configuration theo package contract; nó không thay PHPStan, test suite, security scan hoặc review permission của MCP tool.

**Khi dùng.** Dùng sau install/update và trong CI trước khi agent thao tác repo. Kết hợp diff review để kiểm tra nội dung rule, không chỉ exit code.

> [!NOTE]
> Khi kiểm tra, validation fail khi guideline/schema/tool config hỏng và không thực thi write operation; passing validation không chứng minh rule an toàn với mọi prompt/agent.

#### `boost:update`

```php
// php artisan boost:update --no-discover
// Output: `--no-discover` chỉ refresh resources hiện có, không tự thêm guidance từ package mới.
```

**Bản chất.** Cập nhật tài nguyên đã chọn; --no-discover tránh tự thêm package guidance ngoài ý muốn.

**Khi dùng.** Dùng khi package/guideline thay đổi và muốn đồng bộ tài nguyên đã chọn. `--no-discover` phù hợp khi muốn update có phạm vi cố định, không tự quét thêm package.

> [!WARNING]
> Khi kiểm tra, diff chỉ chứa file/version đã dự kiến; update có thể thay đổi instruction agent nên phải review như code, không chạy mù trong CI production.

#### `boost:mcp`

```php
// php artisan boost:mcp
// Output: MCP capability được đăng ký theo workspace/client config; quyền tool vẫn cần allowlist và approval.
```

**Bản chất.** Đăng ký capability MCP; quyền đọc code/schema/log phải giới hạn theo workspace và process.

**Khi dùng.** Dùng để khởi động MCP capability phục vụ agent development với workspace đã allowlist. Tách local tool khỏi endpoint production và giới hạn read/write/execute capability.

> [!WARNING]
> Khi kiểm tra, MCP server không đọc secret/tenant data ngoài scope và mọi tool write có approval/audit; discovery không phải authorization.

#### `boost:record-rule`

```php
// php artisan boost:record-rule
// Output: rule được ghi vào project workflow/index; wording và phạm vi rule trở thành artifact cần review.
```

**Bản chất.** Ghi rule vào project workflow; rule mới ảnh hưởng agent nên cần review như code/config.

**Khi dùng.** Dùng để ghi project rule có tính ổn định vào workflow chung, sau khi team đã thống nhất wording và phạm vi. Rule nên nói rõ trigger, evidence và giới hạn.

> [!NOTE]
> Khi kiểm tra, rule mới được version-control, không mâu thuẫn AGENTS/policy và không biến preference thành quyền thực thi.

## Boost gồm những lớp nào?

| Thành phần | Vai trò | Ranh giới cần nhớ |
| --- | --- | --- |
| AI guidelines | Quy ước nền theo Laravel/package được phát hiện | Hướng dẫn model, không phải enforcement của PHP/runtime |
| Agent skills | Hướng dẫn theo nhiệm vụ, nạp khi cần | Skill có thể gợi ý command/file access; review theo quyền agent |
| Documentation API | Tìm docs version-aware theo package trong project | Nguồn trả lời cần kiểm tra với `composer.lock`/tài liệu package |
| MCP server/tools | Đọc thông tin app/schema/log/browser và chạy một số thao tác | Có thể chạm dữ liệu nhạy cảm hoặc thực thi code; treat như privileged dev tooling |
| Project rules | Quy ước cụ thể của repo cho coding agent | Phải lưu/commit và được index/discover đúng cách |

Không đánh đồng Boost với Laravel AI SDK (ứng dụng gọi model), MCP package (xây server/client cho sản phẩm), hay Codex/IDE agent. Boost cung cấp context/tooling để agent làm việc trên ứng dụng Laravel hiện có.

## Cài đặt, bootstrap và update

```shell
composer require laravel/boost --dev
php artisan boost:install
# Output: package được cài ở dev-only và `boost:install` tạo guideline/tool resources; cần review generated diff trước commit.
```

`boost:install` phát sinh guideline/skill/MCP config phù hợp với agent và package được chọn. Trước khi commit generated files, xác định file nào nên chia sẻ cho team, file nào chứa local configuration hoặc tự sinh và cần ignore. Khi update package/guidelines:

```shell
php artisan boost:update
php artisan boost:update --no-discover
# Output: `boost:update` refresh discovery/guideline state; `--no-discover` không tự quét thêm package mới.
```

`boost:update` có thể phát hiện package mới và đưa ra prompt để publish thêm hướng dẫn; `--no-discover` chỉ cập nhật tài nguyên hiện có. Có thể nối update vào Composer `post-update-cmd`, nhưng chỉ làm khi muốn dependency update tự sửa generated resources trong working tree và pipeline xử lý diff đó có chủ đích.

## MCP tools và permission boundary

Boost MCP có thể cung cấp app/package info, browser logs, database connections/schema/query, logs/errors, URL resolution, doc search và rule recording. Quyền thực tế phụ thuộc bản Boost, client, môi trường Laravel và config; inventory tools trước khi bật. MCP client có thể thực thi thao tác dưới quyền process đang chạy, nên:

- Chỉ đăng ký server cho workspace/project tin cậy; dùng stdio và quyền user/dev container tối thiểu.
- Không trỏ tooling vào production database hoặc production logs; dùng local/sanitized/staging dataset.
- Database query/Tinker/code execution tools cần cùng mức thận trọng như terminal/IDE execution; MCP capability không phải read-only chỉ vì giao diện gọi là “tool”.
- Không đưa credentials, customer data, session cookies hoặc raw secrets vào prompt, logs hay tool output.
- Rà agent permission/approval settings, filesystem scope, shell access, network egress và tool-call logging theo client.

Boost MCP server có thể được đăng ký thủ công qua `php artisan boost:mcp`, nhưng args/config chính xác phụ thuộc agent client. Chỉ bật client-side auto-approval cho thao tác thật sự an toàn và hẹp.

## Guidelines, skills và project rules

Guidelines được nạp nền để agent biết conventions; skills là hướng dẫn chuyên biệt được gọi theo tác vụ. Dùng chúng để giảm lặp lại hướng dẫn, nhưng CI/linter/static analysis/test mới là nơi enforce invariant có thể kiểm chứng. Đừng ghi secret, policy access key hoặc instruction yêu cầu vượt quyền vào guideline.

Boost hỗ trợ project rules trong `.ai/rules`; rule nên ngắn, cụ thể và giới hạn theo glob/path. `boost:record-rule` giúp thêm rule và cập nhật index để agent tìm được; tạo file rule tùy ý ngoài workflow có thể khiến rule không xuất hiện trong index. Review nội dung generated rule trước commit vì nó định hình hành vi của mọi agent trong repo.

Custom guidelines có thể đặt trong `.ai/guidelines/`; package maintainers có thể phát guideline/skill dưới `resources/boost/...` để Boost phát hiện khi cài. Dùng policy layering rõ: core conventions → package/project guideline → task skill; tránh mâu thuẫn giữa files, `AGENTS.md`, CLAUDE config và CI.

## Version-aware documentation và hallucination control

Documentation API tìm nội dung theo packages/versions trong ứng dụng; đây hữu ích hơn câu trả lời dựa trên kiến thức model cũ, nhưng không bảo đảm mọi kết quả là đúng patch hoặc runtime đang chạy. Khi API quan trọng:

1. Đọc version chính xác trong `composer.lock` và PHP platform.
2. Hỏi docs về feature cụ thể, package + major version cụ thể.
3. Kiểm tra signature/behavior trong official docs/source tag và changelog.
4. Tạo test hoặc reproduce trên app local trước khi merge.
5. Tránh dùng `master`/rolling docs làm bằng chứng cho deployed version.

Không cho agent lấy package docs tùy tiện từ internet rồi tự chạy Composer update hoặc ghi file production mà không review diff.

## Workflow an toàn để dùng Boost trong team

```text
Đọc repo rules → inspect versions/schema → tìm docs đúng version
       → đề xuất thay đổi nhỏ → review tool actions/diff
       → chạy Pint/static checks/tests trong sandbox → human review/merge
<!-- Output: workflow kết thúc ở diff/test review; không có tool write hoặc merge nào được coi là tự động thành công. -->
```

- Tách đọc schema/log khỏi sửa dữ liệu; dùng DB snapshot/sanitized fixtures khi có thể.
- Commit project rules/guidelines có chủ đích; không commit user-specific MCP credentials.
- Kiểm tra generated files sau `boost:update`; không coi output generator là source of truth không cần review.
- Dùng `boost:update --no-discover` trong automation non-interactive khi chỉ muốn refresh resource đã chọn.
- Track version docs/tooling và agent client trong repo onboarding để team tái lập môi trường.

## Ví dụ trọng tâm

API này minh họa agent access to project rules, documentation and tools.

```php
// Ví dụ minh họa quy trình CLI, chưa chạy trong repo:
// php artisan boost:install
// Output: guidelines/tools được đăng ký theo project policy.
```

## So sánh API gần nghĩa

| API | Khi dùng | Khác biệt cần nhớ |
| --- | --- | --- |
| `boost:install` | Bootstrap project assets | Tạo file/config cần diff trước commit |
| `boost:update` | Đồng bộ guidance đã chọn | Có thể thay đổi agent behavior; `--no-discover` giới hạn phạm vi |
| MCP tool | Agent cần capability đọc/thao tác | Privileged boundary, cần allowlist/approval/audit |

## Lưu ý khi sử dụng

> [!WARNING]
> Boost cung cấp context cho agent; phải kiểm soát quyền đọc code, secrets và tài liệu version-aware.

## Tham khảo

- [Laravel Boost](https://laravel.com/docs/13.x/boost)
- [Laravel MCP](https://laravel.com/docs/13.x/mcp)
- [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk)

- [Tài liệu Laravel 13 — laravel](https://laravel.com/docs/13.x)
- [Quy ước nguồn và version của repo](../../docs/REFERENCES.md)
