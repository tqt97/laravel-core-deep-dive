# Filesystem, mail và notifications: delivery có trust boundary

## File không phải chỉ là path

Tên file, MIME client gửi, extension và nội dung thật là bốn tín hiệu khác nhau. File upload cần quarantine, server-generated name, size limit, content inspection và authorization khi download. Signed URL giới hạn quyền truy cập theo thời gian nhưng không tự thay policy nghiệp vụ.

## Mail và notification

Mail là một channel delivery; notification là policy định tuyến tới nhiều channel. Cả hai có thể queue và có thể thất bại sau khi transaction đã commit. Payload cần nhỏ, versioned và không chứa secret không cần thiết.

## Invariant quan trọng

- Metadata DB và object storage có cleanup/retry policy riêng.
- Chỉ file ở trạng thái approved mới được public/download.
- Notification không được dùng như nguồn sự thật cho trạng thái nghiệp vụ.
- Retry không gửi duplicate ngoài policy; provider response phải được quan sát.

## Bài tập

Vẽ state machine `pending → scanning → approved/rejected`, thêm job retry và authorization cho download. Sau đó đọc [filesystem API](../../api-catalog/09-storage-communication/filesystem-and-temporary-urls.md) và [secure upload example](../../examples/secure-file-uploads/README.md).
