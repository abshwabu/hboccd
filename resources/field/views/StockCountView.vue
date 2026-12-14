<script setup>
import { ref } from 'vue';
import NumericKeypad from '../components/NumericKeypad.vue';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();

const sessionId = ref('');
const session = ref(null);
const mode = ref('count1'); // count1 | recount
const activeIdx = ref(0);
const notice = ref('');
const error = ref('');
const saving = ref(false);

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

async function loadSession() {
    error.value = '';
    notice.value = '';
    if (!sessionId.value) {
        return;
    }

    const resp = await fetch(`/api/field/v1/count-sessions/${sessionId.value}/blind-sheet`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${auth.token}` },
    });
    const body = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = body.message || 'Could not load blind count sheet.';
        return;
    }

    session.value = {
        ...body.data,
        lines: (body.data.lines || []).map((l) => ({
            ...l,
            input_cases: l.recount_cases ?? l.count1_cases ?? 0,
            input_loose: l.recount_loose ?? l.count1_loose ?? 0,
            reason_code: l.reason_code || '',
            client_uuid: uuid(),
        })),
    };
    mode.value = body.data.status === 'system_entered' || body.data.status === 'reviewing' ? 'recount' : 'count1';
    activeIdx.value = 0;
}

async function submit() {
    if (!session.value) {
        return;
    }
    saving.value = true;
    error.value = '';
    notice.value = '';

    const endpoint = mode.value === 'recount'
        ? `/api/field/v1/count-sessions/${session.value.id}/recount`
        : `/api/field/v1/count-sessions/${session.value.id}/count1`;

    const lines = session.value.lines.map((l) =>
        mode.value === 'recount'
            ? {
                  line_id: l.id,
                  recount_cases: Number(l.input_cases || 0),
                  recount_loose: Number(l.input_loose || 0),
                  reason_code: l.reason_code || null,
              }
            : {
                  line_id: l.id,
                  count1_cases: Number(l.input_cases || 0),
                  count1_loose: Number(l.input_loose || 0),
                  client_uuid: l.client_uuid,
              },
    );

    try {
        const resp = await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
                'Idempotency-Key': uuid(),
            },
            body: JSON.stringify({ lines }),
        });
        const body = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            error.value = body.message || 'Unable to submit count.';
            return;
        }
        notice.value = mode.value === 'recount' ? 'Recount submitted.' : 'Blind Count 1 submitted.';
        await loadSession();
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <main class="mx-auto max-w-lg space-y-5 px-4 py-5 pb-24">
        <header>
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Warehouse Blind Count</p>
            <h1 class="text-xl font-bold text-slate-900">{{ mode === 'recount' ? 'Second-Person Recount' : 'Physical Blind Count' }}</h1>
            <p class="text-xs text-slate-500">System quantities are never shown on counter devices.</p>
        </header>

        <div class="flex gap-2">
            <input
                v-model="sessionId"
                type="number"
                placeholder="Enter Count Session ID"
                class="w-full rounded-xl border border-slate-300 px-3 py-3 text-base"
            />
            <button type="button" class="rounded-xl bg-slate-900 px-4 text-sm font-bold text-white" @click="loadSession">
                Load
            </button>
        </div>

        <p v-if="notice" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ notice }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <template v-if="session && session.lines[activeIdx]">
            <div class="flex gap-2 overflow-x-auto pb-1">
                <button
                    v-for="(line, idx) in session.lines"
                    :key="line.id"
                    type="button"
                    class="shrink-0 rounded-xl px-3 py-2 text-xs font-bold"
                    :class="idx === activeIdx ? 'bg-red-600 text-white' : 'bg-white border border-slate-200 text-slate-700'"
                    @click="activeIdx = idx"
                >
                    {{ line.product_code || `SKU #${line.product_id}` }}
                </button>
            </div>

            <section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div>
                    <p class="text-base font-bold text-slate-900">{{ session.lines[activeIdx].product_name }}</p>
                    <p class="text-xs text-slate-500">
                        Location: {{ session.lines[activeIdx].location_code || 'Any' }} · Batch: {{ session.lines[activeIdx].batch_code || 'Any' }}
                    </p>
                </div>

                <NumericKeypad v-model="session.lines[activeIdx].input_cases" label="Full Cases" />

                <label class="block text-xs font-semibold text-slate-700">
                    Loose Units
                    <input
                        v-model.number="session.lines[activeIdx].input_loose"
                        type="number"
                        min="0"
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-3 text-lg font-bold"
                    />
                </label>

                <label v-if="mode === 'recount'" class="block text-xs font-semibold text-slate-700">
                    Variance Reason Code (A–G)
                    <select
                        v-model="session.lines[activeIdx].reason_code"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-sm"
                    >
                        <option value="">Select reason…</option>
                        <option value="A">A — Counting error</option>
                        <option value="B">B — Breakage</option>
                        <option value="C">C — Receiving error</option>
                        <option value="D">D — Picking or loading error</option>
                        <option value="E">E — Expired</option>
                        <option value="F">F — Unexplained / suspected theft</option>
                        <option value="G">G — Other</option>
                    </select>
                </label>
            </section>

            <button
                type="button"
                :disabled="saving"
                class="min-h-[56px] w-full rounded-xl bg-red-600 px-5 text-base font-bold text-white shadow active:bg-red-700"
                @click="submit"
            >
                {{ saving ? 'Submitting…' : (mode === 'recount' ? 'Submit Recount' : 'Submit Blind Count') }}
            </button>
        </template>
    </main>
</template>
