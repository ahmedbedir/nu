'use client';

import Link from 'next/link';
import { useEffect, useRef, useState } from 'react';
import { api, getToken } from '@/lib/api';
import type { Locale } from '@/lib/i18n';
import type { Dictionary } from '@/messages/ar';

const HOLD_MS = 3000;
const COUNTDOWN_S = 5;

const copy = {
  ar: {
    title: 'الاستغاثة SOS',
    intro: 'اضغط مطوّلًا لبدء الاستغاثة. ستُرسل مباشرة لغرفة العمليات المناوبة على مدار الساعة.',
    hold: 'اضغط مطوّلًا ٣ ثوانٍ',
    holding: 'استمر بالضغط…',
    countdown: 'سيتم الإرسال خلال',
    cancel: 'إلغاء',
    sending: 'جارٍ الإرسال…',
    sent: 'تم إرسال البلاغ إلى غرفة العمليات',
    smsFailed: 'تعذر تأكيد تسليم رسالة SMS — استخدم الاتصال المباشر',
    offline: 'لا يوجد اتصال — اتصل مباشرة بأرقام الطوارئ',
    call: 'اتصال مباشر بالطوارئ',
    notAmbulance: 'المنصة ليست خدمة إسعاف ولا بديلًا عن أرقام الطوارئ الرسمية.',
    signIn: 'سجّل الدخول لاستخدام الاستغاثة',
    ackNote: 'الإرسال لا يعني الاستلام؛ ستظهر حالة الاستلام عندما يؤكدها موظف العمليات.',
  },
  en: {
    title: 'SOS emergency',
    intro: 'Press and hold to raise an alert. It goes straight to the staffed operations desk, 24/7.',
    hold: 'Hold for 3 seconds',
    holding: 'Keep holding…',
    countdown: 'Sending in',
    cancel: 'Cancel',
    sending: 'Sending…',
    sent: 'Alert delivered to the operations desk',
    smsFailed: 'SMS delivery could not be confirmed — use a direct call',
    offline: 'No connection — call the emergency number directly',
    call: 'Call emergency services',
    notAmbulance: 'This platform is not an ambulance service and does not replace official emergency numbers.',
    signIn: 'Sign in to use SOS',
    ackNote: 'Sent is not the same as acknowledged; the acknowledged state appears once an operator confirms.',
  },
} as const;

export function SosPanel({ locale, dict }: { locale: Locale; dict: Dictionary }) {
  const t = copy[locale];
  const [token, setToken] = useState<string | null>(null);
  const [phase, setPhase] = useState<'idle' | 'holding' | 'countdown' | 'sending' | 'sent' | 'error'>('idle');
  const [remaining, setRemaining] = useState(COUNTDOWN_S);
  const [message, setMessage] = useState<string | null>(null);
  const holdTimer = useRef<number | null>(null);
  const countdownTimer = useRef<number | null>(null);

  useEffect(() => {
    setToken(getToken());
    return () => {
      if (holdTimer.current) window.clearTimeout(holdTimer.current);
      if (countdownTimer.current) window.clearInterval(countdownTimer.current);
    };
  }, []);

  function startHold() {
    if (phase !== 'idle' && phase !== 'error') return;
    setPhase('holding');
    holdTimer.current = window.setTimeout(() => beginCountdown(), HOLD_MS);
  }

  function cancelHold() {
    if (holdTimer.current) window.clearTimeout(holdTimer.current);
    if (phase === 'holding') setPhase('idle');
  }

  function beginCountdown() {
    setPhase('countdown');
    setRemaining(COUNTDOWN_S);
    countdownTimer.current = window.setInterval(() => {
      setRemaining((value) => {
        if (value <= 1) {
          if (countdownTimer.current) window.clearInterval(countdownTimer.current);
          void send();
          return 0;
        }
        return value - 1;
      });
    }, 1000);
  }

  function cancelCountdown() {
    if (countdownTimer.current) window.clearInterval(countdownTimer.current);
    setPhase('idle');
    setMessage(null);
  }

  async function send() {
    setPhase('sending');

    if (!navigator.onLine) {
      setPhase('error');
      setMessage(t.offline);
      return;
    }

    let coords: { latitude?: number; longitude?: number } = {};
    if (navigator.geolocation) {
      coords = await new Promise((resolve) => {
        navigator.geolocation.getCurrentPosition(
          (pos) => resolve({ latitude: pos.coords.latitude, longitude: pos.coords.longitude }),
          () => resolve({}),
          { timeout: 5000 },
        );
      });
    }

    const res = await api.raiseSos({ reporter_role: 'customer', ...coords });

    if (!res.ok) {
      setPhase('error');
      setMessage(res.message);
      return;
    }

    setPhase('sent');
    setMessage(res.data.sms_delivered === false ? t.smsFailed : null);
  }

  if (!token) {
    return (
      <div className="card mx-auto max-w-lg p-10 text-center">
        <p className="text-sm text-neutral-500">{t.signIn}</p>
        <Link href={`/${locale}/login`} className="btn-primary mt-5">{dict.nav.login}</Link>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-xl">
      <h1 className="text-3xl font-extrabold text-navy">{t.title}</h1>
      <p className="mt-2 text-sm text-neutral-600">{t.intro}</p>

      <div className="card mt-8 p-8 text-center">
        {phase === 'countdown' ? (
          <>
            <p className="text-sm font-semibold text-coral-600">{t.countdown} {remaining}</p>
            <div className="mx-auto mt-4 grid h-32 w-32 place-items-center rounded-full bg-coral-500 text-4xl font-extrabold text-white">
              {remaining}
            </div>
            <button type="button" onClick={cancelCountdown} className="btn-secondary mt-6">{t.cancel}</button>
          </>
        ) : phase === 'sent' ? (
          <>
            <div className="mx-auto grid h-16 w-16 place-items-center rounded-full bg-success-500 text-2xl text-white">✓</div>
            <p className="mt-4 text-sm font-semibold text-success-600">{t.sent}</p>
            <p className="mt-2 text-xs text-neutral-500">{t.ackNote}</p>
            {message && <p className="mt-3 rounded-lg bg-coral-50 px-3 py-2 text-xs text-coral-700">{message}</p>}
            <a href="tel:123" className="btn-danger mt-6 inline-flex">{t.call}</a>
          </>
        ) : phase === 'sending' ? (
          <p className="text-sm font-semibold text-navy">{t.sending}</p>
        ) : (
          <>
            <button
              type="button"
              onPointerDown={startHold}
              onPointerUp={cancelHold}
              onPointerLeave={cancelHold}
              className={`mx-auto grid h-40 w-40 select-none place-items-center rounded-full text-sm font-extrabold text-white transition-transform ${
                phase === 'holding' ? 'scale-95 bg-coral-600' : 'animate-pulse-ring bg-coral-500'
              }`}
              aria-label={t.hold}
            >
              {phase === 'holding' ? t.holding : t.hold}
            </button>
            {phase === 'error' && message && (
              <p className="mt-5 rounded-lg bg-coral-50 px-3 py-2 text-sm text-coral-700">{message}</p>
            )}
            {phase === 'error' && (
              <a href="tel:123" className="btn-danger mt-4 inline-flex">{t.call}</a>
            )}
          </>
        )}
      </div>

      <p className="mt-6 rounded-xl border border-coral-100 bg-coral-50 px-4 py-3 text-xs font-medium text-coral-700">
        {t.notAmbulance}
      </p>
    </div>
  );
}