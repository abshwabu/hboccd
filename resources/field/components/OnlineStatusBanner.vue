<script setup>
import { useSyncStore } from '../stores/sync';

const sync = useSyncStore();
</script>

<template>
    <div
        role="status"
        class="flex items-center justify-between px-4 py-3 text-sm font-medium"
        :class="
            sync.isOnline
                ? 'bg-emerald-600 text-white'
                : 'bg-amber-500 text-slate-950'
        "
    >
        <div class="flex items-center gap-2">
            <span
                class="inline-block h-2.5 w-2.5 rounded-full"
                :class="sync.isOnline ? 'bg-white' : 'bg-slate-950'"
            />
            <span>
                {{ sync.isOnline ? 'Online' : 'Offline — changes queued locally' }}
            </span>
        </div>
        <button
            v-if="sync.isOnline && sync.pendingCommands.length > 0"
            type="button"
            class="min-h-[36px] rounded-lg bg-white/20 px-3 py-1 text-xs font-semibold text-white active:bg-white/30"
            :disabled="sync.isSyncing"
            @click="sync.syncNow(true)"
        >
            {{ sync.isSyncing ? 'Syncing…' : `Sync (${sync.pendingCommands.length})` }}
        </button>
    </div>
</template>
