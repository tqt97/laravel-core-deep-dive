# Example: Laravel package với provider và Testbench

## Mục tiêu

Tạo package nhỏ có contract, adapter, service provider, config publish, command và migration. Test package trên application harness thay vì chỉ test class thuần PHP.

## Interface tối thiểu

- contract `ReportExporter`;
- adapter `CsvReportExporter`;
- config `report.exporter` cho implementation mặc định;
- provider register contract và boot command/migration;
- command `report:export --dry-run` với exit code rõ.

## Checklist kiểm chứng

1. App test override implementation bằng fake.
2. Config publish không ghi đè config app ngoài ý muốn.
3. Package discovery và đăng ký provider tường minh cho kết quả tương đương.
4. Migration chỉ được publish/chạy theo ownership đã định nghĩa.
5. `config:cache` và `route:cache` không làm mất closure/secret/config runtime.

Testbench/fake chứng minh package seam; không chứng minh mọi phiên bản Laravel hoặc deployment target tương thích.
