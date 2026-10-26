# Screen inventory — supplied Stitch designs vs implementation

Source of truth for the design handoff: `HomeCare_Stitch_Connected_Demo_Claude/`
(`docs/ROUTE_MANIFEST.json`, `docs/CLAUDE_FABLE_HANDOFF.md`, `clinical_trust_marketplace/DESIGN.md`).

**Rule:** a screen counts as implemented only when it is a production component reading
typed API data behind real auth. Static HTML from the demo is never shipped.

Status legend: ✅ implemented · 🟡 partial · ⬜ not started · — not applicable

## Public

| Stitch screen | Target route | Component | Backend | Status |
|---|---|---|---|---|
| `public/landing` | `/{locale}` | `app/[locale]/page.tsx` | `GET /services` | ✅ |
| — (extra) | `/{locale}/services` | `app/[locale]/services/page.tsx` | `GET /services` | ✅ |

## Patient / family

| Stitch screen | Target route | Component | Backend | Status |
|---|---|---|---|---|
| `patient/sign-in` | `/{locale}/login` | `login-form` | OTP request/verify | ✅ |
| `patient/home` | `/{locale}` | home page | `GET /services` | 🟡 (no live provider cards) |
| `patient/patients` | `/{locale}/patients` | `patients-manager` | patients CRUD | ✅ |
| `patient/consent` | `/{locale}/consent` | `consent-center` | `POST /consents` | ✅ |
| `patient/booking` | `/{locale}/book/{serviceId}` | `booking-wizard` | bookings + search + quote + confirm | ✅ |
| `patient/dispatch` | inside booking wizard (waiting step) | `booking-wizard` | `POST /bookings/{id}/search`, `GET /bookings/{id}` | 🟡 (polling, not the Stitch radar visual) |
| `patient/live-visit` | `/{locale}/visits` | `account-lists` | `GET /visits` | 🟡 (status only, no map) |
| `patient/visit-chat` | API ready | — | `GET/POST /bookings/{id}/conversation` | 🟡 (no UI yet) |
| `patient/receipt` | `/{locale}/invoices` | `account-lists` | `GET /invoices` | 🟡 (no payment action) |
| `patient/review` | API ready | — | `POST /bookings/{id}/reviews` | 🟡 (no UI yet) |
| `patient/visits` | `/{locale}/visits` | `account-lists` | `GET /visits` | 🟡 (no calendar) |
| `patient/subscriptions` | `/{locale}/subscriptions` | `account-lists` | `GET /subscriptions` | 🟡 (read-only) |
| `patient/support` | `/{locale}/support` | `support-center` | `GET/POST /support-tickets` | ✅ |
| `patient/sos` | `/{locale}/sos` | `sos-panel` | `POST /sos` | ✅ |
| `patient/secure-chat` | — | — | — | ⬜ (alternative design; defer) |
| `patient/review-alt` | — | — | — | ⬜ (alternative design; defer) |
| `patient/professional` | — | — | `GET /professionals/{id}/reviews` | ⬜ |

## Provider (target: Flutter; web surface built here because the SDK is absent)

| Stitch screen | Target route | Component | Backend | Status |
|---|---|---|---|---|
| `provider/credentials` | `/{locale}/provider` | `provider-dashboard` | credentials + review | ✅ |
| `provider/dashboard` | `/{locale}/provider` | `provider-dashboard` | `GET /professionals/dashboard` | ✅ |
| `provider/offers` | `/{locale}/provider` | `provider-dashboard` | `GET /professionals/offers`, accept/decline | ✅ |
| `provider/procedures` | — | — | visit procedures | ⬜ |
| `provider/wallet` | `/{locale}/provider` | `provider-dashboard` | `GET /professionals/wallet` | 🟡 (ledger values, no payout) |
| — (extra) | `/{locale}/provider/onboarding` | `provider-onboarding` | `POST /professionals/onboarding` | ✅ |

## Admin / operations

| Stitch screen | Target route | Component | Backend | Status |
|---|---|---|---|---|
| `admin/operations` | `apps/admin` → Operations room | `App.vue` | `GET /admin/operations/stream`, `GET /admin/queues` | ✅ |
| `admin/catalog` | `apps/admin` → Service catalog | `App.vue` queues | publish/suspend | ✅ |
| — (extra) | `apps/admin` → Professionals | `App.vue` queues | credential review | ✅ |
| — (extra) | `apps/admin` → Finance | `App.vue` queues | refunds/disputes counters | 🟡 (no approval action UI) |

## Missing top-level flows (not supplied by Stitch, required by BRD/PRD)

- Recurring series / shift planning UI.
- Live operations map with real provider positions.
- Payout batch management.
- Privacy request workflow UI.
- Audit explorer UI.
- Region coverage simulator UI.
- Rating moderation queue UI (API exists).
- Complaint/escalation workflow UI beyond ticket creation.

## Deliberate non-goals

- `patient/review-alt`, `patient/secure-chat`, `patient/review` are alternative/contextual
  designs; shipping both would duplicate the same journey.
- The Stitch `patient/booking` example uses IV fluids/cannula. Baseline launch is limited
  to simple, stable services; that procedure stays unapproved until clinical sign-off.
- Static demo pages are never embedded with iframes.