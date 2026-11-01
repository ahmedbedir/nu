# Approval Register — HomeCare Egypt

This file records evidence, not assumptions. A person's availability or verbal agreement
is not a sign-off. Each gate needs a signed artefact with a version/hash, reviewer identity,
role, scope, date and next review date.

## Required entries

| Gate | Reviewer | Scope | Signed artefact | Status |
|---|---|---|---|---|
| Corporate activity / marketplace characterization | Egyptian lawyer | Entity, contracts, permits, liability | _attach path + hash_ | OPEN |
| Clinical catalog / scope of practice | Licensed clinical lead | Service codes, red flags, age limits, SOPs | _attach path + hash_ | OPEN |
| Privacy / DPIA / retention | Privacy professional + lawyer | PHI, vendors, cross-border, deletion | _attach path + hash_ | OPEN |
| Accounting / tax / payout / stored value | Chartered accountant + lawyer | Ledger, cash, refunds, subscriptions | _attach path + hash_ | OPEN |
| Medical liability / insurance | Lawyer + provider admin | Mandatory scheme and evidence | _attach path + hash_ | OPEN |
| SOS staffing / telecom | Operations lead + lawyer | 24h rota, escalation, contact policy | _attach path + hash_ | OPEN |
| Vendor approvals | Privacy + product | Maps, SMS, WhatsApp, Push, payment, scanning | _attach path + hash_ | OPEN |
| Penetration test | Independent security reviewer | Findings/remediation/retest | _attach path + hash_ | OPEN |
| Backup restore drill | DevOps/security reviewer | Isolated restore evidence | _attach path + hash_ | OPEN |

## Entry format

```text
Gate:
Decision document:
Document version:
SHA-256:
Reviewer name:
Reviewer role/licence:
Applicable services/regions:
Restrictions:
Approved configuration:
Date:
Next review date:
Evidence path:
Signature/evidence reference:
```

Until the relevant row is completed, the feature remains behind a disabled launch flag.
