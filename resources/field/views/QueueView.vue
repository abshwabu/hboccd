<script setup>
import { useSyncStore } from '../stores/sync';

const sync = useSyncStore();
</script>

<template>
    <main class="mx-auto max-w-lg space-y-5 px-4 py-5 pb-24">
        <div class="flex items-center justify-between">
            <h1 class="text-xl font-bold text-slate-900">Offline Queue</h1>
            <button
                type="button"
                class="min-h-[44px] rounded-xl bg-red-600 px-4 text-sm font-semibold text-white disabled:opacity-50"
                :disabled="!sync.isOnline || sync.isSyncing"
                @click="sync.syncNow(true)"
            >
                {{ sync.isSyncing ? 'Syncing…' : 'Sync Now' }}
            </button>
        </div>

        <section class="space-y-2">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">
                Pending ({{ sync.pendingCommands.length }})
            </h2>
            <p
                v-if="sync.pendingCommands.length === 0"
                class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-500"
            >
                No pending commands.
            </p>
            <div
                v-for="cmd in sync.pendingCommands"
                :key="cmd.uuid"
                class="rounded-xl border border-slate-200 bg-white p-4 text-sm"
            >
                <div class="flex items-center justify-between font-semibold text-slate-900">
                    <span>{{ cmd.type }}</span>
                    <span class="text-xs text-slate-500">Attempts: {{ cmd.attempts }}</span>
                </div>
                <p class="mt-1 font-mono text-xs text-slate-500">{{ cmd.uuid }}</p>
                <p v-if="cmd.lastError" class="mt-1 text-xs text-amber-700">{{ cmd.lastError }}</p>
            </div>
        </section>

        <section v-if="sync.rejectedCommands.length > 0" class="space-y-2">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-red-600">
                Rejected ({{ sync.rejectedCommands.length }})
            </h2>
            <div
                v-for="cmd in sync.rejectedCommands"
                :key="cmd.uuid"
                class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm"
            >
                <div class="font-semibold text-red-900">{{ cmd.type }}</div>
                <p class="mt-1 text-xs text-red-700">{{ cmd.lastError }}</p>
                <div class="mt-3 flex gap-2">
                    <button
                        type="button"
                        class="min-h-[44px] flex-1 rounded-lg bg-red-600 px-3 text-xs font-semibold text-white"
                        @click="sync.retryRejected(cmd.uuid)"
                    >
                        Retry
                    </button>
                    <button
                        type="button"
                        class="min-h-[44px] flex-1 rounded-lg border border-red-300 bg-white px-3 text-xs font-semibold text-red-700"
                        @click="sync.removeCommand(cmd.uuid)"
                    >
                        Discard
                    </button>
                </div>
            </div>
        </section>
    </main>
</template>
