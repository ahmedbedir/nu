<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import {
  api,
  backOffice,
  getToken,
  openOperationsStream,
  setToken,
  type AuditRow,
  type CoverageRow,
  type DisputeRow,
  type NotificationRow,
  type PayoutBatchRow,
  type PrivacyRow,
  type Queues,
  type RefundRow,
  type ReviewRow,
  type StreamEvent,
  type TicketRow,
} from './lib/api';

type Locale = 'ar' | 'en';

const locale = ref<Locale>('ar');
const ar = computed(() => locale.value === 'ar');
const dir = computed(() => (ar.value ? 'rtl' : 'ltr'));

onMounted(() => {
  document.documentElement.lang = locale.value;
  document.documentElement.dir = dir.value;
});

function toggleLocale() {
  locale.value = ar.value ? 'en' : 'ar';
  document.documentElement.lang = locale.value;
  document.documentElement.dir = dir.value;
}

/* ---------- auth ---------- */
const phone = ref('');
const code = ref('');
const stage = ref<'phone' | 'code'>('phone');
const devCode = ref<string | null>(null);
const authError = ref<string | null>(null);
const busy = ref(false);
const signedIn = ref(false);

onMounted(async () => {
  if (getToken()) {
    const me = await api.me();
    signedIn.value = me.ok;
    if (me.ok) {
      connectStream();
      void loadQueues();
    }
  }
});

async function sendCode() {
  busy.value = true;
  authError.value = null;
  const res = await api.requestOtp(phone.value);
  busy.value = false;
  if (!res.ok) {
    authError.value = ar.value ? 'تعذّر إرسال الرمز' : 'Could not send the code';
    return;
  }
  devCode.value = res.data?.dev_code ?? null;
  if (devCode.value) code.value = devCode.value;
  stage.value = 'code';
}

async function verify() {
  busy.value = true;
  authError.value = null;
  const res = await api.verifyOtp(phone.value, code.value);
  busy.value = false;
  if (!res.ok) {
    authError.value = ar.value ? 'الرمز غير صحيح' : 'Incorrect code';
    return;
  }
  setToken(res.data!.token);
  signedIn.value = true;
  connectStream();
  void loadQueues();
}

onUnmounted(() => {
  disconnectStream();
});

/* ---------- health ---------- */
const health = ref<'unknown' | 'ok' | 'degraded'>('unknown');
onMounted(async () => {
  const res = await api.health();
  health.value = res.ok ? 'ok' : 'degraded';
});

/* ---------- operations data ----------
 * There is no live feed wired to this screen yet, so it renders an explicit
 * empty state instead of inventing bookings or alarms.
 */
/* ---------- live operations stream ---------- */
const streamState = ref<'idle' | 'connecting' | 'open' | 'error' | 'closed'>('idle');
const events = ref<StreamEvent[]>([]);
let closeStream: (() => void) | null = null;

const sosOpen = computed(
  () => events.value.filter((e) => e.kind === 'sos' && e.state !== 'closed').length,
);

const kpis = computed(() => [
  { key: 'active', label: ar.value ? 'زيارات جارية' : 'Active visits', value: String(events.value.filter((e) => e.to_state === 'in_session').length) },
  { key: 'waiting', label: ar.value ? 'بحث قيد الانتظار' : 'Searches waiting', value: String(events.value.filter((e) => e.to_state === 'searching').length) },
  { key: 'online', label: ar.value ? 'أحداث اليوم' : 'Events today', value: String(events.value.length) },
  { key: 'sos', label: ar.value ? 'استغاثات مفتوحة' : 'Open SOS', value: String(sosOpen.value) },
]);

/* ---------- back-office queues ---------- */
const queues = ref<Queues | null>(null);
const queueError = ref<string | null>(null);
const actionBusy = ref(false);

async function loadQueues() {
  const res = await api.queues();
  if (res.ok && res.data) {
    queues.value = res.data.queues;
    queueError.value = null;
  } else {
    queueError.value = res.status === 403 ? t('لا تملك صلاحية لعرض الطوابير', 'You lack permission for these queues') : t('تعذر تحميل الطوابير', 'Could not load queues');
  }
}

async function runQueueAction(action: () => Promise<{ ok: boolean; status: number; message?: string }>) {
  actionBusy.value = true;
  queueError.value = null;
  const res = await action();
  actionBusy.value = false;
  if (!res.ok) {
    queueError.value = res.status === 403 ? t('لا تملك صلاحية لهذا الإجراء', 'You lack permission for this action') : (res.message ?? t('تعذر تنفيذ الإجراء', 'Could not complete the action'));
    return;
  }
  await loadQueues();
}

async function publish(publicId: string) {
  await runQueueAction(() => api.publishService(publicId, 'approved in operations review'));
}

async function suspend(publicId: string) {
  const reason = window.prompt(t('سبب التعليق (مطلوب)', 'Suspension reason (required)'));
  if (!reason) return;
  await runQueueAction(() => api.suspendService(publicId, reason));
}

async function reviewCredential(publicId: string, verdict: 'approved' | 'rejected') {
  await runQueueAction(() => api.reviewCredential(publicId, verdict));
}

/* ---------- dedicated back-office sections ---------- */
const refunds = ref<RefundRow[]>([]);
const disputes = ref<DisputeRow[]>([]);
const batches = ref<PayoutBatchRow[]>([]);
const privacyRows = ref<PrivacyRow[]>([]);
const reviewRows = ref<ReviewRow[]>([]);
const ticketRows = ref<TicketRow[]>([]);
const coverageRows = ref<CoverageRow[]>([]);
const auditRows = ref<AuditRow[]>([]);
const auditIntact = ref<boolean | null>(null);
const notificationRows = ref<NotificationRow[]>([]);
const regionRows = ref<Array<{ public_id: string; name_ar: string; name_en: string }>>([]);

const sectionBusy = ref(false);
const sectionError = ref<string | null>(null);
const sectionNotice = ref<string | null>(null);

const payoutStart = ref('');
const payoutEnd = ref('');
const coverageRegion = ref('');
const coverageService = ref('');
const coverageMinimum = ref(2);
const coverageActivate = ref(false);

