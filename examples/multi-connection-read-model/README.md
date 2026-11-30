# Example: multiple connections và read model

## Mục tiêu

Đọc report từ connection riêng/replica, ghi canonical order trên primary và quan sát read-after-write, replica lag, connection failure cùng query plan.

## Quy trình

1. Ghi order trên primary trong transaction.
2. Đọc ngay từ reporting connection và ghi lại khả năng stale/missing.
3. Thêm write-PDO/sticky policy theo request khi contract cần read-after-write.
4. Tạo projection/read model async nếu report không cần fresh tức thời.
5. Mô phỏng reporting DB lỗi và kiểm tra fallback/503/alert, không đọc nhầm primary vô hạn.

SQLite đơn process không chứng minh replica lag hoặc cross-database atomicity; cần topology database thật để kết luận.
