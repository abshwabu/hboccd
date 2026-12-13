import Dexie from 'dexie';

export const fieldDb = new Dexie('hboccd_field');

fieldDb.version(1).stores({
    commands: '++id, &uuid, status, nextRetryAt, createdAt',
});

export function generateUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const rand = (Math.random() * 16) | 0;
        const value = char === 'x' ? rand : (rand & 0x3) | 0x8;
        return value.toString(16);
    });
}

export function calculateBackoffMs(attempts, baseMs = 2000, maxMs = 60000) {
    return Math.min(maxMs, baseMs * Math.pow(2, Math.max(0, attempts)));
}

export class OfflineQueue {
    constructor(db = fieldDb) {
        this.db = db;
    }

    async enqueue(type, payload = {}) {
        const command = {
            uuid: generateUuid(),
            type,
            payload,
            createdAt: new Date().toISOString(),
            attempts: 0,
            status: 'pending',
            nextRetryAt: 0,
            lastError: null,
        };

        await this.db.commands.add(command);
        return command;
    }

    async listPending() {
        return this.db.commands.where('status').equals('pending').sortBy('createdAt');
    }

    async listRejected() {
        return this.db.commands.where('status').equals('rejected').sortBy('createdAt');
    }

    async countPending() {
        return this.db.commands.where('status').equals('pending').count();
    }

    async retryRejected(uuid) {
        await this.db.commands.where('uuid').equals(uuid).modify({
            status: 'pending',
            nextRetryAt: 0,
            lastError: null,
        });
    }

    async remove(uuid) {
        await this.db.commands.where('uuid').equals(uuid).delete();
    }

    async syncNow({ token, fetchImpl = fetch, force = false } = {}) {
        if (!token) {
            return { synced: 0, rejected: 0, skipped: true };
        }

        const now = Date.now();
        const pending = await this.listPending();
        const due = force ? pending : pending.filter((cmd) => (cmd.nextRetryAt || 0) <= now);

        if (due.length === 0) {
            return { synced: 0, rejected: 0, skipped: false };
        }

        try {
            const response = await fetchImpl('/api/field/v1/sync', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    Authorization: `Bearer ${token}`,
                },
                body: JSON.stringify({
                    commands: due.map((cmd) => ({
                        uuid: cmd.uuid,
                        type: cmd.type,
                        payload: cmd.payload,
                        created_at: cmd.createdAt,
                    })),
                }),
            });

            if (!response.ok) {
                throw new Error(`Sync failed with HTTP ${response.status}`);
            }

            const data = await response.json();
            const results = Array.isArray(data.results) ? data.results : [];
            let synced = 0;
            let rejected = 0;

            for (const result of results) {
                if (result.status === 'applied' || result.status === 'duplicate') {
                    await this.remove(result.uuid);
                    synced += 1;
                } else if (result.status === 'rejected') {
                    await this.db.commands.where('uuid').equals(result.uuid).modify({
                        status: 'rejected',
                        lastError: result.reason || 'Rejected by server',
                    });
                    rejected += 1;
                }
            }

            return { synced, rejected, skipped: false };
        } catch (error) {
            const message = error instanceof Error ? error.message : 'Network error';

            for (const cmd of due) {
                const nextAttempts = (cmd.attempts || 0) + 1;
                await this.db.commands.where('uuid').equals(cmd.uuid).modify({
                    attempts: nextAttempts,
                    nextRetryAt: Date.now() + calculateBackoffMs(nextAttempts),
                    lastError: message,
                });
            }

            return { synced: 0, rejected: 0, error: message };
        }
    }
}

export const offlineQueue = new OfflineQueue();
