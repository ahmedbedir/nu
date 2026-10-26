import { notFound } from 'next/navigation';
import { AccountNav } from '@/components/account-nav';
import { AccountLists } from '@/components/account-lists';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function InvoicesPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;
  const t = getDictionary(l);

  return (
    <div className="container-page py-10">
      <h1 className="text-3xl font-extrabold text-navy">{l === 'ar' ? 'الفواتير' : 'Invoices'}</h1>
      <p className="mt-2 text-sm text-neutral-600">
        {l === 'ar'
          ? 'الفاتورة تعرض بنودها كما سُجلت في الدفتر. الدفع النقدي لا يُعتبر مسددًا إلا بتأكيد الطرفين.'
          : 'Each invoice shows its recorded ledger lines. Cash is settled only when both parties attest.'}
      </p>
      <div className="mt-8"><AccountNav locale={l} active="invoices" /></div>
      <AccountLists locale={l} dict={t} kind="invoices" />
    </div>
  );
}