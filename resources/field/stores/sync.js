import { defineStore } from 'pinia';
import { ref } from 'vue';
import { offlineQueue } from '../db/offlineQueue';
import { useAuthStore } from './auth';

export const useSyncStore = defineStore('sync', () => {
    const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const isSyncing = ref(false);
    const pendingCommands = ref([]);
    const rejectedCommands = ref([]);
    const lastSyncAt = ref(null);
    const lastError = ref('');

    let intervalId = null;

    async function refresh() {
        pendingCommands.value = await offlineQueue.listPending();
        rejectedCommands.value = await offlineQueue.listRejected();
    }

    async function enqueue(type, payload = {}) {
        const command = await offlineQueue.enqueue(type, payload);
        await refresh();

        if (isOnline.value) {
            void syncNow();
        }

        return command;
    }

    async function syncNow(force = false) {
        const auth = useAuthStore();

        if (isSyncing.value || !isOnline.value || !auth.token) {
            return;
        }

        isSyncing.value = true;
        lastError.value = '';

        try {
            const result = await offlineQueue.syncNow({
                token: auth.token,
                force,
            });

            if (result.error) {
                lastError.value = result.error;
            } else {
                lastSyncAt.value = new Date().toISOString();
            }
        } finally {
            await refresh();
            isSyncing.value = false;
        }
    }

    async function retryRejected(uuid) {
        await offlineQueue.retryRejected(uuid);
        await refresh();
        await syncNow(true);
    }

    async function removeCommand(uuid) {
        await offlineQueue.remove(uuid);
        await refresh();
    }

    function startBackgroundSync() {
        if (typeof window === 'undefined') {
            return;
        }

        const handleOnline = () => {
            isOnline.value = true;
            void syncNow(true);
        };

        const handleOffline = () => {
            isOnline.value = false;
        };

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        if (intervalId === null) {
            intervalId = window.setInterval(() => {
                if (isOnline.value) {
                    void syncNow(false);
                }
            }, 15000);
        }

        void refresh();
    }

    return {
        isOnline,
        isSyncing,
        pendingCommands,
        rejectedCommands,
        lastSyncAt,
        lastError,
        refresh,
        enqueue,
        syncNow,
        retryRejected,
        removeCommand,
        startBackgroundSync,
    };
});
