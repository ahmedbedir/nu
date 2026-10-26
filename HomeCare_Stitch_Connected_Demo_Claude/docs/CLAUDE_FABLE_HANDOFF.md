# Claude Fable — Stitch Design Integration & Screen Routing Contract

**Read `../README_AR.md`, `ROUTE_MANIFEST.json` and your existing BRD/PRD/Decision Register first.** These static Stitch designs supplement the approved requirements; they do **not** override safety, identity, booking, cash, payment, SOS or licensing rules.

## Objective
Integrate the exact screen layouts/brand direction into actual running applications, **not** embed the static demo with iframes or pretend mock click routing is a backend. Reference screenshots and original HTML are under `_stitch_original/` and screen PNGs. Keep the role-based navigation and unified design tokens.

## Roles and target destinations
- `public/*`: Next.js public marketing experience.
- `patient/*`: Next.js customer portal and Flutter patient/family mode.
- `provider/*`: Flutter professional mode (one shared installed app as decided). Provider wallet screen `_11` originally has misleading patient-oriented bottom navigation—correct it in implementation.
- `admin/*`: Vue 3 admin + operations room. Only TWO admin Stitch screens were supplied. Other admin panels must be designed and implemented from BRD/PRD, not falsely claimed as complete.
- Shared screens: SOS, messaging and clinical record policies must be implemented for both roles with permission checks; static demo pages are only reference.

## Required implementation actions
1. Inspect current codebase, recover current progress and tests, and compare actual implemented screens to each manifest entry. Never overwrite functional production flows with mock HTML.
2. Build a ROUTE MAP and screen inventory using `ROUTE_MANIFEST.json`, grouping navigation into correct role-specific IA. Keep URLs modular and direct-linkable, with guards after login.
3. Convert Stitch HTML into reusable role-specific production components and CSS tokens. Replace inline dummy data with typed API-backed view models; preserve Arabic RTL and English LTR, mobile responsiveness and accessible controls.
4. Wire all content actions to real use-cases: signup/KYC -> patient/family/delegates -> catalogue -> booking/dispatch -> provider hold -> **customer price confirmation** -> travel -> **two-party arrival** -> paid session timer -> clinical procedures -> invoice -> verified settlement -> rating. Nurse credentials, offers, procedures, ledger; admin SOS and catalogue. Use proper loading/error/empty/network states.
5. Implement missing screens/features, especially admin permission management, professional verification queue, disputes/finance, clinic oversight, audit and all legal/clinical gates.
6. `nu` on XAMPP (MySQL, root, no password) is **LOCAL DEV ONLY**. Inspect read-only, back up before modifying, use non-destructive migrations and separate test DB. Do not run migrate:fresh or DROP on nu.
7. Implement clinical role/service eligibility, scoped health-data access, immutable clinical corrections, SOS delivery acknowledgements and outage handling, no GPS-only paid start, provider GPS privacy, and only payment provider-confirmed charge settlement. Never display simulated actions as real outcomes.
8. Tests: URL navigation for all screens, auth/RBAC/IDOR, RTL/LTR, small viewports, accessibility, negative clinical permissions, double acceptance races, geo cases, offline retry conflicts, payment webhooks/cash dispute, SOS retry/ack/fallback. Report actual executed results.

## Gaps in the Stitch handoff to address
- Design-only page `patient/sign-in.html` is not a complete registration and KYC system; add flows and security.
- Admin only has `operations` and `catalog`. Missing user roles, credentials, finance, reports, reviews, complaint handling screens.
- Provider dedicated in-visit navigation/check-in/handover is incomplete; derive from booking/visit PRD and patient examples.
- `patient/review-alt.html` and `patient/review.html`, `patient/secure-chat.html` and `patient/visit-chat.html` are alternative/contextual screens, not necessarily duplicates to blindly ship.
- Screen `patient/booking.html` mentions an advanced IV fluid/cannula example which is outside baseline simple/stable launch unless specifically clinically approved. Do NOT activate that procedure solely because Stitch drew it.
- SOS mock and call links are intentionally disabled in the demo, real app must use platform compliant emergency contact actions with emergency policy and verified human staffing. Demo is not medical advice.
- User asked for web + Android + iOS, one unified Flutter app with patient/provider role modes; Laravel modular monolith + MySQL, Redis; server-managed VPS/Dedicated.

## Handoff / confirmation expected
Produce an implementation comparison checklist per manifest page: `Stitch screen`, `Target route`, `Component`, `Backend endpoint`, `Access policy`, `Implemented?`, `Visual QA`, `Tests`. Do not mark complete until functioning code + test evidence exist. Continue implementing vertical slices without another general questionnaire.
