import { ref, onUnmounted } from 'vue';
import { useApi } from './useApi';

const runningEntry = ref(null);

// Server clock minus browser clock, in ms. start_time is stamped by the server,
// so elapsed time must be measured against the server's clock, not Date.now().
let clockOffset = 0;

function syncClock(entry, sentAt) {
    if (!entry?.server_now) return;
    const receivedAt = Date.now();
    clockOffset = entry.server_now - (sentAt + receivedAt) / 2;
}

export function serverNow() {
    return Date.now() + clockOffset;
}

export function useTimer() {
    const api = useApi();
    let heartbeatInterval = null;

    async function checkRunning() {
        const sentAt = Date.now();
        const entry = await api.get('/entries/running');
        syncClock(entry, sentAt);
        runningEntry.value = entry;
    }

    async function start(data = {}) {
        const sentAt = Date.now();
        const entry = await api.post('/entries/start', data);
        syncClock(entry, sentAt);
        runningEntry.value = entry;
        startHeartbeat();
        return runningEntry.value;
    }

    async function stop() {
        await api.post('/entries/stop');
        runningEntry.value = null;
        stopHeartbeat();
    }

    async function stopAt(endTime) {
        await api.post('/entries/stop-at', { end_time: endTime });
        runningEntry.value = null;
        stopHeartbeat();
    }

    async function heartbeat() {
        await api.post('/entries/heartbeat');
    }

    function startHeartbeat() {
        stopHeartbeat();
        heartbeatInterval = setInterval(heartbeat, 60000);
    }

    function stopHeartbeat() {
        if (heartbeatInterval) {
            clearInterval(heartbeatInterval);
            heartbeatInterval = null;
        }
    }

    onUnmounted(() => stopHeartbeat());

    return { runningEntry, checkRunning, start, stop, stopAt, startHeartbeat, stopHeartbeat };
}
