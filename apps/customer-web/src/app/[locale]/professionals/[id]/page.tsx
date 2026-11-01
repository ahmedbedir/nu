import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';
import { api } from '@/lib/api';
import type { Dictionary } from '@/messages/ar';

export const dynamic = 'force-dynamic';

export async function generateMetadata({ params }: { params: Promise<{ locale: string; id: string }> }) {
  const { locale } = await params;
  return { title: isLocale(locale) && locale === 'ar' ? 'ملف الممارس' : 'Professional profile' };
}

export default async function ProfessionalProfilePage({
  params,
}: {
  params: Promise<{ locale: string; id: string }>;
}) {
  const { locale, id } = await params;
  if (!isLocale(locale)) notFound();

  const l = locale as Locale;
  const t = getDictionary(l);
  const ar = l === 'ar';

  const res = await api.professional(id);

  // The backend 404s unknown or inactive profiles — render the platform 404.
  if (!res.ok && res.status === 404) notFound();
  if (!res.ok) {
    return <ProfileError l={l} t={t} retryHref={`/${l}/professionals/${id}`} />;
  }

  const p = res.data.professional;
  const reviews = p.reviews ?? [];
  // The show endpoint aggregates these; fall back to the returned approved
  // reviews when they are absent so the page stays truthful either way.
  const totalReviews = p.review_count || reviews.length;
  const rating =
    p.rating ??
    (reviews.length > 0 ? reviews.reduce((sum, r) => sum + r.overall, 0) / reviews.length : null);
  const selfDeclared = p.experience_label === 'self_declared_not_verified';
  const initials = p.display_name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();

  return (
    <div className="container-page py-10">
      <Link
        href={`/${l}/services`}
        className="inline-flex items-center gap-1.5 text-sm font-medium text-neutral-500 transition-colors hover:text-brand-700"
      >
        <svg
          width="15"
          height="15"
          viewBox="0 0 24 24"
          fill="none"
          aria-hidden="true"
          className="rtl:rotate-180"
        >
          <path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
        {t.professionalProfile.back}
      </Link>

      <div className="mt-6 grid items-start gap-6 lg:grid-cols-[1fr_1.45fr]">
        {/* ---------- Summary ---------- */}
        <aside className="card p-6">
          <div className="flex items-start justify-between gap-3">
            <span className="grid h-20 w-20 shrink-0 place-items-center rounded-2xl bg-brand-100 text-xl font-extrabold text-brand-700">
              {initials}
            </span>
            {p.status === 'active' && (
              <span className="badge-success">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path d="m5 13 4 4L19 7" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                </svg>
                {t.professionalProfile.active}
              </span>
            )}
          </div>

          <h1 className="mt-5 text-2xl font-extrabold tracking-tight text-navy">{p.display_name}</h1>
          {p.profession && <p className="mt-1 text-sm text-neutral-500">{p.profession}</p>}

          <dl className="mt-6 space-y-4 border-t border-neutral-100 pt-5 text-sm">
            <div>
              <dt className="text-neutral-500">{t.professionalProfile.experience}</dt>
              <dd className="mt-1 font-semibold text-navy">
                {yearsLabel(p.years_experience_self_declared, ar)}
              </dd>
            </div>

            <div>
              <dt className="text-neutral-500">{t.professionalProfile.rating}</dt>
              <dd className="mt-1">
                {rating !== null ? (
                  <span className="flex items-center gap-2">
                    <Stars
                      value={rating}
                      label={`${t.professionalProfile.rating}: ${formatNumber(rating, ar)} / 5`}
                    />
                    <span className="font-semibold text-navy">{formatNumber(rating, ar)}</span>
                    <span className="text-xs text-neutral-400">
                      ({countLabel(totalReviews, ar)})
                    </span>
                  </span>
                ) : (
                  <span className="text-xs text-neutral-400">{t.professionalProfile.noRating}</span>
                )}
              </dd>
            </div>
          </dl>

          {selfDeclared && (
            <p className="mt-5 rounded-xl bg-neutral-50 px-3.5 py-3 text-2xs leading-relaxed text-neutral-500">
              {t.professionalProfile.experienceNote}
            </p>
          )}

          <Link href={`/${l}/services`} className="btn-primary mt-6 w-full">
            {t.professionalProfile.book}
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true" className="rtl:rotate-180">
              <path d="M5 12h14M13 6l6 6-6 6" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </Link>
        </aside>

        {/* ---------- Reviews (approved only, as returned by the API) ---------- */}
        <section className="card p-6">
          <div className="flex items-center justify-between gap-3">
            <h2 className="text-lg font-bold text-navy">{t.professionalProfile.reviews}</h2>
            {reviews.length > 0 && (
              <span className="badge-neutral">{countLabel(reviews.length, ar)}</span>
            )}
          </div>

          {reviews.length === 0 ? (
            <div className="mt-8 rounded-xl border border-dashed border-neutral-200 py-10 text-center">
              <div className="mx-auto grid h-12 w-12 place-items-center rounded-full bg-neutral-100 text-neutral-400">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                  <path
                    d="M12 2.8l2.8 5.8 6.4.9-4.7 4.5 1.2 6.3L12 17.5l-5.7 2.8 1.2-6.3L2.8 9.5l6.4-.9L12 2.8z"
                    stroke="currentColor"
                    strokeWidth="1.6"
                    strokeLinejoin="round"
                  />
                </svg>
              </div>
              <p className="mt-4 text-sm text-neutral-500">{t.professionalProfile.noReviews}</p>
            </div>
          ) : (
            <ul className="mt-6 space-y-5">
              {reviews.map((review, index) => (
                <li key={`${id}-${index}`} className="rounded-xl border border-neutral-100 bg-neutral-25 p-4">
                  <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
                    <Stars
                      value={review.overall}
                      label={`${t.professionalProfile.rating}: ${review.overall} / 5`}
                    />
                    <time dateTime={toDateTimeAttr(review.created_at)} className="text-2xs text-neutral-400">
                      {formatReviewDate(review.created_at, l)}
                    </time>
                  </div>
                  {review.comment ? (
                    <p className="mt-3 text-sm leading-relaxed text-neutral-700">{review.comment}</p>
                  ) : (
                    <p className="mt-3 text-sm italic text-neutral-400">
                      {ar ? 'بدون تعليق مكتوب' : 'No written comment'}
                    </p>
                  )}
                </li>
              ))}
            </ul>
          )}

          <p className="mt-6 border-t border-neutral-100 pt-4 text-2xs leading-relaxed text-neutral-400">
            {t.professionalProfile.moderationNote}
          </p>
        </section>
      </div>
    </div>
  );
}

