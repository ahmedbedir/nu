'use client';

import Link from 'next/link';
import { useCallback, useEffect, useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import { formatMoney } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const copy = {
  ar: {
    title: 'لوحة الممارس',
    signIn: 'سجّل الدخول بحساب ممارس',
    notProvider: 'هذا الحساب لا يملك ملفًا مهنيًا بعد.',
    onboard: 'ابدأ التسجيل المهني',
    status: 'حالة الملف', readiness: 'الجاهزية', today: 'اليوم',
    validCredential: 'ترخيص ساري', missingCredential: 'لا يوجد ترخيص ساري',
    approvedServices: 'خدمات معتمدة', presence: 'حالة التواجد',
    fresh: 'موقع حديث', stale: 'موقع غير محدّث',
    visits: 'زيارات', open: 'مفتوحة',
    online: 'متاح الآن', offline: 'غير متاح', goOnline: 'تحويل إلى متاح',
    offers: 'العروض', offersTitle: 'العروض المتاحة',
    noOffers: 'لا توجد عروض الآن',
    accept: 'قبول', decline: 'رفض',
    expiresIn: 'ينتهي خلال', seconds: 'ثانية',
    wallet: 'المستحقات', earnings: 'أرباح معترف بها', cash: 'كاش محصّل', owed: 'عمولة مستحقة',
    credentials: 'التراخيص', addCredential: 'إضافة ترخيص',
    type: 'النوع', titleField: 'العنوان', issuing: 'جهة الإصدار', expires: 'تاريخ الانتهاء', save: 'حفظ',
    pending: 'قيد المراجعة', verified: 'موثّق', rejected: 'مرفوض',
    selfDeclared: 'خبرة معلنة غير موثّقة',
    locationNeeded: 'يتطلب تحديد الموقع قبل التحول إلى متاح',
    refreshing: 'جارٍ التحديث…',
  },
  en: {
    title: 'Professional dashboard',
    signIn: 'Sign in with a professional account',
    notProvider: 'This account has no professional profile yet.',
    onboard: 'Start professional onboarding',
    status: 'Profile status', readiness: 'Readiness', today: 'Today',
    validCredential: 'Valid licence', missingCredential: 'No valid licence',
    approvedServices: 'Approved services', presence: 'Presence',
    fresh: 'Fresh location', stale: 'Location outdated',
    visits: 'Visits', open: 'open',
    online: 'Online', offline: 'Offline', goOnline: 'Go online',
    offers: 'Offers', offersTitle: 'Available offers',
    noOffers: 'No offers right now',
    accept: 'Accept', decline: 'Decline',
    expiresIn: 'Expires in', seconds: 's',
    wallet: 'Earnings', earnings: 'Recognised earnings', cash: 'Cash collected', owed: 'Commission owed',
    credentials: 'Licences', addCredential: 'Add licence',
    type: 'Type', titleField: 'Title', issuing: 'Issuing body', expires: 'Expiry date', save: 'Save',
    pending: 'Pending review', verified: 'Verified', rejected: 'Rejected',
    selfDeclared: 'Self-declared, not verified',
    locationNeeded: 'A location is required before going online',
    refreshing: 'Refreshing…',
  },
} as const;

export function ProviderDashboard({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const t = copy[locale];
  const ar = locale === 'ar';
  const [token, setToken] = useState<string | null>(null);
  const [checked, setChecked] = useState(false);
  const [dashboard, setDashboard] = useState<any>(null);
  const [offers, setOffers] = useState<any[]>([]);
  const [wallet, setWallet] = useState<any>(null);
  const [profile, setProfile] = useState<any>(null);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [credForm, setCredForm] = useState({ credential_type: 'license', title: '', issuing_body: '', expires_at: '' });

  useEffect(() => {
    setToken(getToken());
    setChecked(true);
  }, []);

  const load = useCallback(async () => {
    const [d, o, w, me] = await Promise.all([
      api.providerDashboard(), api.providerOffers(), api.providerWallet(), api.professionalMe(),
    ]);
    if (d.ok) setDashboard(d.data);
    if (o.ok) setOffers(o.data.data);
    if (w.ok) setWallet(w.data.wallet);
    if (me.ok) setProfile(me.data.profile);
  }, []);

  useEffect(() => {
    if (checked && token) void load();
  }, [checked, token, load]);

  async function goOnline() {
    if (!navigator.geolocation) {
      setNotice(t.locationNeeded);
      return;
    }
    setBusy(true);
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        const res = await api.setPresence('online', pos.coords.latitude, pos.coords.longitude);
        setBusy(false);
        setNotice(res.ok ? null : t.locationNeeded);
        await load();
      },
      async () => {
        const res = await api.setPresence('offline');
        setBusy(false);
        setNotice(t.locationNeeded);
      },
      { enableHighAccuracy: true, timeout: 10000 },
    );
  }

  async function respond(offerId: string, action: 'accept' | 'decline') {
    setBusy(true);
    const res = action === 'accept' ? await api.acceptOffer(offerId) : await api.declineOffer(offerId);
    setBusy(false);
    if (!res.ok) setNotice(res.message);
    await load();
  }

  async function addCredential(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    const res = await api.addCredential(credForm);
    setBusy(false);
    if (!res.ok) {
      setNotice(res.message);
      return;
    }
    setNotice(ar ? 'تم إرسال الترخيص للمراجعة' : 'Licence submitted for review');
    setCredForm({ credential_type: 'license', title: '', issuing_body: '', expires_at: '' });
    await load();
  }

  if (!checked) return <div className="card p-10 text-center text-sm text-neutral-500">{dict.common.loading}</div>;

  if (!token) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  if (!dashboard) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.notProvider}</p>
        <Link href={`/${locale}/provider/onboarding`} className="btn-primary mt-5">{t.onboard}</Link>
      </div>
    );
  }

  const readiness = dashboard.readiness;

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-3xl font-extrabold text-navy">{t.title}</h1>
          <p className="mt-2 text-sm text-neutral-600">
            {dashboard.profile.display_name} · {dashboard.profile.profession}
          </p>
          <p className="mt-1 text-2xs text-neutral-400">{t.selfDeclared} · {dashboard.profile.years_experience_self_declared}</p>
        </div>
        <div className="flex items-center gap-2">
          <span className={readiness.presence_status === 'online' ? 'badge-success' : 'badge-neutral'}>
            {readiness.presence_status === 'online' ? t.online : t.offline}
          </span>
          <button type="button" onClick={goOnline} disabled={busy} className="btn-primary !py-2 !text-xs">
            {busy ? t.refreshing : t.goOnline}
          </button>
        </div>
      </header>

      {notice && <p className="rounded-xl border border-coral-100 bg-coral-50 px-4 py-2.5 text-sm text-coral-700">{notice}</p>}

      <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Stat label={t.validCredential} value={readiness.has_valid_credential ? t.verified : t.missingCredential} ok={readiness.has_valid_credential} />
        <Stat label={t.approvedServices} value={String(readiness.approved_services?.length ?? 0)} />
        <Stat label={t.presence} value={readiness.fresh_for_instant ? t.fresh : t.stale} ok={readiness.fresh_for_instant} />
        <Stat label={t.today} value={`${dashboard.today.visits} ${t.visits} · ${dashboard.today.open} ${t.open}`} />
      </section>

      <section className="grid gap-4 lg:grid-cols-2">
        <div className="card p-6">
          <div className="flex items-center justify-between">
            <h2 className="text-lg font-bold text-navy">{t.offersTitle}</h2>
            <span className="chip">{offers.length}</span>
          </div>
          {offers.length === 0 ? (
            <p className="mt-6 text-sm text-neutral-500">{t.noOffers}</p>
          ) : (
            <ul className="mt-4 space-y-3">
              {offers.map((offer) => (
                <li key={offer.public_id} className="rounded-xl border border-neutral-200 p-4">
                  <p className="text-sm font-semibold text-navy">{ar ? offer.service_name_ar : offer.service_name_en}</p>
                  <p className="mt-1 text-xs text-neutral-500">
                    {offer.visit_area ?? '—'} · {offer.distance_m ? `${Math.round(offer.distance_m / 1000)} km` : '—'}
                  </p>
                  <div className="mt-3 flex gap-2">
                    <button type="button" disabled={busy} onClick={() => respond(offer.public_id, 'accept')} className="btn-primary !py-1.5 !text-xs">{t.accept}</button>
                    <button type="button" disabled={busy} onClick={() => respond(offer.public_id, 'decline')} className="btn-secondary !py-1.5 !text-xs">{t.decline}</button>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </div>

        <div className="card p-6">
          <h2 className="text-lg font-bold text-navy">{t.wallet}</h2>
          {wallet ? (
            <dl className="mt-5 space-y-3 text-sm">
              <Row label={t.earnings} value={formatMoney(wallet.recognised_earnings, locale)} />
              <Row label={t.cash} value={formatMoney(wallet.cash_collected, locale)} />
              <Row label={t.owed} value={formatMoney(wallet.commission_owed, locale)} />
            </dl>
          ) : (
            <p className="mt-6 text-sm text-neutral-500">{dict.common.loading}</p>
          )}
        </div>
      </section>

      <section className="card p-6">
        <h2 className="text-lg font-bold text-navy">{t.credentials}</h2>
        <ul className="mt-4 space-y-2">
          {(profile?.credentials ?? []).map((c: any) => (
            <li key={c.public_id} className="flex items-center justify-between gap-3 border-b border-neutral-100 pb-2 text-sm">
              <span className="text-neutral-700">{c.title}</span>
              <span className={c.status === 'verified' ? 'badge-success' : c.status === 'rejected' ? 'badge-warn' : 'badge-neutral'}>
                {c.status === 'verified' ? t.verified : c.status === 'rejected' ? t.rejected : t.pending}
              </span>
            </li>
          ))}
          {(profile?.credentials ?? []).length === 0 && <li className="text-sm text-neutral-500">—</li>}
        </ul>

        <form onSubmit={addCredential} className="mt-5 grid gap-3 sm:grid-cols-2">
          <select className="field" value={credForm.credential_type} onChange={(e) => setCredForm({ ...credForm, credential_type: e.target.value })}>
            <option value="license">{ar ? 'ترخيص مزاولة' : 'Practice licence'}</option>
            <option value="qualification">{ar ? 'مؤهل' : 'Qualification'}</option>
            <option value="union_registration">{ar ? 'قيد نقابي' : 'Union registration'}</option>
          </select>
          <input required className="field" placeholder={t.titleField} value={credForm.title} onChange={(e) => setCredForm({ ...credForm, title: e.target.value })} />
          <input className="field" placeholder={t.issuing} value={credForm.issuing_body} onChange={(e) => setCredForm({ ...credForm, issuing_body: e.target.value })} />
          <input type="date" className="field" value={credForm.expires_at} onChange={(e) => setCredForm({ ...credForm, expires_at: e.target.value })} />
          <button type="submit" disabled={busy} className="btn-primary sm:col-span-2">{busy ? dict.common.loading : t.save}</button>
        </form>
      </section>
    </div>
  );
}

function Stat({ label, value, ok }: { label: string; value: string; ok?: boolean }) {
  return (
    <div className="card p-5">
      <p className="text-2xs text-neutral-500">{label}</p>
      <p className={`mt-2 text-sm font-bold ${ok === true ? 'text-success-600' : ok === false ? 'text-coral-600' : 'text-navy'}`}>{value}</p>
    </div>
  );
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-center justify-between border-b border-neutral-100 pb-2">
      <dt className="text-neutral-500">{label}</dt>
      <dd className="font-bold text-navy">{value}</dd>
    </div>
  );
}