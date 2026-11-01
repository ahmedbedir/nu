'use client';

import Link from 'next/link';
import { useCallback, useEffect, useState } from 'react';
import { api, getToken } from '@/lib/api';
import { VisitMap } from '@/components/visit-map';
import type { Locale } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const copy = {
  ar: {
    title: 'تفاصيل الزيارة',
    back: 'رجوع للزيارات',
    state: 'الحالة',
    timer: 'عدّاد الجلسة',
    notStarted: 'لم يبدأ العدّاد',
    running: 'الجلسة جارية',
    billed: 'المدة المحتسبة',
    minutes: 'دقيقة',
    departed: 'بدأ التحرك',
    claimed: 'سجّل الممرض وصوله',
    confirmed: 'أكّدت الوصول',
    confirmTitle: 'تأكيد وصول الممرض',
    confirmBody: 'يبدأ حساب الوقت بعد تأكيدك. إشارة الموقع وحدها لا تبدأ المحاسبة.',
    confirm: 'تأكيد الوصول وبدء الجلسة',
    departedBtn: 'تسجيل التحرك',
    arriveBtn: 'تسجيل الوصول',
    completeBtn: 'إنهاء الزيارة',
    etaLabel: 'دقائق حتى التحرك',
    etaSave: 'حفظ',
    chat: 'محادثة الزيارة',
    messagePlaceholder: 'اكتب رسالة…',
    send: 'إرسال',
    noMessages: 'لا توجد رسائل بعد',
    review: 'تقييم الخدمة',
    reviewBody: 'يُنشر التقييم بعد مراجعة المحتوى.',
    overall: 'التقييم العام',
    comment: 'ملاحظات (اختياري)',
    submitReview: 'إرسال التقييم',
    reviewSent: 'تم إرسال التقييم للمراجعة',
    sos: 'استغاثة SOS',
    providerMode: 'وضع الممرض',
    signIn: 'سجّل الدخول',
    error: 'تعذّر تنفيذ العملية',
  },
  en: {
    title: 'Visit detail',
    back: 'Back to visits',
    state: 'State',
    timer: 'Session timer',
    notStarted: 'Timer not started',
    running: 'Session running',
    billed: 'Billed duration',
    minutes: 'min',
    departed: 'Departed',
    claimed: 'Provider claimed arrival',
    confirmed: 'You confirmed arrival',
    confirmTitle: 'Confirm the provider arrived',
    confirmBody: 'Billing starts after your confirmation. A location signal alone never starts the timer.',
    confirm: 'Confirm arrival and start session',
    departedBtn: 'Mark departed',
    arriveBtn: 'Mark arrived',
    completeBtn: 'Complete visit',
    etaLabel: 'Minutes until departure',
    etaSave: 'Save',
    chat: 'Visit chat',
    messagePlaceholder: 'Write a message…',
    send: 'Send',
    noMessages: 'No messages yet',
    review: 'Rate the service',
    reviewBody: 'The rating is published after content moderation.',
    overall: 'Overall rating',
    comment: 'Comment (optional)',
    submitReview: 'Submit rating',
    reviewSent: 'Rating submitted for moderation',
    sos: 'SOS',
    providerMode: 'Provider mode',
    signIn: 'Sign in',
    error: 'Action failed',
  },
} as const;

type Visit = {
  public_id: string;
  state: string;
  booking_public_id?: string;
  billed_minutes?: number | null;
  session_started_at?: string | null;
  session_ended_at?: string | null;
  arrival_claimed_at?: string | null;
  arrival_confirmed_at?: string | null;
  departed_at?: string | null;
};

