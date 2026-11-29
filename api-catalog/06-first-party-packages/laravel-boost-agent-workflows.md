# Laravel Boost: guidelines, skills, MCP và an toàn cho agent

> Boost là package hỗ trợ agent phát triển trên Laravel; thường cài như dev dependency và expose MCP tools/documentation theo project. Đây không phải package runtime cho production request. Kiểm tra tài liệu đúng phiên bản Boost/agent client và review quyền của mọi tool trước khi kết nối project có dữ liệu thật.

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
```

`boost:install` phát sinh guideline/skill/MCP config phù hợp với agent và package được chọn. Trước khi commit generated files, xác định file nào nên chia sẻ cho team, file nào chứa local configuration hoặc tự sinh và cần ignore. Khi update package/guidelines:

```shell
php artisan boost:update
php artisan boost:update --no-discover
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
```

- Tách đọc schema/log khỏi sửa dữ liệu; dùng DB snapshot/sanitized fixtures khi có thể.
- Commit project rules/guidelines có chủ đích; không commit user-specific MCP credentials.
- Kiểm tra generated files sau `boost:update`; không coi output generator là source of truth không cần review.
- Dùng `boost:update --no-discover` trong automation non-interactive khi chỉ muốn refresh resource đã chọn.
- Track version docs/tooling và agent client trong repo onboarding để team tái lập môi trường.

## Nguồn chính thức

- [Laravel Boost](https://laravel.com/docs/13.x/boost)
- [Laravel MCP](https://laravel.com/docs/13.x/mcp)
- [Laravel AI SDK](https://laravel.com/docs/13.x/ai-sdk)
