import { notFound } from 'next/navigation';
import { LiveVisit } from '@/components/live-visit';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

export const dynamic = 'force-dynamic';

export default async function VisitDetailPage({
  params,
}: {
  params: Promise<{ locale: string; visitId: string }>;
}) {
  const { locale, visitId } = await params;
  if (!isLocale(locale)) notFound();
  const l = locale as Locale;

  return (
    <div className="container-page py-10">
      <LiveVisit locale={l} dict={getDictionary(l)} visitId={visitId} />
    </div>
  );
}