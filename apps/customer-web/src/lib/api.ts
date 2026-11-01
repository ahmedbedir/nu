/**
 * Typed API client for the Laravel backend.
 *
 * The token is held in localStorage so a refresh keeps the session. Every failure
 * is returned as a typed result — including the backend's machine `code` and
 * `details` — so screens can render the right state instead of a generic error.
 */

export type ApiResult<T> =
  | { ok: true; data: T }
  | {
      ok: false;
      status: number;
      message: string;
      code?: string;
      errors?: Record<string, string[]>;
      details?: Record<string, unknown>;
    };

// Server-side rendering needs an absolute URL; the browser uses the rewrite proxy.
const CLIENT_BASE = process.env.NEXT_PUBLIC_API_BASE || '/backend/v1';
const SERVER_BASE = `${process.env.API_URL || 'http://127.0.0.1:8000'}/api/v1`;
const BASE = typeof window === 'undefined' ? SERVER_BASE : CLIENT_BASE;
const TOKEN_KEY = 'hc_token';

export function getToken(): string | null {
  if (typeof window === 'undefined') return null;
  try {
    return window.localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  if (typeof window === 'undefined') return;
  try {
    if (token) window.localStorage.setItem(TOKEN_KEY, token);
    else window.localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* storage may be unavailable in private mode */
  }
}

async function request<T>(path: string, init: RequestInit = {}, withAuth = true): Promise<ApiResult<T>> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');

  if (init.body && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  if (withAuth) {
    const token = getToken();
    if (token) headers.set('Authorization', `Bearer ${token}`);
  }

  let response: Response;

  try {
    response = await fetch(`${BASE}${path}`, { ...init, headers, cache: 'no-store' });
  } catch {
    return { ok: false, status: 0, message: 'network_error' };
  }

  const text = await response.text();
  const payload = text ? safeJson(text) : null;

  if (!response.ok) {
    return {
      ok: false,
      status: response.status,
      message: (payload?.message as string) || 'request_failed',
      code: payload?.code as string | undefined,
      errors: payload?.errors as Record<string, string[]> | undefined,
      details: payload?.details as Record<string, unknown> | undefined,
    };
  }

  return { ok: true, data: payload as T };
}

function safeJson(text: string): any {
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
}

// --- types -------------------------------------------------------------

export interface ServiceItem {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  description_ar?: string | null;
  description_en?: string | null;
  billing_mode: 'fixed' | 'time';
  default_duration_minutes: number;
  base_price: string;
  currency: string;
  requires_medical_order: boolean;
}

export interface PatientItem {
  public_id: string;
  full_name: string;
  birth_date?: string | null;
  age?: number | null;
  sex: 'male' | 'female' | 'unspecified';
  blood_type?: string | null;
  conditions_state: 'known' | 'unknown';
  medications_state: 'known' | 'unknown';
  allergies_state: 'known' | 'unknown';
  status: string;
}

export interface AddressItem {
  public_id: string;
  label: string | null;
  address_line: string;
  building?: string | null;
  floor?: string | null;
  apartment?: string | null;
  landmark?: string | null;
  latitude: string | null;
  longitude: string | null;
  verification_status: string;
  is_default: boolean;
}

export interface QuoteLine {
  kind: string;
  description_ar: string;
  description_en: string;
  quantity: string;
  unit_price: string;
  amount: string;
  commissionable: boolean;
}

export interface BookingSummary {
  public_id: string;
  state: string;
  scheduled_for?: string | null;
  confirmed_at?: string | null;
  professional_profile_id?: number | null;
  visit_address_id?: string | null;
}

export interface ScreeningDetails {
  outcome: string;
  reasons: string[];
  missing: string[];
  guidance: string | null;
}

// --- endpoints ---------------------------------------------------------

export const api = {
  health: () => request<{ status: string }>('/health', {}, false),

  requestOtp: (phone: string) =>
    request<{ requested: boolean; expires_at: string; dev_code: string | null }>(
      '/auth/otp/request',
      { method: 'POST', body: JSON.stringify({ phone }) },
      false,
    ),

  verifyOtp: (phone: string, code: string) =>
    request<{ token: string; user: { public_id: string; name: string; phone: string }; first_time: boolean }>(
      '/auth/otp/verify',
      { method: 'POST', body: JSON.stringify({ phone, code }) },
      false,
    ),

  me: () => request<{ user: { public_id: string; name: string; phone: string; identity_status: string } }>('/auth/me'),

  logout: () => request<{ revoked: boolean }>('/auth/logout', { method: 'POST' }),

  services: () => request<{ data: ServiceItem[] }>('/services', {}, false),

  patients: () => request<{ data: PatientItem[] }>('/patients'),

  patient: (id: string) => request<{ patient: PatientItem & { clinical?: unknown } }>(`/patients/${id}`),

  createPatient: (payload: {
    full_name: string;
    birth_date?: string;
    sex: string;
    relationship: string;
  }) => request<{ patient: PatientItem }>('/patients', { method: 'POST', body: JSON.stringify(payload) }),

  addresses: (patientId: string) => request<{ data: AddressItem[] }>(`/patients/${patientId}/addresses`),

  createAddress: (
    patientId: string,
    payload: {
      label?: string;
      address_line: string;
      building?: string;
      floor?: string;
      apartment?: string;
      landmark?: string;
      latitude: number;
      longitude: number;
      is_default?: boolean;
    },
  ) =>
    request<{ address: AddressItem }>(`/patients/${patientId}/addresses`, {
      method: 'POST',
      body: JSON.stringify(payload),
    }),

  createBooking: (payload: {
    patient_public_id: string;
    address_public_id: string;
    service_public_id: string;
    required_gender: 'male' | 'female';
    form_answers?: Record<string, unknown>;
    requested_for?: string;
  }) =>
    request<{ booking: BookingSummary }>('/bookings', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),

  searchBooking: (bookingId: string) =>
    request<{
      booking: BookingSummary;
      candidates: number;
      wave: { public_id: string; expires_at: string | null; offers: Array<{ public_id: string }> } | null;
    }>(`/bookings/${bookingId}/search`, { method: 'POST' }),

  quoteBooking: (bookingId: string) =>
    request<{
      quote: { id: number; public_id: string; version: number; lines: QuoteLine[]; subtotal: string; total: string; currency: string };
    }>(`/bookings/${bookingId}/quote`, { method: 'POST' }),

  confirmBooking: (bookingId: string, quoteVersion: number) =>
    request<{ booking: BookingSummary }>(`/bookings/${bookingId}/confirm`, {
      method: 'POST',
      body: JSON.stringify({ quote_id: quoteVersion }),
    }),

  booking: (bookingId: string) => request<{ booking: BookingSummary }>(`/bookings/${bookingId}`),

  bookings: () => request<{ data: BookingSummary[] }>('/bookings'),
  visits: () => request<{ data: Array<{ public_id: string; state: string; booking_public_id?: string; billed_minutes?: number | null; session_started_at?: string | null; session_ended_at?: string | null }> }>('/visits'),
  invoices: () => request<{ data: Array<{ public_id: string; state: string; total: string; currency: string; lines: Array<{ description_ar: string; description_en: string; amount: string }> }> }>('/invoices'),
  subscriptions: () => request<{ data: Array<{ public_id: string; plan_name_ar: string; plan_name_en: string; units_remaining: number; used_units: number; status: string; valid_until?: string | null }> }>('/subscriptions'),
  supportTickets: () => request<{ data: Array<{ public_id: string; subject: string; category: string; state: string; created_at: string }> }>('/support-tickets'),
  createSupportTicket: (payload: { subject: string; description: string; category: string; booking_public_id?: string }) => request<{ ticket: { public_id: string; state: string } }>('/support-tickets', { method: 'POST', body: JSON.stringify(payload) }),
  conversation: (bookingId: string) => request<{ conversation: { public_id: string; status: string; messages: Array<{ sender_role: string; body: string; created_at: string }> } }>(`/bookings/${bookingId}/conversation`),
  sendMessage: (bookingId: string, body: string) => request<{ message: { sender_role: string; body: string; created_at: string } }>(`/bookings/${bookingId}/conversation/messages`, { method: 'POST', body: JSON.stringify({ body }) }),

  professionals: () => request<{ data: Array<{ public_id: string; display_name: string; profession?: string; years_experience_self_declared: number; experience_label: string; rating: number | null; review_count: number }> }>('/professionals', {}, false),
  professional: (id: string) =>
    request<{
      professional: {
        public_id: string;
        display_name: string;
        profession?: string | null;
        years_experience_self_declared: number;
        experience_label?: string;
        rating: number | null;
        review_count: number;
        status: string;
        reviews: Array<{ overall: number; comment: string | null; created_at: string }>;
      };
    }>(`/professionals/${id}`, {}, false),
  privacyRequests: () => request<{ data: Array<{ public_id: string; type: string; state: string; created_at: string }> }>('/privacy-requests'),
  createPrivacyRequest: (type: string, description?: string) => request<{ request: { public_id: string; type: string; state: string } }>('/privacy-requests', { method: 'POST', body: JSON.stringify({ type, description }) }),

  // --- provider mode ---
  providerDashboard: () =>
    request<{
      profile: { public_id: string; display_name: string; status: string; profession: string | null; years_experience_self_declared: number };
      readiness: { has_valid_credential: boolean; approved_services: string[]; presence_status: string; fresh_for_instant: boolean };
      today: { visits: number; open: number };
    }>('/professionals/dashboard'),

  providerWallet: () =>
    request<{ wallet: { currency: string; recognised_earnings: string; cash_collected: string; commission_owed: string } }>('/professionals/wallet'),

  providerOffers: () =>
    request<{ data: Array<{ public_id: string; distance_m: number | null; eta_seconds: number | null; service_name_ar?: string; service_name_en?: string; visit_area?: string | null }> }>('/professionals/offers'),

  professionalMe: () =>
    request<{ profile: any }>('/professionals/me'),

  setPresence: (status: string, latitude?: number, longitude?: number) =>
    request<{ presence: { status: string; fresh_for_instant: boolean } }>('/professionals/presence', {
      method: 'PUT',
      body: JSON.stringify({ status, latitude, longitude }),
    }),

  acceptOffer: (offerId: string) => request<{ booking: { public_id: string; state: string } }>(`/offers/${offerId}/accept`, { method: 'POST' }),
  declineOffer: (offerId: string) => request<{ declined: boolean }>(`/offers/${offerId}/decline`, { method: 'POST' }),

  providerOnboard: (profession_code: string, display_name: string, gender: 'male' | 'female') =>
    request<{ profile: { public_id: string; status: string } }>('/professionals/onboarding', {
      method: 'POST',
      body: JSON.stringify({ profession_code, display_name, gender }),
    }),

  addCredential: (payload: { credential_type: string; title: string; issuing_body?: string; expires_at?: string }) =>
    request<{ credential: { public_id: string; status: string } }>('/professionals/credentials', {
      method: 'POST',
      body: JSON.stringify(payload),
    }),

  // --- visit execution ---
  visit: (visitId: string) =>
    request<{ visit: { public_id: string; state: string; booking_public_id?: string; billed_minutes?: number | null; session_started_at?: string | null; session_ended_at?: string | null; arrival_claimed_at?: string | null; arrival_confirmed_at?: string | null; departed_at?: string | null } }>(`/visits/${visitId}`),

  setDepartureEta: (visitId: string, minutes: number) =>
    request<{ visit: any }>(`/visits/${visitId}/departure-eta`, { method: 'POST', body: JSON.stringify({ minutes }) }),

  departVisit: (visitId: string) => request<{ visit: any }>(`/visits/${visitId}/depart`, { method: 'POST' }),

  arriveVisit: (visitId: string, latitude?: number, longitude?: number) =>
    request<{ visit: any; note: string }>(`/visits/${visitId}/arrive`, {
      method: 'POST',
      body: JSON.stringify({ latitude, longitude }),
    }),

  confirmArrival: (visitId: string) => request<{ visit: any }>(`/visits/${visitId}/confirm-arrival`, { method: 'POST' }),

  completeVisit: (visitId: string) => request<{ visit: any }>(`/visits/${visitId}/complete`, { method: 'POST' }),

  // --- in-visit procedure documentation and handover (#93, #142, T-038) ---
  visitProcedures: (visitId: string) =>
    request<{
      data: Array<{
        public_id: string;
        code: string;
        name_ar: string;
        name_en: string;
        notes: string | null;
        minutes: number | null;
        source: string;
      }>;
    }>(`/visits/${visitId}/procedures`),

  addVisitProcedure: (visitId: string, payload: { code: string; name_ar: string; name_en: string; notes?: string; minutes?: number; source?: 'booked' | 'added' }) =>
    request<{ procedure: { public_id: string } }>(`/visits/${visitId}/procedures`, {
      method: 'POST',
      body: JSON.stringify(payload),
    }),

  correctVisitProcedure: (visitId: string, procedureId: string, notes: string, reason: string) =>
    request<{ procedure: { public_id: string }; original_preserved: boolean }>(
      `/visits/${visitId}/procedures/${procedureId}/correct`,
      { method: 'POST', body: JSON.stringify({ notes, reason }) },
    ),

  submitHandover: (visitId: string, summary: string, toProfessionalName?: string) =>
    request<{ handover: { id: number } }>(`/visits/${visitId}/handover`, {
      method: 'POST',
      body: JSON.stringify({ summary, to_professional_name: toProfessionalName }),
    }),

  submitReview: (bookingId: string, payload: { overall: number; comment?: string; cleanliness?: number; punctuality?: number; professionalism?: number; communication?: number }) =>
    request<{ review: { public_id: string; moderation_status: string } }>(`/bookings/${bookingId}/reviews`, {
      method: 'POST',
      body: JSON.stringify({ ...payload, direction: 'customer_to_provider' }),
    }),

  raiseSos: (payload: {
    reporter_role: 'customer' | 'professional';
    booking_public_id?: string;
    latitude?: number;
    longitude?: number;
  }) =>
    request<{ incident: { public_id: string; state: string }; notified: boolean; sms_delivered: boolean | null }>(
      '/sos',
      { method: 'POST', body: JSON.stringify(payload) },
    ),

  grantConsent: (purpose: string, granted: boolean, version = 'v1') =>
    request<{ consent: { purpose: string; granted: boolean } }>('/consents', {
      method: 'POST',
      body: JSON.stringify({ purpose, granted, version }),
    }),
};