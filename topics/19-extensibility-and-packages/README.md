# Extensibility và package seams

## Khi nào cần seam?

Một interface đáng tạo khi có ít nhất hai implementation, hoặc khi seam cho phép test/triển khai thay đổi mà không lan qua nhiều caller. Nếu chỉ có một wrapper chuyển tiếp, abstraction đó thường là shallow module.

## Các seam Laravel thường dùng

- Container contract và contextual binding cho composition root.
- Service provider cho registration/bootstrap, không nhồi business workflow vào `boot()`.
- Macro/mixin cho behavior dùng chung có ownership rõ; tránh monkey patch khó trace.
- Package config/routes/migrations publishing cho adapter phân phối độc lập.
- Testbench/contract test để chứng minh package interface trên app skeleton.

## Compatibility contract

Package phải nói rõ Laravel/PHP support range, config precedence, publish behavior, route names, migration ownership, cache/config optimization và upgrade path. “Provider được auto-discover” không có nghĩa mọi app đã cấu hình đúng.

## Bài tập

Tạo một package nhỏ có contract, provider, config publish, command, migration và Testbench. Viết một adapter thật và một fake; xem [package API](../../api-catalog/13-frontend-and-extensibility/package-macros-contracts-and-prompts.md) và [package example](../../examples/package-testbench/README.md).
