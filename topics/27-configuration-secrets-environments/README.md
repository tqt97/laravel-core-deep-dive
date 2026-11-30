# Configuration, secrets và environment lifecycle

## Config không phải runtime state

`.env` là input để build configuration; `config:cache` biến config thành artifact được load nhanh. Sau khi cache, đọc `env()` ngoài config files có thể trả behavior khác kỳ vọng. Config của worker/Octane có lifecycle dài hơn một request.

## Secret lifecycle

Secret cần source of truth, rotation overlap, redaction, access scope và rollback plan. `APP_KEY`, encryption keys, OAuth keys, webhook secret và DB credential có impact khác nhau; xoay key không phải thao tác “đổi một dòng env” vô hại.

## Release invariant

- Request, worker, scheduler và command phải đọc cùng version config tương thích.
- Secret mới phải tồn tại trước code mới, secret cũ chỉ xóa sau khi old worker drain.
- Cache/config artifact không được chứa secret ngoài mục đích cần thiết.
- Health/readiness phải phát hiện config thiếu mà không log giá trị secret.

## Bài tập

Diễn tập thêm secret mới, `config:cache`, rolling worker restart và rollback code. Kiểm tra [configuration API](../../api-catalog/20-configuration-secrets/config-cache-and-secret-lifecycle.md) và [config deploy example](../../examples/config-cache-deploy/README.md).

## Câu hỏi trung tâm

Topic này giải thích release configuration and reload lifecycle. Hãy xác định state owner, framework seam và side effect order; facade hoặc method name không tự trở thành invariant.

## Phản ví dụ cần giải quyết

Dựng flow trong đó a long-lived worker keeps the old cached value after release rotation. Phân tích symptom, containment và invariant sau lỗi; tách phần framework bảo đảm khỏi phần application, database hoặc protocol phải bảo đảm.

## Bằng chứng cần thu thập

Với 27 configuration secrets environments, evidence cần tạo là the state transition and correlation evidence for 27 configuration secrets environments. Bài chỉ hoàn tất khi evidence đó bác bỏ được ít nhất một giả định sai về topic.