const sectionTitle = computed(() => nav.value.find((n) => n.id === active.value)?.label ?? '');
const sectionCount = computed(() => {
  switch (active.value) {
    case 'finance': return String(refunds.value.length + disputes.value.length + batches.value.length);
    case 'privacy': return String(privacyRows.value.length);
    case 'reviews': return String(reviewRows.value.length);
    case 'support': return String(ticketRows.value.length);
    case 'coverage': return String(coverageRows.value.length);
    case 'audit': return String(auditRows.value.length);
    case 'notifications': return String(notificationRows.value.length);
    case 'catalog': return queues.value?.catalog ? String(queues.value.catalog.draft) : '0';
    case 'providers': return queues.value?.credentials ? String(queues.value.credentials.pending) : '0';
    default: return '';
  }
});

function note(message: string) {
  sectionNotice.value = message;
  window.setTimeout(() => {
    if (sectionNotice.value === message) sectionNotice.value = null;
  }, 4000);
}

function describeError(status: number, message?: string): string {
  if (status === 403) return t('لا تملك صلاحية لهذا القسم', 'You lack permission for this section');
  if (status === 0) return t('تعذر الاتصال بالخادم', 'Could not reach the server');
  return message || t('تعذر تنفيذ الإجراء', 'Could not complete the action');
}

async function selectSection(id: string) {
  active.value = id;
  sectionError.value = null;
  sectionNotice.value = null;
  await loadSection(id);
}

async function loadSection(id: string) {
  if (id === 'bookings') return;

  if (id === 'ops') {
    await loadQueues();
    return;
  }

  if (id === 'catalog' || id === 'providers') {
    await loadQueues();
    return;
  }

  sectionBusy.value = true;
  sectionError.value = null;

  if (id === 'finance') {
    const [r, d, b] = await Promise.all([
      backOffice.refunds(),
      backOffice.disputes(),
      backOffice.payoutBatches(),
    ]);
    const failed = [r, d, b].find((x) => !x.ok);
    if (failed) sectionError.value = describeError(failed.status, failed.message);
    refunds.value = r.data?.data ?? [];
    disputes.value = d.data?.data ?? [];
    batches.value = b.data?.data ?? [];
  } else if (id === 'privacy') {
    const res = await backOffice.privacyRequests();
    if (!res.ok) sectionError.value = describeError(res.status, res.message);
    privacyRows.value = res.data?.data ?? [];
  } else if (id === 'reviews') {
    const res = await backOffice.reviews();
    if (!res.ok) sectionError.value = describeError(res.status, res.message);
    reviewRows.value = res.data?.data ?? [];
  } else if (id === 'support') {
    const res = await backOffice.tickets();
    if (!res.ok) sectionError.value = describeError(res.status, res.message);
    ticketRows.value = res.data?.data ?? [];
  } else if (id === 'coverage') {
    const [c, reg] = await Promise.all([backOffice.coverage(), backOffice.regions()]);
    if (!c.ok) sectionError.value = describeError(c.status, c.message);
    coverageRows.value = c.data?.data ?? [];
    regionRows.value = reg.data?.data ?? [];
    if (!coverageRegion.value && regionRows.value.length) {
      coverageRegion.value = regionRows.value[0].public_id;
    }
  } else if (id === 'audit') {
    const res = await backOffice.auditEvents();
    if (!res.ok) sectionError.value = describeError(res.status, res.message);
    auditRows.value = res.data?.data ?? [];
    auditIntact.value = res.ok ? (res.data?.chain_intact ?? null) : null;
  } else if (id === 'notifications') {
    const res = await backOffice.notifications();
    if (!res.ok) sectionError.value = describeError(res.status, res.message);
    notificationRows.value = res.data?.data ?? [];
  }

  sectionBusy.value = false;
}

async function withSection(
  action: () => Promise<{ ok: boolean; status: number; message?: string }>,
  success: string,
) {
  sectionBusy.value = true;
  sectionError.value = null;
  const res = await action();
  sectionBusy.value = false;
  if (!res.ok) {
    sectionError.value = describeError(res.status, res.message);
    return;
  }
  note(success);
  await loadSection(active.value);
}

async function approveRefund(row: RefundRow) {
  let second: string | undefined;
  if (row.requires_second_approver) {
    const phone = window.prompt(
      t('رقم هاتف المعتمد الثاني (مطلوب فوق ٥٠٠ ج.م.)', 'Second approver phone (required above EGP 500)'),
    );
    if (!phone) return;
    second = phone;
  }
  await withSection(
    () => backOffice.approveRefund(row.public_id, second),
    t('تم اعتماد الاسترداد', 'Refund approved'),
  );
}

async function resolveDispute(row: DisputeRow) {
  const state = window.prompt(
    t('الحالة الجديدة: investigating / resolved / escalated', 'New state: investigating / resolved / escalated'),
    'resolved',
  );
  if (!state) return;
  const resolution = window.prompt(t('نص القرار', 'Resolution note'));
  if (!resolution) return;
  await withSection(
    () => backOffice.resolveDispute(row.public_id, state, resolution),
    t('تم تحديث النزاع', 'Dispute updated'),
  );
}

async function buildBatch() {
  if (!payoutStart.value || !payoutEnd.value) {
    sectionError.value = t('حدد بداية ونهاية الفترة', 'Choose the period start and end');
    return;
  }
  await withSection(
    () => backOffice.buildPayoutBatch(payoutStart.value, payoutEnd.value),
    t('تم إنشاء دفعة الصرف', 'Payout batch created'),
  );
}

async function approveBatch(row: PayoutBatchRow) {
  await withSection(
    () => backOffice.approvePayoutBatch(row.public_id),
    t('تم اعتماد دفعة الصرف', 'Payout batch approved'),
  );
}

async function handlePrivacy(row: PrivacyRow, state: string) {
  const resolution = window.prompt(t('ملاحظة المعالجة (اختياري)', 'Handling note (optional)')) ?? undefined;
  await withSection(
    () => backOffice.handlePrivacy(row.public_id, state, resolution),
    t('تم تحديث طلب الخصوصية', 'Privacy request updated'),
  );
}

async function moderate(row: ReviewRow, verdict: 'approved' | 'rejected') {
  await withSection(
    () => api.moderateReview(row.public_id, verdict),
    t('تم تحديث حالة التقييم', 'Review moderation saved'),
  );
}

