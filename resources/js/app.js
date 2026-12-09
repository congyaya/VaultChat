import axios from 'axios';

// Axios is configured for the same-origin API. The XSRF cookie issued by
// Laravel is sent automatically so stateful (session) requests are accepted.
window.axios = axios;
window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
window.axios.defaults.withCredentials = true;
window.axios.defaults.withXSRFToken = true;

// ---------------------------------------------------------------------------
// Real-time transport. The primary channel is Server-Sent Events; if the
// EventSource cannot be established (or drops repeatedly) we fall back to a
// fixed 3-second poll. Both paths feed the same Livewire events so the UI does
// not care which transport delivered an update. Everything is same-origin and
// localhost-only -- no third-party push service is contacted.
// ---------------------------------------------------------------------------
class RealtimeBridge {
    constructor() {
        this.cursor = 0;
        this.source = null;
        this.pollTimer = null;
        this.pollMs = (window.VaultChat?.pollSeconds ?? 3) * 1000;
        this.failures = 0;
    }

    start() {
        this.connectSse();
    }

    connectSse() {
        if (typeof window.EventSource === 'undefined') {
            this.startPolling();
            return;
        }

        try {
            this.source = new EventSource(`/api/stream?last_id=${this.cursor}`, {
                withCredentials: true,
            });
        } catch (e) {
            this.startPolling();
            return;
        }

        this.source.addEventListener('message', (event) => {
            this.failures = 0;
            const payload = JSON.parse(event.data);
            this.cursor = Math.max(this.cursor, payload.id ?? 0);
            this.dispatch('vaultchat:message', payload);
        });

        this.source.addEventListener('counters', (event) => {
            this.dispatch('vaultchat:counters', JSON.parse(event.data));
        });

        this.source.addEventListener('end', () => {
            // The server caps a connection's lifetime; reconnect promptly.
            this.reconnectSse();
        });

        this.source.onerror = () => {
            this.failures += 1;
            this.source?.close();
            // After repeated SSE failures, degrade to polling for resilience.
            if (this.failures >= 3) {
                this.startPolling();
            } else {
                setTimeout(() => this.connectSse(), 1000);
            }
        };
    }

    reconnectSse() {
        this.source?.close();
        this.connectSse();
    }

    startPolling() {
        if (this.pollTimer) {
            return;
        }
        this.poll();
        this.pollTimer = setInterval(() => this.poll(), this.pollMs);
    }

    async poll() {
        try {
            const { data } = await window.axios.get(`/api/poll?last_id=${this.cursor}`);
            const body = data.data ?? {};
            this.cursor = body.cursor ?? this.cursor;
            (body.messages ?? []).forEach((m) => this.dispatch('vaultchat:message', m));
            this.dispatch('vaultchat:counters', {
                unread_total: body.unread_total ?? 0,
                notifications_unread: body.notifications_unread ?? 0,
            });
        } catch (e) {
            // Network blips are non-fatal; the next interval retries.
        }
    }

    dispatch(name, detail) {
        window.dispatchEvent(new CustomEvent(name, { detail }));
        if (window.Livewire) {
            window.Livewire.dispatch(name, detail);
        }
    }
}

document.addEventListener('livewire:init', () => {
    if (window.VaultChat?.authenticated) {
        const bridge = new RealtimeBridge();
        bridge.cursor = window.VaultChat?.cursor ?? 0;
        bridge.start();
        window.VaultChatBridge = bridge;
    }
});
