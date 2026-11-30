# Example: upgrade compatibility matrix

## Mục tiêu

Diễn tập upgrade framework/package trong app có HTTP request, old queue payload, config/route cache, migration và frontend asset.

## Quy trình

1. Ghi baseline versions, routes, config keys, worker payload và smoke tests.
2. Chạy dependency update trên branch, diff deprecations/config skeleton.
3. Test old/new request và worker cùng schema trong rolling window.
4. Build cache/artifact, chạy health/auth/queue/scheduler/browser smoke.
5. Ghi rollback trigger, failed job handling và cleanup compatibility sau khi drain.

Composer success không phải runtime proof; package/provider/database/browser cần evidence theo môi trường thật.
