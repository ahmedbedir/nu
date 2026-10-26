import { notFound } from 'next/navigation';
import { AccountNav } from '@/components/account-nav';
import { AccountLists } from '@/components/account-lists';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function VisitsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;
  const t = getDictionary(l);

  return (
    <div className="container-page py-10">
      <h1 className="text-3xl font-extrabold text-navy">{l === 'ar' ? 'الزيارات' : 'Visits'}</h1>
      <p className="mt-2 text-sm text-neutral-600">
        {l === 'ar'
          ? 'كل زيارة تبدأ فقط بعد تأكيد الطرفين للوصول، ويُحسب الوقت من لحظة التأكيد.'
          : 'A visit starts only after both parties confirm arrival; time is billed from that moment.'}
      </p>
      <div className="mt-8"><AccountNav locale={l} active="visits" /></div>
      <AccountLists locale={l} dict={t} kind="visits" />
    </div>
  );
}