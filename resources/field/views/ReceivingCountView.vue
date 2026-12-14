<script setup>
import { onMounted, ref } from 'vue';
import CameraCapture from '../components/CameraCapture.vue';
import NumericKeypad from '../components/NumericKeypad.vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();

const grns = ref([]);
const selectedGrn = ref(null);
const activeLineIdx = ref(0);
const saving = ref(false);
const notice = ref('');
const error = ref('');

function uuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

async function loadGrns() {
    if (!auth.token || !sync.isOnline) {
        return;
    }

    try {
        const resp = await fetch('/api/field/v1/goods-receipts', {
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
            },
        });
        if (resp.ok) {
            const payload = await resp.json();
            grns.value = (payload.data || []).map((g) => ({
                ...g,
                lines: (g.lines || []).map((l) => ({
                    ...l,
                    counted_qty: l.counted_qty ?? 0,
                    damaged_qty: l.damaged_qty ?? 0,
                    decision: l.decision || 'accept',
                    quality_issue: l.quality_issue || '',
                    batch_code: l.batch_code || '',
                    expiry_date: l.expiry_date || '',
                    client_uuid: l.client_uuid || uuid(),
                    capturedPhoto: null,
                })),
            }));
            if (!selectedGrn.value && grns.value.length > 0) {
                selectedGrn.value = grns.value[0];
            }
        }
    } catch {
        // Offline — keep loaded GRNs in memory.
    }
}

async function uploadPhotoIfPresent(grnId, line) {
    if (!line.capturedPhoto?.blob) {
        return;
    }

    const formData = new FormData();
    formData.append('file', line.capturedPhoto.blob, `grn-${grnId}-line-${line.id}.jpg`);

    await fetch(`/api/field/v1/goods-receipts/${grnId}/lines/${line.id}/photos`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
        },
        body: formData,
    });
}

async function saveCount() {
    if (!selectedGrn.value) {
        return;
    }

    notice.value = '';
    error.value = '';
    saving.value = true;

    const payload = {
        grn_id: selectedGrn.value.id,
        lines: selectedGrn.value.lines.map((l) => ({
            line_id: l.id,
            product_id: l.product_id,
            counted_qty: Number(l.counted_qty || 0),
            damaged_qty: Number(l.damaged_qty || 0),
            batch_code: l.batch_code || null,
            expiry_date: l.expiry_date || null,
            quality_issue: l.quality_issue || null,
            decision: l.decision || 'accept',
            client_uuid: l.client_uuid,
        })),
        empties_received: [],
        empties_returned: [],
    };

    try {
        if (!sync.isOnline) {
            await sync.enqueue('receiving.grn.blind_count', payload);
            notice.value = `Count for ${selectedGrn.value.grn_no} queued offline (idempotent by line UUID).`;
            return;
        }

        for (const line of selectedGrn.value.lines) {
            await uploadPhotoIfPresent(selectedGrn.value.id, line);
        }

        const resp = await fetch(`/api/field/v1/goods-receipts/${selectedGrn.value.id}/blind-count`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
                'Idempotency-Key': uuid(),
            },
            body: JSON.stringify(payload),
        });

        const body = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            error.value = body.message || 'Unable to save blind count.';
            return;
        }

        notice.value = `Blind count saved for ${selectedGrn.value.grn_no}. Ready for comparison.`;
        await loadGrns();
    } catch {
        await sync.enqueue('receiving.grn.blind_count', payload);
        notice.value = `Connection dropped — count queued for automatic sync on reconnect.`;
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    void loadGrns();
});
</script>

