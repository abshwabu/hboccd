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
    const resp = await fetch(`/api/field/v1/pick-lists?branch_id=${branchId}&status=picked`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${auth.token}` },
    });
    if (resp.ok) {
        const json = await resp.json();
        lists.value = json.data || [];
    }
}

function selectList(pl) {
    const clone = JSON.parse(JSON.stringify(pl));
    clone.lines.forEach((l) => {
        l.verified_units = l.picked_units ?? l.qty_units;
    });
    selected.value = clone;
    message.value = '';
    error.value = '';
}

async function submitVerification() {
    if (!selected.value) return;
    error.value = '';
    const resp = await fetch(`/api/field/v1/pick-lists/${selected.value.id}/verify`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': crypto.randomUUID(),
        },
        body: JSON.stringify({
            lines: selected.value.lines.map((l) => ({
                line_id: l.id,
                verified_units: Number(l.verified_units || 0),
            })),
        }),
    });
    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = json.message || 'Verification failed (SoD Rule 5 prevents self-verification).';
        return;
    }
    message.value = `Pick list ${json.data.pick_no} VERIFIED. Ready for Loader.`;
    selected.value = null;
    await loadLists();
}

onMounted(loadLists);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Second-Person Check (SoD Rule 5)</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">Checker Verification</h1>
        </header>

        <p v-if="message" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ message }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <section v-if="!selected" class="space-y-3">
            <div v-if="lists.length === 0" class="rounded-xl border bg-white p-4 text-sm text-slate-500">
                No picked lists awaiting verification.
            </div>
            <button
                v-for="pl in lists"
                :key="pl.id"
                type="button"
                class="flex w-full items-center justify-between rounded-2xl border bg-white p-4 text-left shadow-sm"
                @click="selectList(pl)"
            >
                <div>
                    <p class="font-bold text-slate-900">{{ pl.pick_no }}</p>
                    <p class="text-xs text-slate-500">{{ pl.lines.length }} lines picked</p>
                </div>
                <span class="text-xs font-bold text-red-600">Verify →</span>
            </button>
        </section>

        <section v-else class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900">{{ selected.pick_no }}</h2>
                <button type="button" class="text-xs underline text-slate-500" @click="selected = null">Back</button>
            </div>
            <div v-for="line in selected.lines" :key="line.id" class="flex items-center justify-between rounded-2xl border bg-white p-4 shadow-sm">
                <div>
                    <p class="text-xs font-mono font-bold">{{ line.location_path }}</p>
                    <p class="text-xs text-slate-500">Picked: {{ line.picked_units }} / {{ line.qty_units }} units</p>
                </div>
                <input v-model.number="line.verified_units" type="number" min="0" :max="line.qty_units" class="h-11 w-24 rounded-xl border text-center text-base font-bold" />
            </div>
            <button
                type="button"
                class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-emerald-600 px-5 text-base font-semibold text-white"
                @click="submitVerification"
            >
                Confirm &amp; Sign Verification
            </button>
        </section>
    </main>
</template>
