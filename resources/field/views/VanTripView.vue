<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../lib/api';
import { useSyncStore } from '../stores/sync';

const sync = useSyncStore();
const trips = ref([]);
const selectedTrip = ref(null);
const loading = ref(false);
const notice = ref('');
const conflicts = ref([]);

const breakageForm = ref({ product_id: '', qty: 1, reason: '', photo: '' });
const expenseForm = ref({ category: 'fuel', amount: '', receipt_photo: '' });
const returnForm = ref({ product_id: '', counted_units: 0, client_expected_cash: '' });

async function loadTrips() {
    loading.value = true;
    try {
        const res = await api.get('/van/trips', { params: { mine_only: 1 } });
        trips.value = res.data?.data ?? [];
        if (trips.value.length > 0 && !selectedTrip.value) {
            selectedTrip.value = trips.value[0];
        }
    } catch {
        notice.value = 'Offline mode: showing cached state; actions will queue.';
    } finally {
        loading.value = false;
    }
}

async function submitOrQueue(endpoint, commandType, payload) {
    const clientUuid = crypto.randomUUID();
    const body = { ...payload, client_uuid: clientUuid };
    try {
        const res = await api.post(endpoint, body);
        const data = res.data?.data ?? {};
        conflicts.value = data.conflicts ?? [];
        notice.value = conflicts.value.length
            ? 'Synced — server totals won on one or more fields (see differences below).'
            : 'Saved successfully.';
        await loadTrips();
    } catch {
        await sync.enqueue(commandType, body);
        notice.value = `Offline: queued ${commandType} (${clientUuid.slice(0, 8)}…).`;
    }
}

async function confirmOpening() {
    if (!selectedTrip.value) return;
    await submitOrQueue(
        `/van/trips/${selectedTrip.value.id}/confirm-opening`,
        'van.confirm_opening',
        {
            confirmed_units: (selectedTrip.value.load_lines ?? []).map((l) => ({
                product_id: l.product_id,
                qty_units: l.opening_units,
            })),
        },
    );
}

async function submitBreakage() {
    if (!selectedTrip.value) return;
    await submitOrQueue(
        `/van/trips/${selectedTrip.value.id}/breakage`,
        'van.record_breakage',
        {
            product_id: Number(breakageForm.value.product_id),
            qty: Number(breakageForm.value.qty),
            reason: breakageForm.value.reason,
            photo: breakageForm.value.photo || 'captures/breakage.jpg',
        },
    );
}

async function submitExpense() {
    if (!selectedTrip.value) return;
    await submitOrQueue(
        `/van/trips/${selectedTrip.value.id}/expense`,
        'van.record_expense',
        {
            category: expenseForm.value.category,
            amount: String(expenseForm.value.amount),
            receipt_photo: expenseForm.value.receipt_photo || 'captures/receipt.jpg',
        },
    );
}

async function submitReturnCount() {
    if (!selectedTrip.value) return;
    await submitOrQueue(
        `/van/trips/${selectedTrip.value.id}/return-count`,
        'van.return_count',
        {
            full_goods: [
                {
                    product_id: Number(returnForm.value.product_id),
                    counted_units: Number(returnForm.value.counted_units),
                },
            ],
            empties: [],
            client_expected_totals: returnForm.value.client_expected_cash
                ? { expected_cash: String(returnForm.value.client_expected_cash) }
                : null,
        },
    );
}

async function signTrip() {
    if (!selectedTrip.value) return;
    await submitOrQueue(`/van/trips/${selectedTrip.value.id}/sign`, 'van.sign', {});
}

onMounted(loadTrips);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Van Salesman</p>
            <h1 class="mt-1 text-lg font-bold text-slate-900">My Van Trip</h1>
            <p v-if="notice" class="mt-2 rounded-lg bg-slate-100 px-3 py-2 text-xs font-medium text-slate-700">
                {{ notice }}
            </p>
        </header>

        <section v-if="conflicts.length" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs">
            <p class="font-bold text-amber-900">Server Totals Won (Conflict Differences)</p>
            <ul class="mt-1 list-disc pl-4 text-amber-800">
                <li v-for="c in conflicts" :key="c.field">
                    {{ c.field }}: client {{ c.client_value }} vs server {{ c.server_value }}
                </li>
            </ul>
        </section>

        <section v-if="selectedTrip" class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-900">{{ selectedTrip.trip_no }}</span>
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold">{{ selectedTrip.status }}</span>
                </div>
                <p class="text-xs text-slate-500">Vehicle {{ selectedTrip.vehicle }} · {{ selectedTrip.trip_date }}</p>
                <button
                    type="button"
                    class="w-full rounded-xl bg-red-600 py-2.5 text-sm font-semibold text-white"
                    @click="confirmOpening"
                >
                    Confirm Opening Count
                </button>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                <h2 class="text-sm font-bold text-slate-900">Record Breakage (Photo Required)</h2>
                <input v-model="breakageForm.product_id" type="number" placeholder="Product ID" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="breakageForm.qty" type="number" min="1" placeholder="Units broken" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="breakageForm.reason" type="text" placeholder="Reason" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="breakageForm.photo" type="text" placeholder="Photo path / capture ref" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <button type="button" class="w-full rounded-xl bg-slate-900 py-2 text-sm font-semibold text-white" @click="submitBreakage">
                    Save Breakage
                </button>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                <h2 class="text-sm font-bold text-slate-900">Record Expense (Receipt Photo)</h2>
                <input v-model="expenseForm.category" type="text" placeholder="Category (fuel, toll...)" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="expenseForm.amount" type="text" placeholder="Amount (ETB)" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="expenseForm.receipt_photo" type="text" placeholder="Receipt photo ref" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <button type="button" class="w-full rounded-xl bg-slate-900 py-2 text-sm font-semibold text-white" @click="submitExpense">
                    Save Expense
                </button>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2">
                <h2 class="text-sm font-bold text-slate-900">Return Count &amp; Sign-Off</h2>
                <input v-model="returnForm.product_id" type="number" placeholder="Product ID" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <input v-model="returnForm.counted_units" type="number" min="0" placeholder="Counted return units" class="w-full rounded-lg border px-3 py-2 text-sm" />
                <button type="button" class="w-full rounded-xl bg-slate-800 py-2 text-sm font-semibold text-white" @click="submitReturnCount">
                    Submit Return Count
                </button>
                <button type="button" class="w-full rounded-xl bg-emerald-600 py-2 text-sm font-semibold text-white" @click="signTrip">
                    Sign Trip Settlement
                </button>
            </div>
        </section>
    </main>
</template>
