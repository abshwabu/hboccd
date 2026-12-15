<script setup>
import { ref } from 'vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();
const notice = ref('');

async function enqueuePing() {
    const cmd = await sync.enqueue('ping', { message: 'field-check' });
    notice.value = `Queued command ${cmd.uuid.slice(0, 8)}…`;
}
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Field Operations</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">
                Welcome, {{ auth.user?.name || 'Operator' }}
            </h1>
            <p class="mt-1 text-sm text-slate-500">
                Offline-ready field shell. Operational workflows plug into this shell in subsequent modules.
            </p>
        </header>

        <section class="grid grid-cols-2 gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium text-slate-500">Pending Sync</p>
                <p class="mt-1 text-2xl font-bold text-slate-900">{{ sync.pendingCommands.length }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
                <p class="text-xs font-medium text-slate-500">Rejected</p>
                <p class="mt-1 text-2xl font-bold text-red-600">{{ sync.rejectedCommands.length }}</p>
            </div>
        </section>

        <section class="grid gap-3">
            <RouterLink
                to="/gate"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Gate Security Log</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/receiving"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Blind Receiving Count</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/putaway"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Putaway Confirmation</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/van-trip"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Van Salesman Trip</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/van-storekeeper"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Van Loading &amp; Return Count</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/my-payslips"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>My Payslips</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/count"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Warehouse Blind Count &amp; Recount</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/quarantine"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Quarantine Evidence Photo</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/empties"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Empties Counting &amp; Sorting</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/gate-out"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Security Gate-Out &amp; Inspection</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/pick"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Warehouse Picker Route</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/verify"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Checker Pick Verification</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
            <RouterLink
                to="/load"
                class="flex min-h-[56px] items-center justify-between rounded-2xl border border-slate-200 bg-white px-4 py-3 font-semibold text-slate-900 shadow-sm active:bg-slate-50"
            >
                <span>Loader Sequence (Last Drop First)</span>
                <span class="text-xs font-bold text-red-600">Open →</span>
            </RouterLink>
        </section>

        <button
            type="button"
            class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-slate-900 px-5 text-base font-semibold text-white active:bg-slate-800"
            @click="enqueuePing"
        >
            Queue Connectivity Ping
        </button>

        <p v-if="notice" class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800">
            {{ notice }}
        </p>
    </main>
</template>