async function updateTicket(row: TicketRow, state: string) {
  await withSection(
    () => backOffice.updateTicket(row.public_id, state),
    t('تم تحديث تذكرة الدعم', 'Support ticket updated'),
  );
}

async function runCoverageSimulation() {
  if (!coverageRegion.value || !coverageService.value) {
    sectionError.value = t('اختر المنطقة وأدخل رمز الخدمة', 'Pick a region and enter a service code');
    return;
  }
  await withSection(
    () =>
      backOffice.simulateCoverage(
        coverageRegion.value,
        coverageService.value,
        coverageMinimum.value,
        coverageActivate.value,
      ),
    coverageActivate.value
      ? t('تمت محاكاة التغطية وتفعيلها عند كفاية العرض', 'Coverage simulated and activated when supply suffices')
      : t('تمت المحاكاة دون تفعيل', 'Simulated without activation'),
  );
}

async function retryDispatch(row: NotificationRow) {
  await withSection(
    () => backOffice.retryNotification(row.public_id),
    t('أُعيد إدراج الإشعار في الطابور', 'Notification re-queued'),
  );
}

function signOut() {
  disconnectStream();
  setToken(null);
  signedIn.value = false;
  stage.value = 'phone';
  code.value = '';
  events.value = [];
  queues.value = null;
  queueError.value = null;
}

function connectStream() {
  if (closeStream) return;
  closeStream = openOperationsStream(
    (event) => {
      events.value = [event, ...events.value].slice(0, 100);
    },
    (state) => {
      streamState.value = state;
    },
  );
}

function disconnectStream() {
  closeStream?.();
  closeStream = null;
}

const nav = computed(() => [
  { id: 'ops', label: ar.value ? 'غرفة العمليات' : 'Operations room', icon: 'pulse' },
  { id: 'bookings', label: ar.value ? 'الحجوزات' : 'Bookings', icon: 'calendar' },
  { id: 'providers', label: ar.value ? 'الممارسون' : 'Professionals', icon: 'badge' },
  { id: 'catalog', label: ar.value ? 'كتالوج الخدمات' : 'Service catalog', icon: 'list' },
  { id: 'finance', label: ar.value ? 'المالية' : 'Finance', icon: 'coins' },
  { id: 'privacy', label: ar.value ? 'الخصوصية' : 'Privacy', icon: 'lock' },
  { id: 'reviews', label: ar.value ? 'التقييمات' : 'Reviews', icon: 'star' },
  { id: 'support', label: ar.value ? 'الدعم' : 'Support', icon: 'help' },
  { id: 'coverage', label: ar.value ? 'التغطية' : 'Coverage', icon: 'map' },
  { id: 'audit', label: ar.value ? 'التدقيق' : 'Audit trail', icon: 'shield' },
  { id: 'notifications', label: ar.value ? 'الإشعارات' : 'Notifications', icon: 'bell' },
]);
const active = ref('ops');

function t(arText: string, enText: string) {
  return ar.value ? arText : enText;
}
</script>

