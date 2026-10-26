import { notFound } from 'next/navigation';
import { AccountNav } from '@/components/account-nav';
import { SupportCenter } from '@/components/support-center';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function SupportPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;
  const t = getDictionary(l);

  return (
    <div className="container-page py-10">
      <h1 className="text-3xl font-extrabold text-navy">{l === 'ar' ? 'الدعم والشكاوى' : 'Support & complaints'}</h1>
      <p className="mt-2 text-sm text-neutral-600">
        {l === 'ar'
          ? 'كل شكوى مرتبطة بحجز وأدلة، وتُصعّد للنزاعات المالية أو السريرية حسب نوعها.'
          : 'Every complaint links to a booking and evidence, and escalates to finance or clinical review as needed.'}
      </p>
      <div className="mt-8"><AccountNav locale={l} active="support" /></div>
      <SupportCenter locale={l} dict={t} />
    </div>
  );
}