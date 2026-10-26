import { notFound } from 'next/navigation';
import { AccountNav } from '@/components/account-nav';
import { ConsentCenter } from '@/components/consent-center';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function ConsentPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;
  const t = getDictionary(l);

  return (
    <div className="container-page py-10">
      <h1 className="text-3xl font-extrabold text-navy">{l === 'ar' ? 'الخصوصية والموافقات' : 'Privacy & consent'}</h1>
      <p className="mt-2 text-sm text-neutral-600">
        {l === 'ar'
          ? 'كل غرض له موافقة مستقلة، ويمكن سحبها. موافقة حسابك ليست موافقة نيابة عن المريض.'
          : 'Each purpose has its own consent and can be revoked. Your account consent is not consent on a patient’s behalf.'}
      </p>
      <div className="mt-8"><AccountNav locale={l} active="consent" /></div>
      <ConsentCenter locale={l} dict={t} />
    </div>
  );
}