<template>
  <div class="shell" :dir="dir">
    <!-- ---------- sign in ---------- -->
    <div v-if="!signedIn" class="login">
      <div class="login-card">
        <div class="login-brand">
          <span class="logo" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
              <path d="M12 21s-7-4.35-7-10a4 4 0 0 1 7-2.65A4 4 0 0 1 19 11c0 5.65-7 10-7 10Z"
                    stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
            </svg>
          </span>
          <div>
            <h1>{{ t('غرفة العمليات', 'Operations room') }}</h1>
            <p>{{ t('هوم كير مصر · دخول الموظفين', 'HomeCare Egypt · staff access') }}</p>
          </div>
        </div>

        <form v-if="stage === 'phone'" @submit.prevent="sendCode" class="login-form">
          <label for="phone">{{ t('رقم هاتف الموظف', 'Staff phone number') }}</label>
          <input id="phone" v-model="phone" type="tel" dir="ltr" required placeholder="01012345678" />
          <button type="submit" :disabled="busy || phone.length < 10">
            {{ busy ? t('جارٍ الإرسال…', 'Sending…') : t('إرسال رمز التحقق', 'Send verification code') }}
          </button>
        </form>

        <form v-else @submit.prevent="verify" class="login-form">
          <label for="code">{{ t('رمز التحقق', 'Verification code') }}</label>
          <input id="code" v-model="code" type="text" dir="ltr" maxlength="6" required
                 class="code" placeholder="••••••" />
          <p v-if="devCode" class="dev-hint">{{ t('رمز التطوير', 'Dev code') }}: <b>{{ devCode }}</b></p>
          <button type="submit" :disabled="busy || code.length !== 6">
            {{ busy ? t('جارٍ التحقق…', 'Verifying…') : t('دخول', 'Sign in') }}
          </button>
          <button type="button" class="link" @click="stage = 'phone'">
            {{ t('تغيير الرقم', 'Change number') }}
          </button>
        </form>

        <p v-if="authError" class="error" role="alert">{{ authError }}</p>

        <p class="login-foot">
          {{ t('الدخول مسموح لأدوار العمليات المعتمدة فقط، وكل إجراء يُسجَّل في سجل التدقيق.',
               'Access is limited to approved operations roles, and every action is audited.') }}
        </p>
      </div>
    </div>

    <!-- ---------- app ---------- -->
    <template v-else>
      <aside class="sidebar">
        <div class="side-brand">
          <span class="logo" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
              <path d="M12 21s-7-4.35-7-10a4 4 0 0 1 7-2.65A4 4 0 0 1 19 11c0 5.65-7 10-7 10Z"
                    stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
            </svg>
          </span>
          <div class="side-brand-text">
            <strong>{{ t('هوم كير مصر', 'HomeCare Egypt') }}</strong>
            <small>{{ t('لوحة الإدارة', 'Admin') }}</small>
          </div>
        </div>

        <nav class="side-nav">
          <button
            v-for="item in nav"
            :key="item.id"
            :class="['side-link', { active: active === item.id }]"
            @click="selectSection(item.id)"
          >
            <span class="side-dot" aria-hidden="true" />
            {{ item.label }}
          </button>
        </nav>

        <div class="side-foot">
          <span :class="['health', health]">
            <span class="health-dot" aria-hidden="true" />
            {{ health === 'ok' ? t('الخدمة متصلة', 'Service connected')
                              : health === 'degraded' ? t('الخدمة متعطلة', 'Service degraded')
                              : t('جارٍ الفحص…', 'Checking…') }}
          </span>
          <button class="link" @click="signOut">{{ t('تسجيل الخروج', 'Sign out') }}</button>
        </div>
      </aside>

      <main class="main">
        <header class="topbar">
          <div>
            <h1>{{ t('غرفة العمليات', 'Operations room') }}</h1>
            <p>{{ t('نظرة لحظية على الطلبات والزيارات والاستغاثات', 'Live view of requests, visits and SOS') }}</p>
          </div>
          <button class="locale" @click="toggleLocale">{{ ar ? 'English' : 'العربية' }}</button>
        </header>

        <!-- SOS strip: highest priority, always visible, never colour-only -->
        <section class="sos-strip" :class="{ calm: sosOpen === 0 }">
          <div class="sos-icon" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none">
              <path d="M12 4v16M4 12h16" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
            </svg>
          </div>
          <div class="sos-copy">
            <strong>{{ t('استغاثات مفتوحة', 'Open SOS incidents') }}: {{ sosOpen }}</strong>
            <span>{{ t('أي استغاثة تُعد أولوية قصوى وتُصعَّد تلقائيًا عند عدم الاستلام.',
                      'Any SOS is top priority and escalates automatically when unacknowledged.') }}</span>
          </div>
          <span class="sos-state">{{ sosOpen === 0 ? t('لا يوجد', 'None') : t('يتطلب تدخلًا', 'Action needed') }}</span>
        </section>

        <section class="kpis">
          <article v-for="k in kpis" :key="k.key" class="kpi">
            <span class="kpi-label">{{ k.label }}</span>
            <span class="kpi-value">{{ k.value }}</span>
          </article>
        </section>

        <div class="grid">
          <section class="panel">
            <header class="panel-head">
              <h2>{{ t('بث الأحداث', 'Event stream') }}</h2>
              <span :class="['panel-tag', streamState === 'open' ? 'live' : '']">
                {{ streamState === 'open' ? t('مباشر', 'Live')
                  : streamState === 'connecting' ? t('جارٍ الاتصال', 'Connecting')
                  : streamState === 'error' ? t('غير مصرح أو منقطع', 'Denied or disconnected')
                  : t('غير موصول', 'Not connected') }}
              </span>
            </header>

            <ul v-if="events.length" class="events">
              <li v-for="(e, i) in events" :key="`${e.kind}-${i}`" :class="['event', e.kind]">
                <span class="event-dot" aria-hidden="true" />
                <span class="event-body">
                  <strong>{{ e.kind === 'sos' ? t('استغاثة', 'SOS') : t('حجز', 'Booking') }}</strong>
                  <span class="event-state">{{ e.to_state || e.state || e.event }}</span>
                </span>
                <time>{{ (e.created_at || e.occurred_at || '').slice(11, 19) }}</time>
              </li>
            </ul>

            <div v-else class="empty">
              <div class="empty-mark" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none">
                  <path d="M4 18V6m0 12h16M8 15l3-4 3 2 4-6" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </div>
              <p class="empty-title">{{ t('لا توجد أحداث لعرضها بعد', 'No events to show yet') }}</p>
              <p class="empty-body">
                {{ streamState === 'error'
                  ? t('تعذر الاتصال بالبث: الحساب قد لا يملك دور عمليات، أو الخادم غير متاح.',
                      'Could not connect: the account may lack a staff role, or the server is unavailable.')
                  : t('سيظهر هنا كل حدث حجز ووصول واستغاثة فور توفره. لن تُعرض بيانات تجريبية على أنها حقيقية.',
                      'Booking, arrival and SOS events appear here as they occur. No demo data is shown as real.') }}
              </p>
            </div>
          </section>

          <section class="panel">
            <header class="panel-head">
              <h2>{{ t('خريطة التغطية', 'Coverage map') }}</h2>
              <span class="panel-tag">{{ t('تخطيطي', 'Schematic') }}</span>
            </header>

            <div class="map" role="img"
                 :aria-label="t('خريطة تخطيطية لمناطق التغطية', 'Schematic coverage map')">
              <div class="map-grid" aria-hidden="true" />
              <div class="map-zone zone-a"><span>{{ t('المعادي', 'Maadi') }}</span></div>
              <div class="map-zone zone-b"><span>{{ t('مدينة نصر', 'Nasr City') }}</span></div>
              <div class="map-zone zone-c"><span>{{ t('6 أكتوبر', '6th of October') }}</span></div>
              <div class="map-note">
                {{ t('مواقع الممارسين تُعرض تقريبية قبل القبول، ولن تظهر إحداثيات دقيقة لأي طرف غير مصرح.',
                     'Provider locations stay approximate before acceptance; exact coordinates are never shown to unauthorised parties.') }}
              </div>
            </div>
          </section>
        </div>

        <!-- Back-office: dedicated sections, each wired to real actions -->
        <section v-if="active !== 'ops'" class="panel">
          <header class="panel-head">
            <h2>{{ sectionTitle }}</h2>
            <span class="panel-tag">{{ sectionCount }}</span>
          </header>

          <p v-if="sectionError" class="queue-error" role="alert">{{ sectionError }}</p>
          <p v-else-if="sectionNotice" class="queue-note ok">{{ sectionNotice }}</p>

          <!-- ---------------- catalog ---------------- -->
          <div v-if="active === 'catalog' && queues?.catalog" class="queue-block">
            <p class="queue-meta">
              {{ t('مسودات وموقوفة', 'Draft & suspended') }}: <b>{{ queues.catalog.draft }}</b> ·
              {{ t('منشورة', 'Published') }}: <b>{{ queues.catalog.published }}</b>
            </p>
            <ul v-if="queues.catalog.items.length" class="queue-list">
              <li v-for="item in queues.catalog.items" :key="item.public_id">
                <span class="queue-name">{{ item.name_ar }} <code>{{ item.code }}</code></span>
                <span class="queue-actions">
                  <button :disabled="actionBusy" @click="publish(item.public_id)">{{ t('نشر', 'Publish') }}</button>
                  <button v-if="item.status === 'published'" :disabled="actionBusy" class="danger" @click="suspend(item.public_id)">{{ t('تعليق', 'Suspend') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد خدمات بانتظار الاعتماد', 'No services awaiting approval') }}</p>
          </div>

          <!-- ---------------- providers ---------------- -->
          <div v-else-if="active === 'providers' && queues?.credentials" class="queue-block">
            <p class="queue-meta">{{ t('بانتظار المراجعة', 'Pending review') }}: <b>{{ queues.credentials.pending }}</b></p>
            <ul v-if="queues.credentials.items.length" class="queue-list">
              <li v-for="item in queues.credentials.items" :key="item.public_id">
                <span class="queue-name">{{ item.title }} · {{ item.profile ?? '—' }}</span>
                <span class="queue-actions">
                  <button :disabled="actionBusy" @click="reviewCredential(item.public_id, 'approved')">{{ t('اعتماد', 'Approve') }}</button>
                  <button :disabled="actionBusy" class="danger" @click="reviewCredential(item.public_id, 'rejected')">{{ t('رفض', 'Reject') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد تراخيص بانتظار المراجعة', 'No credentials awaiting review') }}</p>
          </div>

          <!-- ---------------- bookings ---------------- -->
          <div v-else-if="active === 'bookings'" class="queue-block">
            <p class="queue-note">
              {{ t('تصل أحداث الحجز والزيارة مباشرة عبر غرفة العمليات. هذا القسم لا يعرض بيانات ثابتة حتى لا تبدو قديمة على أنها لحظية.',
                   'Booking and visit events arrive through the operations room. This section shows no static rows so stale data is never mistaken for live state.') }}
            </p>
            <button class="queue-actions-link" @click="selectSection('ops')">{{ t('العودة إلى غرفة العمليات', 'Back to the operations room') }}</button>
          </div>

          <!-- ---------------- finance ---------------- -->
          <div v-else-if="active === 'finance'" class="queue-block">
            <div class="queue-cards three">
              <div><span>{{ t('طلبات استرداد', 'Refund requests') }}</span><b>{{ refunds.length }}</b></div>
              <div><span>{{ t('نزاعات', 'Disputes') }}</span><b>{{ disputes.length }}</b></div>
              <div><span>{{ t('دفعات صرف', 'Payout batches') }}</span><b>{{ batches.length }}</b></div>
            </div>

            <h3 class="sub-head">{{ t('طلبات الاسترداد', 'Refund requests') }}</h3>
            <ul v-if="refunds.length" class="queue-list">
              <li v-for="row in refunds" :key="row.public_id">
                <span class="queue-name">
                  <b>{{ row.amount }}</b> EGP · {{ row.method }} · <code>{{ row.state }}</code>
                  <span v-if="row.requires_second_approver" class="chip-warn">{{ t('موافقة ثانية', 'Second approver') }}</span>
                </span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy || row.state !== 'requested'" @click="approveRefund(row)">{{ t('اعتماد', 'Approve') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد استردادات معلقة', 'No pending refunds') }}</p>

            <h3 class="sub-head">{{ t('النزاعات المالية', 'Financial disputes') }}</h3>
            <ul v-if="disputes.length" class="queue-list">
              <li v-for="row in disputes" :key="row.public_id">
                <span class="queue-name">{{ row.category }} · <code>{{ row.state }}</code> · {{ row.description }}</span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy || row.state === 'resolved'" @click="resolveDispute(row)">{{ t('معالجة', 'Resolve') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد نزاعات', 'No disputes') }}</p>

            <h3 class="sub-head">{{ t('دفعات الصرف', 'Payout batches') }}</h3>
            <div class="inline-form">
              <input v-model="payoutStart" type="date" :aria-label="t('بداية الفترة', 'Period start')" />
              <input v-model="payoutEnd" type="date" :aria-label="t('نهاية الفترة', 'Period end')" />
              <button :disabled="sectionBusy" @click="buildBatch">{{ t('إنشاء دفعة', 'Build batch') }}</button>
            </div>
            <ul v-if="batches.length" class="queue-list">
              <li v-for="row in batches" :key="row.public_id">
                <span class="queue-name">
                  {{ row.period_start }} → {{ row.period_end }} · <b>{{ row.total }}</b> EGP ·
                  {{ row.items }} {{ t('بند', 'items') }} · <code>{{ row.status }}</code>
                </span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy || row.status !== 'built'" @click="approveBatch(row)">{{ t('اعتماد', 'Approve') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد دفعات صرف', 'No payout batches') }}</p>

            <p class="queue-note">
              {{ t('اعتماد الاسترداد يتطلب صلاحية المدير المالي وموافقة ثانية فوق ٥٠٠ ج.م. ولا يعتمد المستخدم طلبه بنفسه.',
                   'Refund approval requires finance permission and a second approver above EGP 500, and no one approves their own request.') }}
            </p>
          </div>

          <!-- ---------------- privacy ---------------- -->
          <div v-else-if="active === 'privacy'" class="queue-block">
            <ul v-if="privacyRows.length" class="queue-list">
              <li v-for="row in privacyRows" :key="row.public_id">
                <span class="queue-name">{{ row.type }} · <code>{{ row.state }}</code></span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy" @click="handlePrivacy(row, 'reviewing')">{{ t('قيد المراجعة', 'Reviewing') }}</button>
                  <button :disabled="sectionBusy" @click="handlePrivacy(row, 'fulfilled')">{{ t('تنفيذ', 'Fulfil') }}</button>
                  <button :disabled="sectionBusy" class="danger" @click="handlePrivacy(row, 'rejected')">{{ t('رفض', 'Reject') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد طلبات خصوصية', 'No privacy requests') }}</p>
            <p class="queue-note">
              {{ t('كل معالجة تُسجَّل في سجل التدقيق مع هوية الموظف ووقت الإجراء.',
                   'Every handling step is written to the audit trail with the staff identity and timestamp.') }}
            </p>
          </div>

          <!-- ---------------- reviews ---------------- -->
          <div v-else-if="active === 'reviews'" class="queue-block">
            <ul v-if="reviewRows.length" class="queue-list">
              <li v-for="row in reviewRows" :key="row.public_id">
                <span class="queue-name">
                  <b>{{ row.overall }}/5</b> · {{ row.direction }} — {{ row.comment || t('بدون تعليق', 'No comment') }}
                </span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy" @click="moderate(row, 'approved')">{{ t('نشر', 'Publish') }}</button>
                  <button :disabled="sectionBusy" class="danger" @click="moderate(row, 'rejected')">{{ t('رفض', 'Reject') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد تقييمات بانتظار المراجعة', 'No reviews awaiting moderation') }}</p>
          </div>

          <!-- ---------------- support ---------------- -->
          <div v-else-if="active === 'support'" class="queue-block">
            <ul v-if="ticketRows.length" class="queue-list">
              <li v-for="row in ticketRows" :key="row.public_id">
                <span class="queue-name">{{ row.subject }} · {{ row.category }} · <code>{{ row.state }}</code></span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy" @click="updateTicket(row, 'in_progress')">{{ t('قيد المعالجة', 'In progress') }}</button>
                  <button :disabled="sectionBusy" @click="updateTicket(row, 'resolved')">{{ t('حل', 'Resolve') }}</button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد تذاكر دعم', 'No support tickets') }}</p>
          </div>

          <!-- ---------------- coverage ---------------- -->
          <div v-else-if="active === 'coverage'" class="queue-block">
            <div class="inline-form">
              <select v-model="coverageRegion" :aria-label="t('المنطقة', 'Region')">
                <option v-for="r in regionRows" :key="r.public_id" :value="r.public_id">
                  {{ ar ? r.name_ar : r.name_en }}
                </option>
              </select>
              <input v-model="coverageService" type="text" :placeholder="t('رمز الخدمة', 'Service code')" />
              <input v-model.number="coverageMinimum" type="number" min="1" max="50" class="narrow"
                     :aria-label="t('الحد الأدنى للعرض', 'Minimum supply')" />
              <label class="inline-check">
                <input v-model="coverageActivate" type="checkbox" />
                {{ t('تفعيل عند الكفاية', 'Activate when sufficient') }}
              </label>
              <button :disabled="sectionBusy" @click="runCoverageSimulation">{{ t('محاكاة', 'Simulate') }}</button>
            </div>
            <ul v-if="coverageRows.length" class="queue-list">
              <li v-for="(row, i) in coverageRows" :key="`${row.service_code}-${i}`">
                <span class="queue-name">
                  {{ row.region || '—' }} · {{ row.service_code }} · <code>{{ row.activation_state }}</code>
                </span>
                <span class="queue-actions">
                  <span class="chip-ok" v-if="row.is_active">{{ t('مفعّلة', 'Active') }}</span>
                  <span class="chip-muted" v-else>{{ t('غير مفعّلة', 'Inactive') }}</span>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد سياسات تغطية بعد', 'No coverage policies yet') }}</p>
            <p class="queue-note">
              {{ t('لا تُفعَّل التغطية إلا بعد إثبات كفاية العرض في المنطقة والخدمة المحددتين.',
                   'Coverage is activated only after sufficient supply is demonstrated for that region and service.') }}
            </p>
          </div>

          <!-- ---------------- audit ---------------- -->
          <div v-else-if="active === 'audit'" class="queue-block">
            <p class="queue-meta">
              {{ t('سلامة سلسلة التجزئة', 'Hash-chain integrity') }}:
              <b v-if="auditIntact === true" class="state-ok">{{ t('سليمة', 'Intact') }}</b>
              <b v-else-if="auditIntact === false" class="state-bad">{{ t('مخترقة', 'Broken') }}</b>
              <b v-else class="state-muted">{{ t('غير معروفة', 'Unknown') }}</b>
            </p>
            <ul v-if="auditRows.length" class="queue-list scroll">
              <li v-for="(row, i) in auditRows" :key="`${row.event}-${i}`">
                <span class="queue-name">
                  <code>{{ row.event }}</code> · {{ row.subject_type || '—' }} · {{ row.purpose || '—' }}
                </span>
                <span class="queue-actions">
                  <span class="chip-muted">{{ row.actor_role || '—' }}</span>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد أحداث تدقيق لعرضها', 'No audit events to show') }}</p>
          </div>

          <!-- ---------------- notifications ---------------- -->
          <div v-else-if="active === 'notifications'" class="queue-block">
            <ul v-if="notificationRows.length" class="queue-list">
              <li v-for="row in notificationRows" :key="row.public_id">
                <span class="queue-name">{{ row.kind }} · {{ row.channel }} · <code>{{ row.state }}</code></span>
                <span class="queue-actions">
                  <button :disabled="sectionBusy || !['failed', 'queued'].includes(row.state)" @click="retryDispatch(row)">
                    {{ t('إعادة إرسال', 'Retry') }}
                  </button>
                </span>
              </li>
            </ul>
            <p v-else class="queue-empty">{{ t('لا توجد إشعارات', 'No notifications') }}</p>
            <p class="queue-note">
              {{ t('القنوات الخارجية تعمل عبر محوّلات صريحة؛ إعادة المحاولة لا تعني أن التسليم تم.',
                   'External channels run through explicit adapters; a retry does not mean delivery succeeded.') }}
            </p>
          </div>

          <p v-else-if="!queues" class="queue-empty">{{ t('جارٍ التحميل…', 'Loading…') }}</p>
        </section>

        <section class="panel">
          <header class="panel-head">
            <h2>{{ t('جاهزية المناوبة', 'Duty readiness') }}</h2>
          </header>
          <ul class="checklist">
            <li>
              <span class="dot ok" aria-hidden="true" />
              {{ t('قاعدة البيانات متصلة', 'Database connected') }}
            </li>
            <li>
              <span class="dot warn" aria-hidden="true" />
              {{ t('مناوبة 24 ساعة: غير مُعدّة في هذه البيئة', '24-hour rota: not configured in this environment') }}
            </li>
            <li>
              <span class="dot warn" aria-hidden="true" />
              {{ t('قناة SMS: محوّل تطوير فقط (لا يؤكد التسليم)', 'SMS channel: development adapter only (no delivery confirmation)') }}
            </li>
          </ul>
        </section>
      </main>
    </template>
  </div>
</template>

<style scoped>
.shell { display: flex; min-height: 100vh; }

/* ---------- login ---------- */
.login { flex: 1; display: grid; place-items: center; padding: 24px;
  background: linear-gradient(180deg, var(--brand-50) 0%, #fff 55%); }
.login-card { width: 100%; max-width: 400px; background: #fff; border: 1px solid var(--neutral-200);
  border-radius: 20px; padding: 28px; box-shadow: var(--shadow-card); }
.login-brand { display: flex; gap: 12px; align-items: center; margin-bottom: 22px; }
.login-brand h1 { font-size: 17px; margin: 0; color: var(--navy); }
.login-brand p { font-size: 12px; margin: 2px 0 0; color: var(--neutral-500); }
.logo { width: 38px; height: 38px; border-radius: 12px; display: grid; place-items: center;
  background: var(--brand-500); color: #fff; flex: 0 0 auto; }
.login-form { display: grid; gap: 8px; }
.login-form label { font-size: 13px; font-weight: 600; color: var(--neutral-700); }
.login-form input { width: 100%; padding: 11px 14px; border: 1px solid var(--neutral-200);
  border-radius: 12px; font-size: 14px; }
.login-form input.code { text-align: center; font-size: 22px; font-weight: 700; letter-spacing: 0.4em; }
.login-form button[type='submit'] { margin-top: 10px; background: var(--brand-500); color: #fff;
  border: 0; border-radius: 12px; padding: 11px; font-weight: 600; }
.login-form button[type='submit']:disabled { opacity: 0.5; cursor: not-allowed; }
.dev-hint { margin: 4px 0 0; font-size: 12px; background: var(--coral-50); color: var(--coral-600);
  border: 1px solid var(--coral-100); border-radius: 8px; padding: 6px 10px; }
.error { margin-top: 12px; font-size: 13px; color: var(--coral-600); background: var(--coral-50);
  border-radius: 8px; padding: 8px 10px; }
.login-foot { margin-top: 18px; font-size: 11px; line-height: 1.7; color: var(--neutral-400); }
.link { background: none; border: 0; color: var(--brand-600); font-size: 12px; font-weight: 600;
  padding: 4px 0; text-align: start; }

/* ---------- sidebar ---------- */
.sidebar { width: 236px; flex: 0 0 236px; background: var(--navy); color: #fff;
  display: flex; flex-direction: column; padding: 18px 14px; position: sticky; top: 0; height: 100vh; }
.side-brand { display: flex; gap: 10px; align-items: center; padding: 4px 6px 18px; }
.side-brand-text { display: flex; flex-direction: column; line-height: 1.3; }
.side-brand-text strong { font-size: 14px; }
.side-brand-text small { font-size: 11px; color: var(--brand-200); }
.side-nav { display: grid; gap: 2px; margin-top: 6px; }
.side-link { display: flex; align-items: center; gap: 10px; background: none; border: 0;
  color: #c9d8e6; text-align: start; padding: 9px 11px; border-radius: 10px; font-size: 13px; }
.side-link:hover { background: rgba(255, 255, 255, 0.06); color: #fff; }
.side-link.active { background: rgba(255, 255, 255, 0.11); color: #fff; font-weight: 600; }
.side-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; opacity: 0.5; }
.side-link.active .side-dot { opacity: 1; background: var(--coral-500); }
.side-foot { margin-top: auto; padding-top: 16px; border-top: 1px solid rgba(255, 255, 255, 0.1);
  display: grid; gap: 8px; }
.health { display: inline-flex; align-items: center; gap: 7px; font-size: 11px; color: #c9d8e6; }
.health-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--neutral-400); }
.health.ok .health-dot { background: var(--success-500); }
.health.degraded .health-dot { background: var(--coral-500); }
.side-foot .link { color: var(--brand-200); }

/* ---------- main ---------- */
.main { flex: 1; padding: 22px 26px 40px; max-width: 1180px; }
.topbar { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; }
.topbar h1 { margin: 0; font-size: 21px; color: var(--navy); }
.topbar p { margin: 3px 0 0; font-size: 12px; color: var(--neutral-500); }
.locale { border: 1px solid var(--neutral-200); background: #fff; border-radius: 9px;
  padding: 6px 12px; font-size: 12px; font-weight: 600; color: var(--neutral-600); }

.sos-strip { margin-top: 18px; display: flex; align-items: center; gap: 12px;
  background: var(--coral-50); border: 1px solid var(--coral-100); border-radius: 14px; padding: 12px 16px; }
.sos-strip.calm { background: var(--success-50); border-color: #c6eede; }
.sos-icon { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center;
  background: var(--coral-500); color: #fff; flex: 0 0 auto; }
.sos-strip.calm .sos-icon { background: var(--success-500); }
.sos-copy { display: flex; flex-direction: column; gap: 2px; }
.sos-copy strong { font-size: 13px; color: var(--navy); }
.sos-copy span { font-size: 11px; color: var(--neutral-600); }
.sos-state { margin-inline-start: auto; font-size: 11px; font-weight: 700; color: var(--coral-600); }
.sos-strip.calm .sos-state { color: var(--success-600); }

.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 16px; }
.kpi { background: #fff; border: 1px solid var(--neutral-200); border-radius: 13px;
  padding: 14px 16px; display: grid; gap: 6px; }
.kpi-label { font-size: 11px; color: var(--neutral-500); }
.kpi-value { font-size: 22px; font-weight: 800; color: var(--navy); }

.grid { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 14px; margin-top: 14px; }
.panel { background: #fff; border: 1px solid var(--neutral-200); border-radius: 15px; padding: 16px 18px; }
.panel-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.panel-head h2 { margin: 0; font-size: 13px; font-weight: 700; color: var(--navy); }
.panel-tag { font-size: 10px; font-weight: 700; color: var(--neutral-400);
  background: var(--neutral-100); border-radius: 999px; padding: 3px 9px; }
.panel-tag.live { color: var(--success-600); background: var(--success-50); }

.events { list-style: none; margin: 0; padding: 0; display: grid; gap: 2px; max-height: 260px; overflow-y: auto; }
.event { display: flex; align-items: center; gap: 10px; padding: 8px 6px; border-radius: 8px; font-size: 12px; }
.event:nth-child(odd) { background: var(--neutral-25); }
.event-dot { width: 7px; height: 7px; border-radius: 50%; background: var(--brand-500); flex: 0 0 auto; }
.event.sos .event-dot { background: var(--coral-500); }
.event-body { display: flex; align-items: center; gap: 8px; min-width: 0; }
.event-body strong { color: var(--navy); }
.event-state { color: var(--neutral-500); font-family: ui-monospace, monospace; font-size: 11px; }
.event time { margin-inline-start: auto; color: var(--neutral-400); font-size: 10px; font-variant-numeric: tabular-nums; }

.empty { display: grid; justify-items: center; text-align: center; padding: 26px 12px 30px; }
.empty-mark { width: 52px; height: 52px; border-radius: 50%; display: grid; place-items: center;
  background: var(--neutral-50); color: var(--neutral-400); }
.empty-title { margin: 12px 0 0; font-size: 13px; font-weight: 700; color: var(--neutral-700); }
.empty-body { margin: 6px 0 0; font-size: 11px; line-height: 1.7; color: var(--neutral-500); max-width: 380px; }

.map { position: relative; height: 208px; border-radius: 12px; overflow: hidden;
  background: linear-gradient(160deg, #eef6fc, #e2edf7); border: 1px solid var(--neutral-200); }
.map-grid { position: absolute; inset: 0;
  background-image: linear-gradient(var(--brand-100) 1px, transparent 1px),
                    linear-gradient(90deg, var(--brand-100) 1px, transparent 1px);
  background-size: 28px 28px; opacity: 0.6; }
.map-zone { position: absolute; border-radius: 50%; background: rgba(18, 103, 178, 0.13);
  border: 1.5px solid rgba(18, 103, 178, 0.35); display: grid; place-items: center; }
.map-zone span { font-size: 10px; font-weight: 700; color: var(--brand-700); }
.zone-a { width: 96px; height: 96px; inset-block-start: 34px; inset-inline-start: 26px; }
.zone-b { width: 74px; height: 74px; inset-block-start: 88px; inset-inline-end: 34px; }
.zone-c { width: 62px; height: 62px; inset-block-end: 22px; inset-inline-start: 118px; }
.map-note { position: absolute; inset-inline: 10px; bottom: 10px; font-size: 10px; line-height: 1.6;
  color: var(--neutral-600); background: rgba(255, 255, 255, 0.9); border-radius: 8px; padding: 6px 9px; }

.queue-block { display: grid; gap: 10px; }
.queue-meta { margin: 0; font-size: 12px; color: var(--neutral-600); }
.queue-error { margin: 0; font-size: 12px; color: var(--coral-600); background: var(--coral-50); border-radius: 8px; padding: 8px 11px; }
.queue-empty { margin: 0; font-size: 12px; color: var(--neutral-400); }
.queue-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.queue-list li { display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 9px 11px; border-radius: 9px; background: var(--neutral-25); font-size: 12px; }
.queue-name { color: var(--navy); min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.queue-name code { font-size: 10px; color: var(--neutral-400); }
.queue-actions { display: flex; gap: 6px; flex: 0 0 auto; }
.queue-actions button { border: 1px solid var(--neutral-200); background: #fff; border-radius: 7px;
  padding: 4px 10px; font-size: 11px; font-weight: 600; color: var(--brand-700); }
.queue-actions button.danger { color: var(--coral-600); border-color: var(--coral-100); }
.queue-actions button:disabled { opacity: 0.5; }
.queue-cards { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
.queue-cards div { display: grid; gap: 4px; background: var(--neutral-25); border-radius: 10px; padding: 12px; }
.queue-cards span { font-size: 11px; color: var(--neutral-500); }
.queue-cards b { font-size: 20px; color: var(--navy); }
.queue-note { margin: 0; font-size: 11px; color: var(--neutral-500); line-height: 1.7; }

.checklist { list-style: none; margin: 0; padding: 0; display: grid; gap: 9px; }
.checklist li { display: flex; align-items: center; gap: 9px; font-size: 12px; color: var(--neutral-600); }
.dot { width: 8px; height: 8px; border-radius: 50%; flex: 0 0 auto; }
.dot.ok { background: var(--success-500); }
.dot.warn { background: #e5a33c; }

.queue-cards.three { grid-template-columns: repeat(3, 1fr); }
.sub-head { margin: 6px 0 0; font-size: 12px; font-weight: 700; color: var(--navy); }
.queue-note.ok { color: var(--success-600); background: var(--success-50); border-radius: 8px; padding: 8px 11px; }
.inline-form { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.inline-form input,
.inline-form select { border: 1px solid var(--neutral-200); border-radius: 8px; padding: 6px 10px;
  font-size: 12px; background: #fff; color: var(--navy); }
.inline-form input.narrow { width: 74px; }
.inline-form button,
.queue-actions-link { border: 1px solid var(--neutral-200); background: #fff; border-radius: 8px;
  padding: 6px 12px; font-size: 11px; font-weight: 600; color: var(--brand-700); }
.inline-check { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; color: var(--neutral-600); }
.chip-warn,
.chip-ok,
.chip-muted { font-size: 10px; font-weight: 700; border-radius: 999px; padding: 2px 8px; margin-inline-start: 6px; }
.chip-warn { color: var(--coral-600); background: var(--coral-50); }
.chip-ok { color: var(--success-600); background: var(--success-50); }
.chip-muted { color: var(--neutral-500); background: var(--neutral-100); }
.state-ok { color: var(--success-600); }
.state-bad { color: var(--coral-600); }
.state-muted { color: var(--neutral-400); }
.queue-list.scroll { max-height: 320px; overflow-y: auto; }

@media (max-width: 900px) {
  .shell { flex-direction: column; }
  .sidebar { width: 100%; height: auto; position: static; flex-direction: row; align-items: center; gap: 12px; }
  .side-nav { display: none; }
  .side-foot { margin: 0 0 0 auto; border: 0; padding: 0; }
  .kpis { grid-template-columns: repeat(2, 1fr); }
  .grid { grid-template-columns: 1fr; }
  .main { padding: 18px 16px 32px; }
}
</style>