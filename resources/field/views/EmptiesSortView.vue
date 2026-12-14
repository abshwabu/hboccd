<script setup>
import { computed, onMounted, ref } from 'vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();

const receipts = ref([]);
const selected = ref(null);
const loading = ref(false);
const message = ref('');
const error = ref('');

async function loadReceipts() {
    loading.value = true;
    error.value = '';
    try {
        const branchId = auth.user?.default_branch_id || 1;
        const resp = await fetch(`/api/field/v1/empties-receipts?branch_id=${branchId}`, {
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
            },
        });
        if (!resp.ok) {
            throw new Error(`Failed to load empties receipts (${resp.status})`);
        }
        const json = await resp.json();
        receipts.value = json.data || [];
    } catch (e) {
        error.value = e.message || 'Could not load empties receipts.';
    } finally {
        loading.value = false;
    }
}

function selectReceipt(receipt) {
    selected.value = JSON.parse(JSON.stringify(receipt));
    message.value = '';
    error.value = '';
}

const sortValid = computed(() => {
    if (!selected.value) return false;
    return selected.value.lines.every((l) => {
        const recounted = Number(l.qty_recounted_at_warehouse || 0);
        const sum =
            Number(l.qty_good || 0) +
            Number(l.qty_damaged || 0) +
            Number(l.qty_foreign || 0) +
            Number(l.qty_broken || 0);
        return recounted === sum;
    });
});

async function submitRecountSort() {
    if (!selected.value || !sortValid.value) return;
    error.value = '';
    message.value = '';

    const payload = {
        lines: selected.value.lines.map((l) => ({
            line_id: l.id,
            qty_recounted_at_warehouse: Number(l.qty_recounted_at_warehouse || 0),
            qty_good: Number(l.qty_good || 0),
            qty_damaged: Number(l.qty_damaged || 0),
            qty_foreign: Number(l.qty_foreign || 0),
            qty_broken: Number(l.qty_broken || 0),
        })),
    };

    if (!navigator.onLine) {
        const cmd = await sync.enqueue('empties_recount_sort', {
            receipt_id: selected.value.id,
            ...payload,
        });
        message.value = `Offline: queued sort (${cmd.uuid.slice(0, 8)}…).`;
        return;
    }

    const resp = await fetch(`/api/field/v1/empties-receipts/${selected.value.id}/recount-sort`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': crypto.randomUUID(),
        },
        body: JSON.stringify(payload),
    });

    if (!resp.ok) {
        const err = await resp.json().catch(() => ({}));
        error.value = err.message || `Sort failed (${resp.status})`;
        return;
    }

    const json = await resp.json();
    message.value = `Recount & sort saved for ${json.data.receipt_no}. Credit: ${json.data.total_credit_etb} ETB.`;
    selected.value = null;
    await loadReceipts();
}

onMounted(loadReceipts);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Empties Area</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">Empties Counting &amp; Sorting</h1>
            <p class="mt-1 text-sm text-slate-500">
                Recount incoming empties at the warehouse and sort into Good, Damaged, Foreign, and Broken.
            </p>
        </header>

        <p v-if="message" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ message }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <section v-if="!selected" class="space-y-3">
            <div v-if="loading" class="text-sm text-slate-500">Loading receipts…</div>
            <div v-else-if="receipts.length === 0" class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-500">
                No empties receipts pending recount/sort.
            </div>
            <button
                v-for="r in receipts"
                :key="r.id"
                type="button"
                class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm active:bg-slate-50"
                @click="selectReceipt(r)"
            >
                <div>
                    <p class="font-bold text-slate-900">{{ r.receipt_no }}</p>
                    <p class="text-xs text-slate-500">{{ r.reference_type }} · {{ r.status }} · {{ r.sort_completed ? 'Sorted' : 'Needs Sort' }}</p>
                </div>
                <span class="text-xs font-bold text-red-600">Sort →</span>
            </button>
        </section>

        <section v-else class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-bold text-slate-900">{{ selected.receipt_no }}</h2>
                <button type="button" class="text-xs font-semibold text-slate-500 underline" @click="selected = null">
                    Back to list
                </button>
            </div>

            <div v-for="line in selected.lines" :key="line.id" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm font-bold text-slate-800">
                    Line #{{ line.id }} · Source count: {{ line.qty_counted_at_source }}
                </p>
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <label class="block">
                        <span class="font-semibold text-slate-600">Recounted</span>
                        <input v-model.number="line.qty_recounted_at_warehouse" type="number" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base" />
                    </label>
                    <label class="block">
                        <span class="font-semibold text-emerald-700">Good</span>
                        <input v-model.number="line.qty_good" type="number" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base" />
                    </label>
                    <label class="block">
                        <span class="font-semibold text-amber-700">Damaged</span>
                        <input v-model.number="line.qty_damaged" type="number" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base" />
                    </label>
                    <label class="block">
                        <span class="font-semibold text-red-700">Foreign (0 credit)</span>
                        <input v-model.number="line.qty_foreign" type="number" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base" />
                    </label>
                    <label class="block">
                        <span class="font-semibold text-red-700">Broken (0 credit)</span>
                        <input v-model.number="line.qty_broken" type="number" min="0" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-base" />
                    </label>
                </div>
            </div>

            <button
                type="button"
                :disabled="!sortValid"
                class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-red-600 px-5 text-base font-semibold text-white disabled:bg-slate-300"
                @click="submitRecountSort"
            >
                Save Recount &amp; Sort
            </button>
        </section>
    </main>
</template>
