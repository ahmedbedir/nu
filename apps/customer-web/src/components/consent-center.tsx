'use client';

import Link from 'next/link';
import { useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const PURPOSES = ['tracking', 'clinical_data', 'media', 'refund_credit'] as const;

const copy = {
  ar: {
    tracking: 'تتبع الرحلة أثناء الزيارة',
    'tracking.desc': 'يُستخدم فقط من التحرك حتى انتهاء الزيارة، ويتوقف بعدها.',
    clinical_data: 'الوصول للسجل الطبي',
    'clinical_data.desc': 'مطلوب لتقديم رعاية مناسبة وآمنة.',
    media: 'صور أو تسجيلات طبية',
    'media.desc': 'اختيارية تمامًا وبموافقة صريحة عند الحاجة.',
    refund_credit: 'استرداد كرصيد داخل المنصة',
    'refund_credit.desc': 'يتطلب موافقتك الصريحة قبل أي استرداد كرصيد.',
    grant: 'منح', revoke: 'سحب', signIn: 'سجّل الدخول لإدارة الموافقات',
    note: 'سحب الموافقة نافذ فورًا ولا يغيّر السجلات السابقة المطلوبة قانونًا.',
    saved: 'تم التحديث',
  },
  en: {
    tracking: 'Trip tracking during a visit',
    'tracking.desc': 'Used only from departure until the visit ends, then stops.',
    clinical_data: 'Access to the medical record',
    'clinical_data.desc': 'Required to deliver appropriate and safe care.',
    media: 'Clinical photos or recordings',
    'media.desc': 'Entirely optional, only with explicit consent when needed.',
    refund_credit: 'Refund as platform credit',
    'refund_credit.desc': 'Requires your explicit consent before any credit refund.',
    grant: 'Grant', revoke: 'Revoke', signIn: 'Sign in to manage consent',
    note: 'Revocation takes effect immediately and does not alter past records required by law.',
    saved: 'Updated',
  },
} as const;

export function ConsentCenter({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const t = copy[locale];
  const [granted, setGranted] = useState<Record<string, boolean>>({});
  const [busy, setBusy] = useState<string | null>(null);

  async function set(purpose: string, value: boolean) {
    setBusy(purpose);
    const res = await api.grantConsent(purpose, value);
    setBusy(null);
    if (res.ok) setGranted((old) => ({ ...old, [purpose]: value }));
  }

  if (!getToken()) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      {PURPOSES.map((purpose) => (
        <div key={purpose} className="card flex flex-wrap items-center justify-between gap-4 p-5">
          <div className="max-w-xl">
            <h2 className="text-sm font-bold text-navy">{t[purpose]}</h2>
            <p className="mt-1 text-xs text-neutral-500">{t[`${purpose}.desc`]}</p>
          </div>
          <div className="flex items-center gap-2">
            <span className={granted[purpose] ? 'badge-success' : 'badge-neutral'}>
              {granted[purpose] ? (locale === 'ar' ? 'ممنوحة' : 'Granted') : (locale === 'ar' ? 'غير ممنوحة' : 'Not granted')}
            </span>
            {granted[purpose] ? (
              <button type="button" disabled={busy === purpose} onClick={() => set(purpose, false)} className="btn-secondary !py-1.5 !text-xs">{t.revoke}</button>
            ) : (
              <button type="button" disabled={busy === purpose} onClick={() => set(purpose, true)} className="btn-primary !py-1.5 !text-xs">{t.grant}</button>
            )}
          </div>
        </div>
      ))}
      <p className="rounded-xl border border-neutral-200 bg-white px-4 py-3 text-xs text-neutral-500">{t.note}</p>
    </div>
  );
}