<template>
    <main class="mx-auto max-w-lg space-y-5 px-4 py-5 pb-24">
        <header>
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Blind Receiving Count</p>
            <h1 class="text-xl font-bold text-slate-900">Count Physical Cases</h1>
            <p class="text-xs text-slate-500">Ordered and delivery note quantities stay hidden until count is saved.</p>
        </header>

        <p v-if="notice" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ notice }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <div v-if="grns.length === 0" class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
            No open GRNs available for counting.
        </div>

        <template v-else-if="selectedGrn">
            <label class="block text-xs font-semibold uppercase text-slate-500">
                Active GRN
                <select
                    v-model="selectedGrn"
                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-base font-semibold text-slate-900"
                    @change="activeLineIdx = 0"
                >
                    <option v-for="g in grns" :key="g.id" :value="g">
                        {{ g.grn_no }} ({{ g.status }})
                    </option>
                </select>
            </label>

            <div class="flex gap-2 overflow-x-auto pb-1">
                <button
                    v-for="(line, idx) in selectedGrn.lines"
                    :key="line.id"
                    type="button"
                    class="shrink-0 rounded-xl px-3 py-2 text-xs font-bold"
                    :class="idx === activeLineIdx ? 'bg-red-600 text-white' : 'bg-white border border-slate-200 text-slate-700'"
                    @click="activeLineIdx = idx"
                >
                    {{ line.product_code || `SKU #${line.product_id}` }} ({{ line.counted_qty }})
                </button>
            </div>

            <section
                v-if="selectedGrn.lines[activeLineIdx]"
                class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div>
                    <p class="text-base font-bold text-slate-900">
                        {{ selectedGrn.lines[activeLineIdx].product_name || selectedGrn.lines[activeLineIdx].product_code }}
                    </p>
                    <p class="text-xs text-slate-500">SKU: {{ selectedGrn.lines[activeLineIdx].product_code }}</p>
                </div>

                <NumericKeypad
                    v-model="selectedGrn.lines[activeLineIdx].counted_qty"
                    label="Counted Cases"
                />

                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-xs font-semibold text-slate-700">
                        Damaged Cases
                        <input
                            v-model.number="selectedGrn.lines[activeLineIdx].damaged_qty"
                            type="number"
                            min="0"
                            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base"
                        />
                    </label>

                    <label class="block text-xs font-semibold text-slate-700">
                        Decision
                        <select
                            v-model="selectedGrn.lines[activeLineIdx].decision"
                            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-base"
                        >
                            <option value="accept">Accept</option>
                            <option value="quarantine">Quarantine (Photo Req.)</option>
                            <option value="reject">Reject (Photo Req.)</option>
                        </select>
                    </label>

                    <label class="block text-xs font-semibold text-slate-700">
                        Batch Code
                        <input
                            v-model="selectedGrn.lines[activeLineIdx].batch_code"
                            type="text"
                            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                        />
                    </label>

                    <label class="block text-xs font-semibold text-slate-700">
                        Expiry Date
                        <input
                            v-model="selectedGrn.lines[activeLineIdx].expiry_date"
                            type="date"
                            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-sm"
                        />
                    </label>
                </div>

                <label class="block text-xs font-semibold text-slate-700">
                    Quality Issue (if any)
                    <select
                        v-model="selectedGrn.lines[activeLineIdx].quality_issue"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm"
                    >
                        <option value="">None</option>
                        <option value="broken">Broken</option>
                        <option value="leaking">Leaking</option>
                        <option value="dented">Dented</option>
                        <option value="low_fill">Low Fill</option>
                        <option value="label">Label Defect</option>
                        <option value="pallet">Pallet Damage</option>
                        <option value="other">Other</option>
                    </select>
                </label>

                <CameraCapture
                    label="Capture Quality / Damage Photo (REC-05)"
                    @captured="selectedGrn.lines[activeLineIdx].capturedPhoto = $event"
                />
            </section>

            <button
                type="button"
                :disabled="saving"
                class="min-h-[56px] w-full rounded-xl bg-red-600 px-5 text-base font-bold text-white shadow active:bg-red-700 disabled:opacity-60"
                @click="saveCount"
            >
                {{ saving ? 'Saving Count…' : 'Save Blind Count' }}
            </button>
        </template>
    </main>
</template>
