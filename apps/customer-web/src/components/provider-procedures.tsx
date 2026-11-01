'use client';

import { useCallback, useEffect, useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';

const copy = {
  ar: {
    title: 'توثيق إجراءات الزيارة',
    code: 'رمز الإجراء',
    nameAr: 'الاسم بالعربية',
    nameEn: 'الاسم بالإنجليزية',
    notes: 'ملاحظات',
    minutes: 'الدقائق',
    add: 'إضافة إجراء',
    correct: 'تصحيح',
    reason: 'سبب التصحيح',
    handover: 'تسليم الزيارة',
    summary: 'ملخص التسليم',
    to: 'إلى ممارس (اختياري)',
    save: 'حفظ',
    no: 'لم تُوثق إجراءات بعد',
    signIn: 'سجّل الدخول أولًا',
  },
  en: {
    title: 'Visit procedure documentation',
    code: 'Procedure code',
    nameAr: 'Arabic name',
    nameEn: 'English name',
    notes: 'Notes',
    minutes: 'Minutes',
    add: 'Add procedure',
    correct: 'Correct',
    reason: 'Correction reason',
    handover: 'Visit handover',
    summary: 'Handover summary',
    to: 'To professional (optional)',
    save: 'Save',
    no: 'No procedures documented yet',
    signIn: 'Sign in first',
  },
};

type Procedure = {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  notes: string | null;
  minutes: number | null;
  source: string;
};

export function ProviderProcedures({ locale, visitId }: { locale: Locale; visitId: string }) {
  const t = copy[locale];
  const [rows, setRows] = useState<Procedure[]>([]);
  const [form, setForm] = useState({ code: '', name_ar: '', name_en: '', notes: '', minutes: '' });
  const [handover, setHandover] = useState({ summary: '', to: '' });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    const r = await api.visitProcedures(visitId);
    if (r.ok) setRows(r.data.data);
    else setError(r.message);
  }, [visitId]);

  useEffect(() => {
    if (getToken()) void load();
  }, [load]);

  async function add(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError('');
    const r = await api.addVisitProcedure(visitId, {
      ...form,
      minutes: form.minutes ? Number(form.minutes) : undefined,
      source: 'added',
    });
    setBusy(false);
    if (!r.ok) {
      setError(r.message);
      return;
    }
    setForm({ code: '', name_ar: '', name_en: '', notes: '', minutes: '' });
    await load();
  }

  async function correct(row: Procedure) {
    const notes = window.prompt(t.notes, row.notes ?? '');
    if (notes === null) return;
    const reason = window.prompt(t.reason);
    if (!reason) return;
    setBusy(true);
    const r = await api.correctVisitProcedure(visitId, row.public_id, notes, reason);
    setBusy(false);
    if (!r.ok) setError(r.message);
    else await load();
  }

  async function submitHandover(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    const r = await api.submitHandover(visitId, handover.summary, handover.to || undefined);
    setBusy(false);
    if (!r.ok) setError(r.message);
    else setHandover({ summary: '', to: '' });
  }

  if (!getToken()) {
    return <div className="card p-8 text-center text-sm text-neutral-500">{t.signIn}</div>;
  }

  return (
    <div className="space-y-6" dir={locale === 'ar' ? 'rtl' : 'ltr'}>
      <header>
        <h1 className="text-2xl font-extrabold text-navy">{t.title}</h1>
        {error && <p className="mt-3 rounded-lg bg-coral-50 p-3 text-sm text-coral-700">{error}</p>}
      </header>

      <section className="card p-6">
        <ul className="space-y-3">
          {rows.map((r) => (
            <li key={r.public_id} className="rounded-xl border border-neutral-200 p-4">
              <div className="flex flex-wrap justify-between gap-2">
                <b className="text-navy">{locale === 'ar' ? r.name_ar : r.name_en}</b>
                <code className="text-xs text-neutral-500">{r.code}</code>
              </div>
              <p className="mt-2 text-sm text-neutral-600">
                {r.notes || '—'} · {r.minutes ?? '—'} min
              </p>
              <button className="mt-3 btn-secondary !py-1.5 !text-xs" disabled={busy} onClick={() => correct(r)}>
                {t.correct}
              </button>
            </li>
          ))}
        </ul>
        {rows.length === 0 && <p className="text-sm text-neutral-500">{t.no}</p>}

        <form onSubmit={add} className="mt-6 grid gap-3 border-t border-neutral-100 pt-5 sm:grid-cols-2">
          {(['code', 'name_ar', 'name_en', 'minutes'] as const).map((key) => (
            <input
              key={key}
              required={key !== 'minutes'}
              type={key === 'minutes' ? 'number' : 'text'}
              className="field"
              placeholder={key === 'code' ? t.code : key === 'name_ar' ? t.nameAr : key === 'name_en' ? t.nameEn : t.minutes}
              value={form[key]}
              onChange={(e) => setForm({ ...form, [key]: e.target.value })}
            />
          ))}
          <textarea
            className="field sm:col-span-2"
            placeholder={t.notes}
            value={form.notes}
            onChange={(e) => setForm({ ...form, notes: e.target.value })}
          />
          <button className="btn-primary sm:col-span-2" disabled={busy}>
            {t.add}
          </button>
        </form>
      </section>

      <section className="card p-6">
        <h2 className="text-lg font-bold text-navy">{t.handover}</h2>
        <form onSubmit={submitHandover} className="mt-4 grid gap-3">
          <textarea
            required
            className="field"
            rows={5}
            placeholder={t.summary}
            value={handover.summary}
            onChange={(e) => setHandover({ ...handover, summary: e.target.value })}
          />
          <input
            className="field"
            placeholder={t.to}
            value={handover.to}
            onChange={(e) => setHandover({ ...handover, to: e.target.value })}
          />
          <button className="btn-primary" disabled={busy}>
            {t.save}
          </button>
        </form>
      </section>
    </div>
  );
}