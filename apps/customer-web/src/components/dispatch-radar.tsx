'use client';

import type { Locale } from '@/lib/i18n';

const copy = {
  ar: {
    searching: 'جاري البحث الآمن',
    waiting: 'تم إرسال الطلب للمؤهلين',
    note: 'عرض تخطيطي؛ لا يعرض مواقع أو هويات دقيقة قبل القبول.',
    candidates: 'مرشحون مؤهلون',
    offers: 'عروض أُرسلت',
  },
  en: {
    searching: 'Secure matching in progress',
    waiting: 'Request sent to eligible professionals',
    note: 'Schematic view; exact locations and identities stay hidden before acceptance.',
    candidates: 'Eligible candidates',
    offers: 'Offers sent',
  },
};

export function DispatchRadar({
  locale,
  stage,
  candidates = 0,
  offers = 0,
}: {
  locale: Locale;
  stage: 'search' | 'waiting';
  candidates?: number;
  offers?: number;
}) {
  const t = copy[locale];
  return (
    <div
      className="mx-auto mt-8 max-w-md rounded-2xl border border-brand-100 bg-brand-50/50 p-5 text-start"
      dir={locale === 'ar' ? 'rtl' : 'ltr'}
    >
      <div className="relative mx-auto grid h-44 w-44 place-items-center overflow-hidden rounded-full border border-brand-200 bg-white">
        <span className="absolute h-32 w-32 rounded-full border border-brand-100" />
        <span className="absolute h-20 w-20 rounded-full border border-brand-100" />
        <span className="absolute h-2 w-2 rounded-full bg-brand-600 shadow-[0_0_0_8px_rgba(18,103,178,.12)]" />
        <span className="radar-sweep absolute inset-0 origin-center bg-[conic-gradient(from_0deg,transparent_0deg,rgba(18,103,178,.16)_35deg,transparent_70deg)]" />
        <span className="absolute left-[25%] top-[28%] h-2 w-2 rounded-full bg-success-500" />
        <span className="absolute right-[24%] top-[57%] h-2 w-2 rounded-full bg-success-500" />
        <span className="absolute bottom-[22%] left-[42%] h-2 w-2 rounded-full bg-brand-400" />
      </div>
      <p className="mt-4 text-center text-sm font-bold text-navy">{stage === 'search' ? t.searching : t.waiting}</p>
      <div className="mt-3 grid grid-cols-2 gap-2 text-center text-xs">
        <div className="rounded-lg bg-white p-2">
          <b className="block text-lg text-navy">{candidates}</b>
          {t.candidates}
        </div>
        <div className="rounded-lg bg-white p-2">
          <b className="block text-lg text-navy">{offers}</b>
          {t.offers}
        </div>
      </div>
      <p className="mt-3 text-center text-2xs leading-relaxed text-neutral-500">{t.note}</p>
      <style jsx>{`@keyframes sweep { to { transform: rotate(360deg); } } .radar-sweep { animation: sweep 2.8s linear infinite; }`}</style>
    </div>
  );
}