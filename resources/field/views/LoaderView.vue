<script setup>
import { onMounted, ref } from 'vue';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();
const lists = ref([]);
const selected = ref(null);
const message = ref('');
const error = ref('');

async function loadLists() {
    const branchId = auth.user?.default_branch_id || 1;
    const resp = await fetch(`/api/field/v1/pick-lists?branch_id=${branchId}&status=verified`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${auth.token}` },
    });
    if (resp.ok) {
        const json = await resp.json();
        lists.value = json.data || [];
    }
}

async function markLoaded() {
    if (!selected.value) return;
    error.value = '';
    const resp = await fetch(`/api/field/v1/pick-lists/${selected.value.id}/load`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': crypto.randomUUID(),
        },
    });
    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = json.message || 'Load confirmation failed.';
        return;
    }
    message.value = `Pick list ${json.data.pick_no} marked LOADED.`;
    selected.value = null;
    await loadLists();
}

onMounted(loadLists);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Loading Bay</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">Loader Sequence (Last Drop First)</h1>
        </header>

        <p v-if="message" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ message }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <section v-if="!selected" class="space-y-3">
            <div v-if="lists.length === 0" class="rounded-xl border bg-white p-4 text-sm text-slate-500">
                No verified pick lists ready to load.
            </div>
            <button
                v-for="pl in lists"
                :key="pl.id"
                type="button"
                class="flex w-full items-center justify-between rounded-2xl border bg-white p-4 text-left shadow-sm"
                @click="selected = pl"
            >
                <div>
                    <p class="font-bold text-slate-900">{{ pl.pick_no }}</p>
                    <p class="text-xs text-slate-500">{{ pl.truck_route_ref || 'Depot Pickup' }} · {{ pl.load_order_lines.length }} drops</p>
                </div>
                <span class="text-xs font-bold text-red-600">Load →</span>
            </button>
        </section>

        <section v-else class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900">{{ selected.pick_no }}</h2>
                <button type="button" class="text-xs underline text-slate-500" @click="selected = null">Back</button>
            </div>
            <ol class="space-y-2">
                <li v-for="(line, idx) in selected.load_order_lines" :key="line.id" class="flex items-center justify-between rounded-2xl border bg-white p-4 shadow-sm">
                    <div>
                        <p class="text-xs font-bold text-red-600">Load #{{ idx + 1 }} · Drop #{{ line.drop_sequence }}</p>
                        <p class="text-xs font-mono text-slate-600">{{ line.location_path }}</p>
                    </div>
                    <span class="text-base font-bold text-slate-900">{{ line.qty_units }} units</span>
                </li>
            </ol>
            <button
                type="button"
                class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-slate-900 px-5 text-base font-semibold text-white"
                @click="markLoaded"
            >
                Confirm Vehicle Loaded
            </button>
        </section>
    </main>
</template>
