import { notFound } from 'next/navigation';
import { AccountNav } from '@/components/account-nav';
import { AccountLists } from '@/components/account-lists';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function SubscriptionsPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;
  const t = getDictionary(l);

  return (
    <div className="container-page py-10">
      <h1 className="text-3xl font-extrabold text-navy">{l === 'ar' ? 'الباقات والاشتراكات' : 'Plans & subscriptions'}</h1>
      <p className="mt-2 text-sm text-neutral-600">
        {l === 'ar'
          ? 'الصلاحية تبدأ من تاريخ الشراء، ولكل باقة قواعد استهلاك وإيقاف معلنة مسبقًا.'
          : 'Validity begins at purchase, and each plan has published consumption and pause rules.'}
      </p>
      <div className="mt-8"><AccountNav locale={l} active="subscriptions" /></div>
      <AccountLists locale={l} dict={t} kind="subscriptions" />
    </div>
  );
}