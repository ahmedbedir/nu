'use client';

import Link from 'next/link';
import { useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const copy = {
  ar: {
    title: 'التسجيل المهني',
    intro: 'يبدأ الحساب بحالة «قيد المراجعة» ولا يستقبل أي طلب قبل التحقق من الترخيص.',
    profession: 'المهنة', nurse: 'تمريض', care: 'مساعد رعاية', lab: 'فني مختبر',
    name: 'الاسم الظاهر', gender: 'الجنس', male: 'ذكر', female: 'أنثى',
    submit: 'إرسال للمراجعة', signIn: 'سجّل الدخول أولًا',
    done: 'تم إنشاء الملف المهني، وأضف ترخيصك من لوحة الممارس.',
    goto: 'لوحة الممارس', notice: 'لن تصلك أي عروض حتى يتم اعتماد ترخيصك وخدماتك.',
  },
  en: {
    title: 'Professional onboarding',
    intro: 'The profile starts as "pending review" and receives no requests until the licence is verified.',
    profession: 'Profession', nurse: 'Nurse', care: 'Care assistant', lab: 'Lab technician',
    name: 'Display name', gender: 'Gender', male: 'Male', female: 'Female',
    submit: 'Submit for review', signIn: 'Sign in first',
    done: 'Professional profile created. Add your licence from the dashboard.',
    goto: 'Provider dashboard', notice: 'You will receive no offers until your licence and services are approved.',
  },
} as const;

export function ProviderOnboarding({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const t = copy[locale];
  const [profession, setProfession] = useState('nurse');
  const [name, setName] = useState('');
  const [gender, setGender] = useState<'male' | 'female'>('female');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!name.trim() || busy) return;
    setBusy(true);
    setError(null);
    const res = await api.providerOnboard(profession, name.trim(), gender);
    setBusy(false);
    if (!res.ok) {
      setError(res.message);
      return;
    }
    setDone(true);
  }

  if (!getToken()) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  if (done) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <div className="mx-auto grid h-12 w-12 place-items-center rounded-full bg-success-500 text-white">✓</div>
        <p className="mt-5 text-sm text-neutral-600">{t.done}</p>
        <p className="mt-2 text-xs text-neutral-400">{t.notice}</p>
        <Link href={`/${locale}/provider`} className="btn-primary mt-6">{t.goto}</Link>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-2xl">
      <h1 className="text-3xl font-extrabold text-navy">{t.title}</h1>
      <p className="mt-2 text-sm text-neutral-600">{t.intro}</p>

      <form onSubmit={submit} className="card mt-8 grid gap-4 p-6 sm:grid-cols-2">
        <div>
          <label htmlFor="p-prof" className="label">{t.profession}</label>
          <select id="p-prof" className="field" value={profession} onChange={(e) => setProfession(e.target.value)}>
            <option value="nurse">{t.nurse}</option>
            <option value="care_assistant">{t.care}</option>
            <option value="lab_technician">{t.lab}</option>
          </select>
        </div>
        <div>
          <label htmlFor="p-name" className="label">{t.name}</label>
          <input id="p-name" required className="field" value={name} onChange={(e) => setName(e.target.value)} />
        </div>
        <div className="sm:col-span-2">
          <label htmlFor="p-gender" className="label">{t.gender}</label>
          <select id="p-gender" className="field" value={gender} onChange={(e) => setGender(e.target.value as 'male' | 'female')}>
            <option value="female">{t.female}</option>
            <option value="male">{t.male}</option>
          </select>
        </div>
        {error && <p className="sm:col-span-2 rounded-lg bg-coral-50 px-3 py-2 text-sm text-coral-700">{error}</p>}
        <button type="submit" disabled={busy} className="btn-primary sm:col-span-2">{busy ? dict.common.loading : t.submit}</button>
      </form>
    </div>
  );
}