export function LiveVisit({ locale, dict, visitId }: { locale: Locale; dict: Dictionary; visitId: string }) {
  const t = copy[locale];
  const ar = locale === 'ar';
  const [token, setToken] = useState<string | null>(null);
  const [visit, setVisit] = useState<Visit | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [messages, setMessages] = useState<any[]>([]);
  const [chatText, setChatText] = useState('');
  const [eta, setEta] = useState('15');
  const [rating, setRating] = useState(5);
  const [comment, setComment] = useState('');
  const [reviewSent, setReviewSent] = useState(false);
  const [isProvider, setIsProvider] = useState(false);

  useEffect(() => {
    setToken(getToken());
    void (async () => {
      const me = await api.professionalMe();
      setIsProvider(Boolean(me.ok && me.data?.profile));
    })();
  }, []);

  const load = useCallback(async () => {
    const res = await api.visit(visitId);
    if (res.ok) setVisit(res.data.visit);
    else setError(res.message);

    if (res.ok && res.data.visit.booking_public_id) {
      const chat = await api.conversation(res.data.visit.booking_public_id);
      if (chat.ok) setMessages(chat.data.conversation.messages);
    }
  }, [visitId]);

  useEffect(() => {
    if (token) void load();
  }, [token, load]);

  async function act(fn: () => Promise<{ ok: boolean; message?: string }>) {
    setBusy(true);
    setError(null);
    const res = await fn();
    setBusy(false);
    if (!res.ok) setError(res.message ?? t.error);
    await load();
  }

  async function send() {
    if (!chatText.trim() || !visit?.booking_public_id) return;
    setBusy(true);
    await api.sendMessage(visit.booking_public_id, chatText.trim());
    setChatText('');
    setBusy(false);
    await load();
  }

  async function submitReview() {
    if (!visit?.booking_public_id) return;
    setBusy(true);
    const res = await api.submitReview(visit.booking_public_id, { overall: rating, comment: comment || undefined });
    setBusy(false);
    if (res.ok) setReviewSent(true);
    else setError(res.message);
  }

  if (!token) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  if (!visit) {
    return <div className="card p-10 text-center text-sm text-neutral-500">{error ?? dict.common.loading}</div>;
  }

  const running = Boolean(visit.session_started_at && !visit.session_ended_at);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link href={`/${locale}/visits`} className="text-xs font-semibold text-brand-600">← {t.back}</Link>
          <h1 className="mt-3 text-3xl font-extrabold text-navy">{t.title}</h1>
        </div>
        <div className="flex gap-2">
          <Link href={`/${locale}/sos`} className="btn-danger !py-2 !text-xs">{t.sos}</Link>
          {isProvider && <Link href={`/${locale}/provider`} className="btn-secondary !py-2 !text-xs">{t.providerMode}</Link>}
          {isProvider && <Link href={`/${locale}/provider/visits/${visitId}`} className="btn-secondary !py-2 !text-xs">{ar ? 'التوثيق والتسليم' : 'Docs & handover'}</Link>}
        </div>
      </div>

      {error && <p role="alert" className="rounded-xl border border-coral-100 bg-coral-50 px-4 py-2.5 text-sm text-coral-700">{error}</p>}

      <section className="card p-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <p className="text-xs text-neutral-500">{t.state}</p>
            <p className="mt-1 text-lg font-bold text-navy">{visit.state}</p>
          </div>
          <div className="text-end">
            <p className="text-xs text-neutral-500">{t.timer}</p>
            <p className={`mt-1 text-lg font-bold ${running ? 'text-success-600' : 'text-neutral-400'}`}>
              {running ? t.running : t.notStarted}
            </p>
          </div>
        </div>

        <VisitMap
          locale={locale}
          state={visit.state}
          departed={Boolean(visit.departed_at)}
          arrived={Boolean(visit.arrival_confirmed_at)}
        />

        <dl className="mt-6 grid gap-3 border-t border-neutral-100 pt-5 text-sm sm:grid-cols-2">
          <div className="flex justify-between"><dt className="text-neutral-500">{t.departed}</dt>
            <dd className="text-neutral-700">{visit.departed_at ? visit.departed_at.slice(11, 19) : '—'}</dd></div>
          <div className="flex justify-between"><dt className="text-neutral-500">{t.claimed}</dt>
            <dd className="text-neutral-700">{visit.arrival_claimed_at ? visit.arrival_claimed_at.slice(11, 19) : '—'}</dd></div>
          <div className="flex justify-between"><dt className="text-neutral-500">{t.confirmed}</dt>
            <dd className="text-neutral-700">{visit.arrival_confirmed_at ? visit.arrival_confirmed_at.slice(11, 19) : '—'}</dd></div>
          <div className="flex justify-between"><dt className="text-neutral-500">{t.billed}</dt>
            <dd className="font-semibold text-navy">{visit.billed_minutes != null ? `${visit.billed_minutes} ${t.minutes}` : '—'}</dd></div>
        </dl>

        {/* Customer confirmation is its own step and the only path that starts billing. */}
        {!isProvider && visit.arrival_claimed_at && !visit.arrival_confirmed_at && (
          <div className="mt-6 rounded-xl border border-brand-100 bg-brand-50 p-4">
            <h2 className="text-sm font-bold text-brand-800">{t.confirmTitle}</h2>
            <p className="mt-1 text-xs leading-relaxed text-brand-700">{t.confirmBody}</p>
            <button type="button" disabled={busy} onClick={() => act(() => api.confirmArrival(visitId))} className="btn-primary mt-4">
              {t.confirm}
            </button>
          </div>
        )}

        {isProvider && (
          <div className="mt-6 flex flex-wrap items-end gap-3 border-t border-neutral-100 pt-5">
            <div>
              <label htmlFor="eta" className="label">{t.etaLabel}</label>
              <input id="eta" type="number" min={0} max={240} className="field w-28" value={eta} onChange={(e) => setEta(e.target.value)} />
            </div>
            <button type="button" disabled={busy} onClick={() => act(() => api.setDepartureEta(visitId, Number(eta)))} className="btn-secondary !py-2.5">{t.etaSave}</button>
            <button type="button" disabled={busy} onClick={() => act(() => api.departVisit(visitId))} className="btn-secondary !py-2.5">{t.departedBtn}</button>
            <button type="button" disabled={busy} onClick={() => act(() => api.arriveVisit(visitId))} className="btn-primary !py-2.5">{t.arriveBtn}</button>
            <button type="button" disabled={busy} onClick={() => act(() => api.completeVisit(visitId))} className="btn-primary !py-2.5">{t.completeBtn}</button>
          </div>
        )}
      </section>

      <div className="grid gap-5 lg:grid-cols-2">
        <section className="card p-6">
          <h2 className="text-lg font-bold text-navy">{t.chat}</h2>
          <ul className="mt-4 max-h-64 space-y-2 overflow-y-auto">
            {messages.length === 0 && <li className="text-sm text-neutral-500">{t.noMessages}</li>}
            {messages.map((m, i) => (
              <li key={i} className={`rounded-xl px-3 py-2 text-sm ${m.sender_role === 'customer' ? 'bg-brand-50 text-brand-900' : 'bg-neutral-50 text-neutral-700'}`}>
                <span className="block text-2xs text-neutral-400">{m.sender_role}</span>
                {m.body}
              </li>
            ))}
          </ul>
          <div className="mt-4 flex gap-2">
            <input className="field" placeholder={t.messagePlaceholder} value={chatText} onChange={(e) => setChatText(e.target.value)} />
            <button type="button" disabled={busy} onClick={send} className="btn-primary !px-5">{t.send}</button>
          </div>
        </section>

        <section className="card p-6">
          <h2 className="text-lg font-bold text-navy">{t.review}</h2>
          <p className="mt-1 text-xs text-neutral-500">{t.reviewBody}</p>
          {reviewSent ? (
            <p className="mt-5 rounded-lg bg-success-50 px-3 py-2 text-sm text-success-600">{t.reviewSent}</p>
          ) : (
            <div className="mt-5 space-y-4">
              <div>
                <label htmlFor="rating" className="label">{t.overall}</label>
                <select id="rating" className="field" value={rating} onChange={(e) => setRating(Number(e.target.value))}>
                  {[5, 4, 3, 2, 1].map((n) => <option key={n} value={n}>{'★'.repeat(n)}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="comment" className="label">{t.comment}</label>
                <textarea id="comment" rows={3} className="field" value={comment} onChange={(e) => setComment(e.target.value)} />
              </div>
              <button type="button" disabled={busy} onClick={submitReview} className="btn-primary">{t.submitReview}</button>
            </div>
          )}
        </section>
      </div>
    </div>
  );
}