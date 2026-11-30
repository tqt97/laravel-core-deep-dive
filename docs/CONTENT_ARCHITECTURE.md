# Kiến trúc nội dung

Repo này không phải danh sách API rời rạc. Nó là một hệ thống học gồm các module có interface khác nhau:

```text
roadmap  -> chọn thứ tự và năng lực cần đạt
topics   -> giải thích cơ chế, flow, invariant và trade-off
catalog  -> tra semantics, input/output, exception và version caveat
examples -> dựng scenario, chạy baseline, quan sát và kiểm chứng
docs     -> vocabulary, nguồn, phương pháp và quy tắc liên kết
```

## Quy tắc đặt nội dung

### Topics: model trước, method sau

Một topic phải trả lời “vì sao cơ chế tồn tại”, mô tả flow nhiều subsystem, chỉ ra invariant/failure mode và kết thúc bằng câu hỏi tự kiểm tra. Không đưa bảng method dài vào topic.

### API catalog: tra cứu có ngữ cảnh

Một bài catalog phải bắt đầu bằng object nhận lời gọi và quyết định cần đưa ra. Mỗi API quan trọng cần có semantics, return/exception, side effect, version/driver caveat và API gần nghĩa để so sánh. Snippet ngắn, không biến thành tutorial end-to-end.

### Examples: một scenario, một quan sát

Mỗi example nên có baseline → thay đổi → failure cases → evidence. Nếu một bài phải giải thích quá nhiều khái niệm không liên quan, tách thành hai bài và link qua topic/catalog.

## Tiêu chí một bài đạt chất lượng

- Có câu hỏi cụ thể và audience rõ.
- Có một flow hoặc decision table, không chỉ danh sách tính năng.
- Có ít nhất một failure mode và một điều không được suy luận từ demo.
- Nêu môi trường: PHP/Laravel, database, cache, queue, package.
- Link về nguồn chuẩn, không chép lại nguyên bài ở khu vực khác.
- Có bài tập hoặc kiểm tra giúp người đọc tự chứng minh đã hiểu.

## Cách mở rộng mà không làm repo loãng

Thêm topic khi xuất hiện một flow xuyên nhiều subsystem. Thêm catalog khi có một nhóm API cần tra độc lập. Thêm example khi có scenario có thể dựng và quan sát. Không thêm file chỉ để bao phủ tên tính năng; ưu tiên độ sâu và leverage cho người đọc.

Coverage hiện tại được theo dõi ở [coverage matrix](COVERAGE_MATRIX.md). Matrix cố ý ghi riêng “đã có nội dung” và “đã có runtime evidence”; hai trạng thái này không được gộp làm một.