function ProfileError({ l, t, retryHref }: { l: Locale; t: Dictionary; retryHref: string }) {
  return (
    <div className="container-page py-12">
      <div className="card mx-auto mt-8 max-w-lg p-10 text-center">
        <div className="mx-auto grid h-12 w-12 place-items-center rounded-full bg-coral-50 text-coral-500">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 8v5M12 16.5v.5" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
            <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="1.8" />
          </svg>
        </div>
        <p className="mt-4 text-sm leading-relaxed text-neutral-600">{t.professionalProfile.loadError}</p>
        <div className="mt-7 flex flex-wrap justify-center gap-3">
          <Link href={retryHref} className="btn-secondary">
            {t.common.retry}
          </Link>
          <Link href={`/${l}/services`} className="btn-primary">
            {t.professionalProfile.book}
          </Link>
        </div>
      </div>
    </div>
  );
}

function Stars({ value, label }: { value: number; label: string }) {
  const filled = Math.round(value);
  return (
    <span className="flex items-center gap-0.5" dir="ltr" role="img" aria-label={label}>
      {[1, 2, 3, 4, 5].map((i) => (
        <svg
          key={i}
          width="15"
          height="15"
          viewBox="0 0 24 24"
          fill={i <= filled ? 'currentColor' : 'none'}
          stroke="currentColor"
          strokeWidth="1.7"
          strokeLinejoin="round"
          aria-hidden="true"
          className={i <= filled ? 'text-brand-500' : 'text-neutral-300'}
        >
          <path d="M12 2.8l2.8 5.8 6.4.9-4.7 4.5 1.2 6.3L12 17.5l-5.7 2.8 1.2-6.3L2.8 9.5l6.4-.9L12 2.8z" />
        </svg>
      ))}
    </span>
  );
}

function yearsLabel(years: number, ar: boolean): string {
  if (ar) {
    if (years === 1) return 'سنة واحدة';
    if (years === 2) return 'سنتان';
    if (years > 2 && years <= 10) return `${years} سنوات`;
    return `${years} سنة`;
  }
  return years === 1 ? '1 year' : `${years} years`;
}

function formatReviewDate(value: string, locale: Locale): string {
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  }).format(date);
}

/** The backend serializes datetimes as "Y-m-d H:i:s", which <time> rejects. */
function toDateTimeAttr(value: string): string | undefined {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? undefined : date.toISOString();
}

function countLabel(count: number, ar: boolean): string {
  return ar ? `${count} تقييم` : `${count} review${count === 1 ? '' : 's'}`;
}

function formatNumber(value: number, ar: boolean): string {
  return value.toLocaleString(ar ? 'ar-EG' : 'en-EG', { maximumFractionDigits: 1 });
}