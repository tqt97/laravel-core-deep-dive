# 16 · External resilience

| Bài viết | Trọng tâm |
| --- | --- |
| [HTTP resilience: timeout, retry và circuit budget](http-resilience-timeouts-retries.md) | deadline, transient classification, backoff/jitter, bulkhead và ambiguous result |
| [Webhook signatures, replay và reconciliation](webhook-signatures-replay-and-reconciliation.md) | raw bytes, timestamp, inbox, idempotency, ACK và recovery |

Đây là integration protocol; không đặt retry/HTTP I/O trong transaction DB rồi giả định atomicity xuyên hệ thống.
