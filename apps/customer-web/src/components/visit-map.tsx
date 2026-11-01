import type { Locale } from '@/lib/i18n';

const copy = {
  ar: {
    title: 'مخطط حالة الزيارة',
    provider: 'الممارس',
    destination: 'عنوان الزيارة',
    note: 'المخطط لا يستبدل مزود الخرائط المعتمد ولا يعرض إحداثيات دقيقة.',
  },
  en: {
    title: 'Visit status map',
    provider: 'Professional',
    destination: 'Visit address',
    note: 'This schematic does not replace an approved map provider or expose exact coordinates.',
  },
};

export function VisitMap({
  locale,
  state,
  departed,
  arrived,
}: {
  locale: Locale;
  state: string;
  departed: boolean;
  arrived: boolean;
}) {
  const t = copy[locale];
  return (
    <section className="card p-6" dir={locale === 'ar' ? 'rtl' : 'ltr'}>
      <h2 className="text-lg font-bold text-navy">{t.title}</h2>
      <div className="relative mt-4 h-48 overflow-hidden rounded-xl border border-neutral-200 bg-[#eef6fc]">
        <div className="absolute inset-0 opacity-50 [background-image:linear-gradient(#cfe2f1_1px,transparent_1px),linear-gradient(90deg,#cfe2f1_1px,transparent_1px)] [background-size:28px_28px]" />
        <div className="absolute left-[18%] top-[24%] h-3 w-3 rounded-full bg-brand-600 ring-8 ring-brand-100">
          <span className="sr-only">{t.provider}</span>
        </div>
        <div className="absolute bottom-[25%] right-[18%] h-3 w-3 rounded-full bg-coral-500 ring-8 ring-coral-100">
          <span className="sr-only">{t.destination}</span>
        </div>
        <div className="absolute left-[22%] right-[22%] top-1/2 border-t-2 border-dashed border-brand-300" />
        <span className="absolute bottom-3 left-3 rounded-md bg-white/90 px-2 py-1 text-2xs text-neutral-600">
          {departed ? (arrived ? t.destination : state) : t.provider}
        </span>
      </div>
      <p className="mt-3 text-2xs leading-relaxed text-neutral-500">{t.note}</p>
    </section>
  );
}