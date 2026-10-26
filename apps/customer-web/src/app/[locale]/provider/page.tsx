import { notFound } from 'next/navigation';
import { ProviderDashboard } from '@/components/provider-dashboard';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function ProviderPage({ params }: { params: Promise<{ locale: string }> }) {
  const { locale } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;

  return (
    <div className="container-page py-10">
      <ProviderDashboard locale={l} dict={getDictionary(l)} />
    </div>
  );
}