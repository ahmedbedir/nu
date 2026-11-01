/**
 * Admin API client.
 *
 * Every call carries the staff bearer token. A missing permission surfaces as 403 and
 * the UI shows it rather than silently hiding the failure.
 */
const BASE = (import.meta.env.VITE_API_BASE as string) || 'http://127.0.0.1:8000/api/v1';
const TOKEN_KEY = 'hc_admin_token';

export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null): void {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* ignore */
  }
}

export interface Result<T> {
  ok: boolean;
  status: number;
  data?: T;
  message?: string;
}

async function call<T>(path: string, init: RequestInit = {}, auth = true): Promise<Result<T>> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  if (init.body) headers.set('Content-Type', 'application/json');
  if (auth) {
    const t = getToken();
    if (t) headers.set('Authorization', `Bearer ${t}`);
  }

  try {
    const res = await fetch(`${BASE}${path}`, { ...init, headers });
    const text = await res.text();
    const data = text ? JSON.parse(text) : undefined;
    return { ok: res.ok, status: res.status, data, message: data?.message };
  } catch (e) {
    return { ok: false, status: 0, message: (e as Error).message };
  }
}

export interface StreamEvent {
  kind: 'booking' | 'sos';
  booking_id?: number;
  sos_id?: string;
  event?: string;
  from_state?: string | null;
  to_state?: string | null;
  state?: string;
  reporter_role?: string;
  created_at?: string;
  occurred_at?: string;
}

/**
 * Opens the authenticated operations stream using fetch so the bearer token can
 * be sent in an Authorization header. EventSource cannot set headers and would
 * otherwise force an insecure query-string token.
 */
export function openOperationsStream(
  onEvent: (event: StreamEvent) => void,
  onState: (state: 'connecting' | 'open' | 'error' | 'closed') => void,
): () => void {
  const token = getToken();
  if (!token) {
    onState('error');
    return () => undefined;
  }

  const base = (import.meta.env.VITE_API_BASE as string) || 'http://127.0.0.1:8000/api/v1';
  let controller: AbortController | null = null;
  let stopped = false;
  let retryTimer: ReturnType<typeof setTimeout> | null = null;
  let retryDelay = 1000;

  const connect = async (): Promise<void> => {
    if (stopped) return;
    controller = new AbortController();
    onState('connecting');
    try {
      const response = await fetch(`${base}/admin/operations/stream`, {
        headers: { Accept: 'text/event-stream', Authorization: `Bearer ${token}` },
        signal: controller.signal,
      });
      if (!response.ok || !response.body) throw new Error(`stream_${response.status}`);
      onState('open');
      retryDelay = 1000;
      const reader = response.body.getReader();
      const decoder = new TextDecoder();
      let buffer = '';
      let kind: StreamEvent['kind'] = 'booking';

      while (!stopped) {
        const { value, done } = await reader.read();
        if (done) break;
        buffer += decoder.decode(value, { stream: true });
        const frames = buffer.split('\n\n');
        buffer = frames.pop() || '';
        for (const frame of frames) {
          const eventLine = frame.split('\n').find((line) => line.startsWith('event:'));
          const dataLine = frame.split('\n').find((line) => line.startsWith('data:'));
          if (eventLine?.includes('sos')) kind = 'sos';
          else if (eventLine?.includes('booking')) kind = 'booking';
          if (dataLine) {
            try { onEvent({ kind, ...JSON.parse(dataLine.replace(/^data:\s*/, '')) }); } catch { /* ignore malformed frame */ }
          }
        }
      }
      if (!stopped) onState('closed');
    } catch {
      if (!stopped) onState('error');
    } finally {
      controller = null;
      if (!stopped) {
        retryTimer = setTimeout(() => {
          retryTimer = null;
          void connect();
        }, retryDelay);
        retryDelay = Math.min(retryDelay * 2, 30000);
      }
    }
  };

  void connect();
  return () => {
    stopped = true;
    if (retryTimer) clearTimeout(retryTimer);
    controller?.abort();
    onState('closed');
  };
}

export interface Queues {
  credentials?: { pending: number; items: Array<{ public_id: string; type: string; title: string; profile: string | null; expires_at: string | null }> };
  catalog?: { draft: number; published: number; items: Array<{ public_id: string; code: string; name_ar: string; status: string }> };
  finance?: { refunds_pending: number; disputes_open: number };
  safety?: { sos_open: number; sos_unacknowledged: number };
  support?: { open_tickets: number };
  reviews?: { pending_moderation: number };
}

export const api = {
  health: () => call<{ status: string; checks: unknown }>('/health', {}, false),
  queues: () => call<{ queues: Queues }>('/admin/queues'),
  publishService: (publicId: string, changeNote?: string) =>
    call<{ service: { public_id: string; status: string } }>(`/admin/catalog/services/${publicId}/publish`, {
      method: 'POST',
      body: JSON.stringify({ change_note: changeNote }),
    }),
  suspendService: (publicId: string, reason: string) =>
    call<{ service: { public_id: string; status: string } }>(`/admin/catalog/services/${publicId}/suspend`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    }),
  reviewCredential: (publicId: string, verdict: 'approved' | 'rejected', notes?: string) =>
    call<{ credential: { public_id: string; status: string } }>(`/professional-credentials/${publicId}/review`, {
      method: 'POST',
      body: JSON.stringify({ verdict, notes }),
    }),
  moderateReview: (publicId: string, verdict: 'approved' | 'rejected') =>
    call<{ review: { public_id: string; moderation_status: string } }>(`/admin/reviews/${publicId}/moderate`, {
      method: 'POST',
      body: JSON.stringify({ verdict }),
    }),
  me: () => call<{ user: { name: string; public_id: string } }>('/auth/me'),
  requestOtp: (phone: string) =>
    call<{ dev_code: string | null }>('/auth/otp/request', { method: 'POST', body: JSON.stringify({ phone }) }, false),
  verifyOtp: (phone: string, code: string) =>
    call<{ token: string; user: { name: string } }>(
      '/auth/otp/verify',
      { method: 'POST', body: JSON.stringify({ phone, code }) },
      false,
    ),
};