'use client';

import { useEffect, useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const copy = {
  ar: {
    title: 'فتح شكوى أو طلب دعم',
    subject: 'الموضوع', description: 'التفاصيل', category: 'النوع',
    categories: { general: 'عام', clinical: 'سريري', financial: 'مالي', safety: 'سلامة', privacy: 'خصوصية' },
    submit: 'إرسال', sent: 'تم إنشاء التذكرة', tickets: 'تذاكري',
    empty: 'لا توجد تذاكر', signIn: 'سجّل الدخول لفتح تذكرة',
  },
  en: {
    title: 'Open a support ticket',
    subject: 'Subject', description: 'Details', category: 'Category',
    categories: { general: 'General', clinical: 'Clinical', financial: 'Financial', safety: 'Safety', privacy: 'Privacy' },
    submit: 'Send', sent: 'Ticket created', tickets: 'My tickets',
    empty: 'No tickets', signIn: 'Sign in to open a ticket',
  },
} as const;

export function SupportCenter({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const t = copy[locale];
  const [token, setToken] = useState<string | null>(null);
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [category, setCategory] = useState('general');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [tickets, setTickets] = useState<any[]>([]);

  useEffect(() => {
    const t0 = getToken();
    setToken(t0);
    if (!t0) return;
    void (async () => {
      const res = await api.supportTickets();
      if (res.ok) setTickets(res.data.data);
    })();
  }, []);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!subject.trim() || !description.trim() || busy) return;
    setBusy(true);
    setMessage(null);
    const res = await api.createSupportTicket({ subject, description, category });
    setBusy(false);
    if (!res.ok) {
      setMessage(res.message);
      return;
    }
    setMessage(t.sent);
    setSubject('');
    setDescription('');
    const list = await api.supportTickets();
    if (list.ok) setTickets(list.data.data);
  }

  if (!token) {
    return <div className="card p-10 text-center"><p className="text-sm text-neutral-500">{t.signIn}</p></div>;
  }

  return (
    <div className="grid gap-6 lg:grid-cols-2">
      <form onSubmit={submit} className="card p-6">
        <h2 className="text-lg font-bold text-navy">{t.title}</h2>
        <div className="mt-5 grid gap-4">
          <div>
            <label htmlFor="s-subject" className="label">{t.subject}</label>
            <input id="s-subject" required className="field" value={subject} onChange={(e) => setSubject(e.target.value)} />
          </div>
          <div>
            <label htmlFor="s-cat" className="label">{t.category}</label>
            <select id="s-cat" className="field" value={category} onChange={(e) => setCategory(e.target.value)}>
              {Object.entries(t.categories).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
            </select>
          </div>
          <div>
            <label htmlFor="s-desc" className="label">{t.description}</label>
            <textarea id="s-desc" required rows={4} className="field" value={description} onChange={(e) => setDescription(e.target.value)} />
          </div>
        </div>
        {message && <p className="mt-4 rounded-lg bg-success-50 px-3 py-2 text-sm text-success-600">{message}</p>}
        <button type="submit" disabled={busy} className="btn-primary mt-5">{busy ? dict.common.loading : t.submit}</button>
      </form>

      <section className="card p-6">
        <h2 className="text-lg font-bold text-navy">{t.tickets}</h2>
        {tickets.length === 0 ? (
          <p className="mt-6 text-sm text-neutral-500">{t.empty}</p>
        ) : (
          <ul className="mt-4 divide-y divide-neutral-100">
            {tickets.map((ticket) => (
              <li key={ticket.public_id} className="py-3">
                <p className="text-sm font-semibold text-navy">{ticket.subject}</p>
                <p className="mt-1 text-xs text-neutral-500">{ticket.category} · {ticket.state}</p>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}