# HomeCare Egypt — ديمو واجهات Stitch المترابطة

## الرفع على الاستضافة

1. فك الضغط عن ملف ZIP.
2. ارفع **محتويات المجلد** إلى مسار مثل `public_html/homecare-demo/` مع الحفاظ على نفس المجلدات.
3. افتح الرابط `https://your-domain/homecare-demo/`؛ ملف `index.html` هو صفحة اختيار التجارب.
4. مسارات الديمو مستقلة: `public/` للموقع، `patient/` للمريض، `provider/` للممرض، `admin/` للإدارة.
5. داخل أي تصميم، اضغط زر **☷ المسارات** للتنقل بين صفحات الدور، أو استخدم الأزرار الرئيسية المرتبطة.
6. للتسليم إلى Claude Fable: الملف `docs/CLAUDE_FABLE_HANDOFF.md` يوضح طريقة تحويل التصميمات لكود Production، و`docs/ROUTE_MANIFEST.json` خريطة كل شاشة ومصدرها.

**ملاحظة:** هذا ديمو واجهات ثابتة، وليس تطبيقًا طبيًا أو نظام دفع أو استغاثة فعليًا. بعض الخطوط والصور وTailwind معتمدة على اتصال الإنترنت، كما أن استعراض البيانات والأرقام داخل التصميم تجريبي. لم يتم إجراء أي اتصال بقاعدة بيانات `nu`.

---

# معاينة تصميم HomeCare Egypt

# HomeCare Egypt — Stitch connected UX preview

## Immediate upload / run

1. Extract this ZIP preserving folders.
2. Upload **the contents of the extracted folder**, not the parent directory, to a static web root such as `public_html/homecare-demo/`.
3. Open `/homecare-demo/index.html`. Each role has its own `patient/index.html`, `provider/index.html`, `admin/index.html`, and `public/index.html`.
4. Every supplied Stitch screen has been preserved, retitled, categorized, and exposed with a step-by-step demo navigator (`☷ المسارات`) and specific contextual links / action CTAs.
5. `docs/ROUTE_MANIFEST.json` is the machine-readable role/page mapping and source provenance. `docs/CLAUDE_FABLE_HANDOFF.md` contains instructions to integrate designs into the **real** codebase.

## What works

- Top-level role selector, role-specific overview pages, card-based page navigation, step-by-step previous/next, role switching.
- Existing role bottom/tab navigation links that had `href="#"` where confidently mapped.
- Select main *navigational* CTAs between screens. Existing layout, page styles, images, interactive modal examples remain intact.

## What does NOT work (by design)

- No API/backend/MySQL connection, GPS tracking, payment, OTP, real chat, nursing credential verification, or emergency/SOS dispatch.
- Buttons in Stitch may visually mimic a state transition but cannot produce a valid real-world transaction.
- Calls/SMS/emails from seeded design placeholders are deliberately disabled. This is *not* an emergency service.
- Original pages use Tailwind CDN, Google Fonts and Google-hosted images. Public internet is needed to render all components reliably; an air-gapped preview requires bundling and a Tailwind build.

## Folder map

```
index.html                      # All roles hub
public/index.html             # Marketing / public role
patient/index.html            # Patient / family route map
provider/index.html           # Nurse / practitioner route map
admin/index.html              # Operations / admin route map
{role}/{screen}.html          # Linked Stitch design
{role}/{screen}.png           # Original full-height screen snapshot
assets/previews/*.webp        # Cropped top-screen thumbnail for cards
assets/demo.css               # Hub + non-invasive navigator styling
assets/demo.js                # Route navigation + demo call safety
_stitch_original/*_code.html  # Original Stitch markup for comparison
_stitch_original/DESIGN.md    # Original design system specification
```

## Security for public review

- Screens contain fictional sample patients, mock payments and clinical data; do not enter real medical records into static forms.
- Set proper hosting access control if the project is confidential. Links and source files are otherwise public to anyone with access to the URL.
- Existing Stitch marketing text contains unverified claims (certified/first provider, etc.). Legal/editorial review required before using for actual marketing.
