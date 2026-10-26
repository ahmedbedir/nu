'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import { formatMoney } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

type Kind = 'visits' | 'invoices' | 'subscriptions';

const copy = {
  ar: {
    signIn: 'سجّل الدخول لعرض هذه البيانات',
    loading: 'جارٍ التحميل…',
    empty: 'لا توجد بيانات بعد',
    visitStates: {
      scheduled: 'مجدولة', departing: 'جارٍ التحرك', en_route: 'في الطريق',
      arrival_claimed: 'وصل الممرض (بانتظار تأكيدك)', arrival_confirmed: 'تم تأكيد الوصول',
      in_session: 'الجلسة جارية', provider_completed: 'أنهى الممرض الزيارة',
      invoiced: 'تم إصدار الفاتورة', settled: 'مسددة',
    } as Record<string, string>,
    billed: 'المدة المحتسبة',
    minutes: 'دقيقة',
    notStarted: 'لم تبدأ بعد',
    total: 'الإجمالي',
    units: 'وحدة متبقية',
    used: 'مستخدم',
    validUntil: 'صالحة حتى',
    paused: 'موقوفة مؤقتًا',
    activeState: 'نشطة',
  },
  en: {
    signIn: 'Sign in to view this',
    loading: 'Loading…',
    empty: 'Nothing here yet',
    visitStates: {
      scheduled: 'Scheduled', departing: 'Preparing', en_route: 'On the way',
      arrival_claimed: 'Provider arrived (awaiting your confirmation)', arrival_confirmed: 'Arrival confirmed',
      in_session: 'Session running', provider_completed: 'Provider completed',
      invoiced: 'Invoiced', settled: 'Settled',
    } as Record<string, string>,
    billed: 'Billed duration',
    minutes: 'min',
    notStarted: 'Not started yet',
    total: 'Total',
    units: 'units remaining',
    used: 'used',
    validUntil: 'Valid until',
    paused: 'Paused',
    activeState: 'Active',
  },
} as const;

export function AccountLists({ locale, dict, kind }: { locale: Locale; dict: Dictionary; kind: Kind }) {
  const t = copy[locale];
  const [token, setLocalToken] = useState<string | null>(null);
  const [checked, setChecked] = useState(false);
  const [loading, setLoading] = useState(true);
  const [rows, setRows] = useState<any[]>([]);

  useEffect(() => {
    setLocalToken(getToken());
    setChecked(true);
  }, []);

  useEffect(() => {
    if (!checked) return;
    if (!token) {
      setLoading(false);
      return;
    }

    (async () => {
      const res =
        kind === 'visits' ? await api.visits() : kind === 'invoices' ? await api.invoices() : await api.subscriptions();
      setLoading(false);
      if (res.ok) setRows((res.data as any).data ?? []);
    })();
  }, [checked, token, kind]);

  if (!checked || loading) {
    return (
      <div className="grid gap-4 sm:grid-cols-2" aria-busy="true">
        {[0, 1].map((i) => (
          <div key={i} className="card animate-pulse p-5">
            <div className="h-4 w-1/2 rounded bg-neutral-100" />
            <div className="mt-3 h-3 w-3/4 rounded bg-neutral-100" />
          </div>
        ))}
      </div>
    );
  }

  if (!token) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  if (rows.length === 0) {
    return <div className="card p-10 text-center"><p className="text-sm text-neutral-500">{t.empty}</p></div>;
  }

  if (kind === 'visits') {
    return (
      <ul className="grid gap-4 sm:grid-cols-2">
        {rows.map((v) => (
          <li key={v.public_id} className="card p-5">
            <div className="flex items-start justify-between gap-3">
              <span className="font-bold text-navy">{t.visitStates[v.state] ?? v.state}</span>
              <span className={v.session_started_at ? 'badge-success' : 'badge-neutral'}>
                {v.session_started_at ? t.activeState : t.notStarted}
              </span>
            </div>
            <dl className="mt-4 space-y-2 border-t border-neutral-100 pt-3 text-xs">
              <div className="flex justify-between">
                <dt className="text-neutral-500">{t.billed}</dt>
                <dd className="font-semibold text-navy">
                  {v.billed_minutes != null ? `${v.billed_minutes} ${t.minutes}` : t.notStarted}
                </dd>
              </div>
            </dl>
          </li>
        ))}
      </ul>
    );
  }

  if (kind === 'invoices') {
    return (
      <ul className="grid gap-4">
        {rows.map((inv) => (
          <li key={inv.public_id} className="card p-5">
            <div className="flex items-center justify-between">
              <span className="text-sm font-bold text-navy">{t.total}</span>
              <span className="text-lg font-extrabold text-brand-700">{formatMoney(inv.total, locale)}</span>
            </div>
            <ul className="mt-4 space-y-2 border-t border-neutral-100 pt-4 text-xs">
              {inv.lines?.map((line: any, i: number) => (
                <li key={i} className="flex justify-between gap-3">
                  <span className="text-neutral-600">{locale === 'ar' ? line.description_ar : line.description_en}</span>
                  <span className="font-semibold text-neutral-700">{formatMoney(line.amount, locale)}</span>
                </li>
              ))}
            </ul>
            <p className="mt-3 text-2xs text-neutral-400">{inv.state}</p>
          </li>
        ))}
      </ul>
    );
  }

  return (
    <ul className="grid gap-4 sm:grid-cols-2">
      {rows.map((s) => (
        <li key={s.public_id} className="card p-5">
          <div className="flex items-start justify-between gap-3">
            <span className="font-bold text-navy">{locale === 'ar' ? s.plan_name_ar : s.plan_name_en}</span>
            <span className={s.status === 'active' ? 'badge-success' : 'badge-neutral'}>
              {s.status === 'active' ? t.activeState : t.paused}
            </span>
          </div>
          <dl className="mt-4 space-y-2 border-t border-neutral-100 pt-3 text-xs">
            <div className="flex justify-between">
              <dt className="text-neutral-500">{t.units}</dt>
              <dd className="font-semibold text-navy">{s.units_remaining}</dd>
            </div>
            <div className="flex justify-between">
              <dt className="text-neutral-500">{t.used}</dt>
              <dd className="font-semibold text-neutral-700">{s.used_units}</dd>
            </div>
            {s.valid_until && (
              <div className="flex justify-between">
                <dt className="text-neutral-500">{t.validUntil}</dt>
                <dd className="text-neutral-700">{s.valid_until.slice(0, 10)}</dd>
              </div>
            )}
          </dl>
        </li>
      ))}
    </ul>
  );
}