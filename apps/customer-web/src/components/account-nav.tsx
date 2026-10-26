import Link from 'next/link';
import { notFound } from 'next/navigation';
import { getDictionary } from '@/lib/dictionary';
import { isLocale, type Locale } from '@/lib/i18n';

/** Shared secondary navigation for the signed-in account area. */
export function AccountNav({ locale, active }: { locale: Locale; active: string }) {
  const ar = locale === 'ar';
  const items = [
    { id: 'patients', href: `/${locale}/patients`, label: ar ? 'المرضى' : 'Patients' },
    { id: 'visits', href: `/${locale}/visits`, label: ar ? 'الزيارات' : 'Visits' },
    { id: 'invoices', href: `/${locale}/invoices`, label: ar ? 'الفواتير' : 'Invoices' },
    { id: 'subscriptions', href: `/${locale}/subscriptions`, label: ar ? 'الباقات' : 'Plans' },
    { id: 'support', href: `/${locale}/support`, label: ar ? 'الدعم' : 'Support' },
  ];

  return (
    <nav className="mb-8 flex flex-wrap gap-2 border-b border-neutral-200 pb-3" aria-label={ar ? 'حسابي' : 'My account'}>
      {items.map((item) => (
        <Link
          key={item.id}
          href={item.href}
          aria-current={active === item.id ? 'page' : undefined}
          className={`rounded-lg px-3 py-1.5 text-sm font-medium transition-colors ${
            active === item.id ? 'bg-brand-500 text-white' : 'text-neutral-600 hover:bg-brand-50 hover:text-brand-700'
          }`}
        >
          {item.label}
        </Link>
      ))}
    </nav>
  );
}

export function requireLocale(locale: string) {
  if (!isLocale(locale)) notFound();
  return locale as Locale;
}