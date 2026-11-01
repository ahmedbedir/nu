import { notFound } from 'next/navigation';
import { ProviderProcedures } from '@/components/provider-procedures';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function ProviderProceduresPage({
  params,
}: {
  params: Promise<{ locale: string; visitId: string }>;
}) {
  const { locale, visitId } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;

  return (
    <div className="container-page max-w-3xl py-10">
      <ProviderProcedures locale={l} visitId={visitId} />
    </div>
  );
}