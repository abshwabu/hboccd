<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../lib/api';
import { useSyncStore } from '../stores/sync';

const sync = useSyncStore();
const trips = ref([]);
const selectedTripId = ref('');
const notice = ref('');
const conflicts = ref([]);

const fullGoods = ref({ product_id: '', counted_units: 0 });
const empties = ref({ returnable_item_id: '', condition: 'good', counted_qty: 0 });

async function loadTrips() {
    try {
        const res = await api.get('/van/trips');
        trips.value = res.data?.data ?? [];
        if (trips.value.length > 0 && !selectedTripId.value) {
            selectedTripId.value = String(trips.value[0].id);
        }
    } catch {
        notice.value = 'Offline: trips will sync when online.';
    }
}

async function confirmLoad() {
    if (!selectedTripId.value) return;
    const uuid = crypto.randomUUID();
    const payload = { client_uuid: uuid };
    try {
        const res = await api.post(`/van/trips/${selectedTripId.value}/confirm-opening`, payload);
        conflicts.value = res.data?.data?.conflicts ?? [];
        notice.value = 'Van opening load confirmed.';
        await loadTrips();
    } catch {
        await sync.enqueue('van.confirm_opening', { trip_id: Number(selectedTripId.value), ...payload });
        notice.value = 'Queued opening load confirmation offline.';
    }
}

async function submitReturnCount() {
    if (!selectedTripId.value) return;
    const uuid = crypto.randomUUID();
    const payload = {
        client_uuid: uuid,
        full_goods: fullGoods.value.product_id
            ? [{ product_id: Number(fullGoods.value.product_id), counted_units: Number(fullGoods.value.counted_units) }]
            : [],
        empties: empties.value.returnable_item_id
            ? [
                {
                    returnable_item_id: Number(empties.value.returnable_item_id),
                    condition: empties.value.condition,
                    counted_qty: Number(empties.value.counted_qty),
                },
            ]
            : [],
    };
    try {
        const res = await api.post(`/van/trips/${selectedTripId.value}/return-count`, payload);
        conflicts.value = res.data?.data?.conflicts ?? [];
        notice.value = 'Return count submitted (server totals applied).';
        await loadTrips();
    } catch {
        await sync.enqueue('van.return_count', { trip_id: Number(selectedTripId.value), ...payload });
        notice.value = 'Queued return count offline.';
    }
}

onMounted(loadTrips);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Storekeeper</p>
            <h1 class="mt-1 text-lg font-bold text-slate-900">Van Loading &amp; Return Count</h1>
            <p v-if="notice" class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs text-slate-700">{{ notice }}</p>
        </header>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3">
            <label class="block text-xs font-semibold text-slate-600">Select Van Trip</label>
            <select v-model="selectedTripId" class="w-full rounded-lg border px-3 py-2 text-sm">
                <option v-for="t in trips" :key="t.id" :value="String(t.id)">
                    {{ t.trip_no }} · {{ t.vehicle }} ({{ t.status }})
                </option>
            </select>

            <button type="button" class="w-full rounded-xl bg-red-600 py-2.5 text-sm font-semibold text-white" @click="confirmLoad">
                Confirm Van Loading
            </button>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
            <h2 class="text-sm font-bold text-slate-900">Return Count (Full Goods + Empties)</h2>
            <input v-model="fullGoods.product_id" type="number" placeholder="Full Goods Product ID" class="w-full rounded-lg border px-3 py-2 text-sm" />
            <input v-model="fullGoods.counted_units" type="number" min="0" placeholder="Returned Units" class="w-full rounded-lg border px-3 py-2 text-sm" />
            <input v-model="empties.returnable_item_id" type="number" placeholder="Returnable Item ID" class="w-full rounded-lg border px-3 py-2 text-sm" />
            <select v-model="empties.condition" class="w-full rounded-lg border px-3 py-2 text-sm">
                <option value="good">Good</option>
                <option value="damaged">Damaged</option>
                <option value="foreign">Foreign</option>
                <option value="broken">Broken</option>
            </select>
            <input v-model="empties.counted_qty" type="number" min="0" placeholder="Empties Counted Qty" class="w-full rounded-lg border px-3 py-2 text-sm" />
            <button type="button" class="w-full rounded-xl bg-slate-900 py-2.5 text-sm font-semibold text-white" @click="submitReturnCount">
                Submit Return Count
            </button>
        </section>
    </main>
</template>
