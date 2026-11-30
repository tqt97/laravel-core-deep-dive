# Security threat modeling và abuse control

## Security là hệ thống control

Auth, policy, validation, CSRF/CORS, rate limit, secret, logging, storage và dependency update tạo thành nhiều lớp. Một control đúng ở endpoint không bảo vệ route/export/job/download khác nếu chúng có query path riêng.

## Threat model tối thiểu

Xác định asset, actor, trust boundary, abuse budget, impact và recovery. IDOR, replay, SSRF, upload abuse, resource exhaustion, credential stuffing, log leakage và cross-tenant access cần fixture/negative test riêng.

## Operational security

Alert phải đủ để phát hiện abuse nhưng không log secret/PII. Security fix cần patch/version, rollout, rollback và incident evidence; không tuyên bố “secure” chỉ từ middleware hoặc static scan.

## Bài tập

Lập threat model cho endpoint export + webhook + upload, viết abuse matrix theo actor/IP/tenant và chạy [abuse-control example](../../examples/abuse-control/README.md).
