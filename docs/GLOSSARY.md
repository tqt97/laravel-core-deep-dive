# Thuật ngữ

| Thuật ngữ | Diễn giải ngắn |
| --- | --- |
| Bootstrap | Khởi tạo ứng dụng và các thành phần cần thiết để xử lý request. |
| Container | Bộ phân giải dependency và quản lý cách tạo object. |
| Service Provider | Điểm đăng ký binding và cấu hình dịch vụ của ứng dụng/framework. |
| Mass assignment | Gán nhiều thuộc tính từ mảng; cần kiểm soát `$fillable`/`$guarded`. |
| Atomicity | Các thay đổi trong một transaction cùng thành công hoặc cùng rollback. |
| Idempotency | Lặp lại cùng yêu cầu không tạo thêm tác dụng ngoài ý muốn. |
| Race condition | Kết quả phụ thuộc vào thứ tự/thời điểm các thao tác đồng thời. |
| Adapter | Chuyển một interface sang interface khác để tích hợp/thay implementation. |
| Pipeline | Chuỗi bước biến đổi hoặc xử lý một giá trị/request. |
| Eager loading | Tải quan hệ theo nhóm cùng truy vấn chính để tránh query ngầm lặp lại. |
| N+1 query | Một truy vấn lấy danh sách cộng thêm một truy vấn cho từng phần tử khi đọc relation. |
| Lost update | Ghi đè thay đổi mới bởi giá trị cũ do hai luồng đọc-sửa-ghi đồng thời. |
| Pessimistic lock | Khóa hàng khi transaction đọc/sửa để tuần tự hóa các thao tác cạnh tranh. |
| Optimistic concurrency | Phát hiện xung đột bằng version/điều kiện update thay vì giữ lock khi đọc. |
| Deadlock | Hai hay nhiều transaction chờ khóa lẫn nhau; database chọn một transaction để hủy. |
| Outbox | Ghi sự kiện cần publish cùng transaction DB, rồi worker gửi ra broker sau đó. |
| Isolation level | Quy tắc database quyết định dữ liệu nào transaction đồng thời có thể quan sát. |
| Authentication | Xác minh danh tính của người dùng/client gửi request. |
| Authorization | Quyết định một principal được phép thực hiện hành động nào trên resource nào. |
| Guard | Cơ chế xác thực request cụ thể, ví dụ session hoặc token. |
| Idempotent handler | Handler chạy lặp cùng định danh mà không tạo thêm tác dụng ngoài dự kiến. |
| At-least-once delivery | Hệ thống giao ít nhất một lần; consumer cần chịu được nhận/xử lý lặp. |
| Queue visibility timeout | Thời gian job bị ẩn sau khi worker nhận; hết hạn có thể được giao lại. |
| SLO | Mục tiêu đo lường chất lượng dịch vụ theo góc nhìn người dùng. |
| Correlation ID | Mã nối log/trace giữa request, job và dịch vụ trong cùng một luồng. |
| Composition root | Vị trí tập trung wiring concrete implementations và dependencies của ứng dụng. |
| Strategy | Hợp đồng cho một họ thuật toán có thể thay thế theo context/configuration. |
| Pipe / passable | Một bước của Pipeline và object/giá trị được truyền lần lượt qua các bước đó. |
| Service locator | Cách lấy dependency bằng tra cứu runtime từ registry/container thay vì khai báo tường minh trong constructor. |
| PSR-4 autoload | Quy ước ánh xạ namespace prefix tới thư mục để Composer nạp class theo tên. |
| Reflection | API PHP đọc cấu trúc class/method/parameter/attribute lúc runtime. |
| PHP Attribute | Metadata khai báo gắn với class/method/property/parameter; chỉ có hiệu lực khi code đọc nó. |
| Closure | Callable object có thể giữ state từ scope ngoài bằng capture. |
| Generator | Hàm tạm dừng và phát giá trị tuần tự qua `yield`, hỗ trợ xử lý lazy. |
| Late static binding | Cơ chế `static` dùng concrete class tại runtime khi thừa kế/override static behavior. |
| Test boundary | Phạm vi hợp đồng mà một test kiểm tra, ví dụ HTTP response, database constraint hoặc provider adapter. |
| Test double | Đối tượng thay thế trong test như fake, stub, spy hoặc mock; mỗi loại có mức mô phỏng khác nhau. |
| Contract test | Test xác nhận adapter tuân theo giao kèo request/response của dependency hoặc provider. |
| Transactional outbox | Mẫu lưu business change và message intent trong cùng transaction DB, rồi publisher gửi message sau commit. |
| Inbox / processed-event table | Bảng ghi event đã xử lý với unique key để consumer bỏ qua lần giao lại. |
| Event ordering | Thứ tự consumer áp dụng event; thường cần sequence/version theo aggregate thay vì dựa vào timestamp. |
| Lease | Quyền xử lý tạm thời có hạn; hết hạn cho phép worker khác claim lại sau crash/treo. |
| Dead-letter queue | Nơi cô lập message lỗi quá số lần retry hoặc không thể tự xử lý để người vận hành điều tra. |
| Replay window | Khoảng thời gian chấp nhận timestamp/chữ ký của request; giới hạn replay nhưng không thay deduplication bền vững. |
| Webhook inbox | Bảng ghi event nhận từ provider với unique key để phân biệt event mới, lần gửi lại và payload xung đột. |
| Quarantine | Vùng lưu tạm riêng tư, chưa được tin cậy/cho tải xuống cho tới khi scan và policy xử lý hoàn tất. |
| Expand–backfill–contract | Chiến lược schema rollout nhiều release: thêm cấu trúc tương thích, copy/verify dữ liệu theo batch, rồi loại bỏ cấu trúc cũ sau khi code cũ đã drain. |
| Dual-write | Ghi đồng thời vào cấu trúc cũ và mới trong cửa sổ migration; cần giới hạn thời gian, thứ tự rollout và kế hoạch reconcile. |
| Stale-while-revalidate | Trả giá trị cache còn dùng được trong khoảng stale, đồng thời làm mới nền; cần định nghĩa độ cũ chấp nhận được và refresh behavior. |
| Replay response | Trả lại kết quả đã lưu cho cùng idempotency key/request; khác với chạy lại side effect nghiệp vụ. |
| Saga | Workflow nhiều transaction cục bộ với bước compensation khi một phần sau thất bại. |
| Compensation | Hành động nghiệp vụ bù trừ side effect đã commit; không phải rollback transaction đã kết thúc. |
| Canonical payload | Biểu diễn chuẩn hóa input trước khi hash/so sánh idempotency, tránh khác biệt do thứ tự hoặc format. |
| Property-based testing | Cách kiểm thử sinh nhiều input để kiểm tra invariant tổng quát thay vì chỉ vài ví dụ cố định. |
| Tenant | Phạm vi dữ liệu/cấu hình của một khách hàng hoặc workspace trong ứng dụng multi-tenant; không đồng nghĩa với user hay domain name. |
| Tenant isolation | Bảo đảm dữ liệu và side effect của một tenant không thể bị đọc/ghi bởi principal thuộc tenant khác. |
| Row-Level Security (RLS) | Cơ chế database lọc/giới hạn row theo policy; defense-in-depth phụ thuộc role, transaction context và database engine. |
| Topic | Bài học giải thích cơ chế, flow, invariant và trade-off của một năng lực Laravel; không phải bảng tra method. |
| API catalog | Module tra cứu semantics, input/output, exception, side effect và caveat của API cụ thể. |
| Example scenario | Bài thực hành dựng một tình huống có baseline, thay đổi, failure cases và bằng chứng quan sát được. |
| Seam | Vị trí có interface cho phép thay đổi implementation mà không phải sửa mọi caller; cần phân biệt với abstraction chỉ truyền tiếp. |
