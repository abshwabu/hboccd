<script setup>
import { onMounted, ref } from 'vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();

const lists = ref([]);
const selected = ref(null);
const message = ref('');
const error = ref('');

async function loadLists() {
    error.value = '';
    const branchId = auth.user?.default_branch_id || 1;
    const resp = await fetch(`/api/field/v1/pick-lists?branch_id=${branchId}&status=created`, {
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
        if (l.picked_units === null || l.picked_units === undefined) {
            l.picked_units = l.qty_units;
        }
        l.short_reason = l.short_reason || '';
    });
    selected.value = clone;
    message.value = '';
    error.value = '';
}

function adjustQty(line, delta) {
    line.picked_units = Math.max(0, Math.min(line.qty_units, Number(line.picked_units || 0) + delta));
}

async function submitPick() {
    if (!selected.value) return;
    error.value = '';
    message.value = '';

    const payload = {
        lines: selected.value.lines.map((l) => ({
            line_id: l.id,
            picked_units: Number(l.picked_units || 0),
            short_reason: Number(l.picked_units || 0) < l.qty_units ? l.short_reason || null : null,
        })),
    };

    if (!navigator.onLine) {
        const cmd = await sync.enqueue('pick_list_submit', { pick_list_id: selected.value.id, ...payload });
        message.value = `Offline: queued pick (${cmd.uuid.slice(0, 8)}…).`;
        return;
    }

    const resp = await fetch(`/api/field/v1/pick-lists/${selected.value.id}/pick`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': crypto.randomUUID(),
        },
        body: JSON.stringify(payload),
    });

    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = json.message || 'Pick submission failed.';
        return;
    }

    message.value = `Pick list ${json.data.pick_no} marked PICKED. Hand over to Checker for verification.`;
    selected.value = null;
    await loadLists();
}

onMounted(loadLists);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Warehouse Picking</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">Picker Route &amp; Short-Pick</h1>
            <p class="mt-1 text-sm text-slate-500">Lines sorted by location path for one-pass FEFO picking.</p>
        </header>

        <p v-if="message" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ message }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <section v-if="!selected" class="space-y-3">
            <div v-if="lists.length === 0" class="rounded-xl border bg-white p-4 text-sm text-slate-500">
                No open pick lists to pick.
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
                    <p class="text-xs text-slate-500">{{ pl.source_type }} #{{ pl.source_id }} · {{ pl.lines.length }} lines</p>
                </div>
                <span class="text-xs font-bold text-red-600">Pick →</span>
            </button>
        </section>

        <section v-else class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-bold text-slate-900">{{ selected.pick_no }}</h2>
                <button type="button" class="text-xs underline text-slate-500" @click="selected = null">Back</button>
            </div>

            <div v-for="line in selected.lines" :key="line.id" class="space-y-3 rounded-2xl border bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="rounded bg-slate-100 px-2 py-1 font-mono text-xs font-bold">{{ line.location_path }}</span>
                    <span class="text-xs text-slate-500">Target: {{ line.qty_units }} units (Drop #{{ line.drop_sequence }})</span>
                </div>
                <div class="flex items-center gap-3">
                    <button type="button" class="h-12 w-12 rounded-xl bg-slate-200 text-xl font-bold" @click="adjustQty(line, -24)">-24</button>
                    <input v-model.number="line.picked_units" type="number" min="0" :max="line.qty_units" class="h-12 flex-1 rounded-xl border text-center text-lg font-bold" />
                    <button type="button" class="h-12 w-12 rounded-xl bg-slate-200 text-xl font-bold" @click="adjustQty(line, 24)">+24</button>
                    <button type="button" class="h-12 rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white" @click="line.picked_units = line.qty_units">Full ✓</button>
                </div>
                <div v-if="line.picked_units < line.qty_units" class="rounded-xl bg-amber-50 p-3">
                    <p class="mb-1 text-xs font-bold text-amber-800">Short-Pick Reason Required (short {{ line.qty_units - line.picked_units }} units):</p>
                    <select v-model="line.short_reason" class="w-full rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm">
                        <option value="">Select reason…</option>
                        <option value="S">S — Stock-out</option>
                        <option value="D">D — Damaged</option>
                        <option value="L">L — Lost / Missing</option>
                        <option value="O">O — Other</option>
                    </select>
                </div>
            </div>

            <button
                type="button"
                class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-red-600 px-5 text-base font-semibold text-white"
                @click="submitPick"
            >
                Complete Pick
            </button>
        </section>
    </main>
</template>
