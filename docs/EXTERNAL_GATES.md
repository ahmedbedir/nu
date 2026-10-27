# External gates — not falsely marked complete

This document is part of the release packet. It separates code/contract preparation from
work that requires credentials, devices, external review or signed approval.

| Gate | Code prepared | Live evidence required | Current status | Owner |
|---|---|---|---|---|
| Flutter Android/iOS | `apps/mobile` source + OpenAPI/tokens/events | Flutter SDK, Android/iOS builds, real-device QA | **BLOCKED: SDK absent** | Engineering |
| SMS | `SmsSender`, Twilio adapter, delivery state | provider credentials, Egyptian sender approval, delivery receipts | **NOT LIVE VERIFIED** | Ops/Privacy |
| WhatsApp | contract reserved, notification model | WhatsApp Business account, approved template, DPA | **NOT LIVE VERIFIED** | Ops/Privacy |
| Push | `PushSender`, FCM adapter | FCM project/service account, Android/iOS receipt testing | **NOT LIVE VERIFIED** | Engineering |
| Payments | `PaymentGateway`, Paymob signature adapter, idempotent webhook | Paymob sandbox credentials, signed webhook captures, settlement reconciliation | **NOT LIVE VERIFIED** | Accounting/Engineering |
| Maps | `RoutingProvider`, OSRM-compatible adapter, fallback label | Egypt route sample benchmark, quota/cost/SLA comparison | **NOT LIVE VERIFIED** | Product/Engineering |
| Malware scanning | `MalwareScanner`, ClamAV adapter, quarantine semantics | ClamAV/managed scanner deployed, EICAR and oversized-file tests | **NOT LIVE VERIFIED** | Security |
| Redis/Reverb | staging compose, queue/cache config | host deployment, TLS/auth, reconnect and load test | **NOT LIVE VERIFIED** | DevOps |
| Pen test | security smoke script and policies | independent report + remediation verification | **NOT STARTED** | Security |
| Backup restore | `tools/backup-restore-drill.ps1` | successful restore on isolated production-like host | **NOT EXECUTED HERE** | DevOps |
| Legal | feature flags and `LEGAL_PENDING.md` | signed entity/licensing/contracts/privacy decision | **OPEN** | Lawyer |
| Clinical | deterministic rules, reviewer workflow, audit | signed catalog/scope/SOPs/clinical lead | **OPEN** | Clinical lead |
| Accounting | decimal ledger, payout/refund approval | signed tax/payment/stored-value treatment | **OPEN** | Accountant |
| SOS staffing | durable intake/ACK/escalation | staffed 24h rota, telecom permissions, incident drill | **OPEN** | Operations |

## Release rule

No row is moved to **verified** by passing a unit test alone. The evidence in the third
column is required for a public medical launch.
