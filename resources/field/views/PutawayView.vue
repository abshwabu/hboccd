<script setup>
import { onMounted, ref } from 'vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();

const tasks = ref([]);
const locations = ref([]);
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

async function loadTasks() {
    if (!auth.token || !sync.isOnline) {
        return;
    }

    try {
        const resp = await fetch('/api/field/v1/putaway-tasks', {
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
            },
        });
        if (resp.ok) {
            const body = await resp.json();
            locations.value = body.locations || [];
            tasks.value = (body.data || []).map((t) => ({
                ...t,
                target_location_id: t.confirmed_location_id || t.suggested_location_id,
                override_reason: t.override_reason || '',
            }));
        }
    } catch {
        // Offline
    }
}

async function confirmTask(task) {
    notice.value = '';
    error.value = '';

    const resp = await fetch(`/api/field/v1/putaway-tasks/${task.id}/confirm`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': uuid(),
        },
        body: JSON.stringify({
            target_location_id: Number(task.target_location_id),
            override_reason: task.override_reason || null,
        }),
    });

    const body = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = body.message || 'Unable to confirm putaway.';
        return;
    }

    notice.value = `Putaway confirmed for ${task.pallet_label_data?.sku || `Task #${task.id}`}.`;
    await loadTasks();
}

onMounted(() => {
    void loadTasks();
});
</script>

<template>
    <main class="mx-auto max-w-lg space-y-5 px-4 py-5 pb-24">
        <header>
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Warehouse Putaway</p>
            <h1 class="text-xl font-bold text-slate-900">Confirm Putaway Locations</h1>
        </header>

        <p v-if="notice" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ notice }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <div v-if="tasks.length === 0" class="rounded-2xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-500">
            No pending putaway tasks.
        </div>

        <article
            v-for="task in tasks"
            :key="task.id"
            class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
        >
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-base font-bold text-slate-900">{{ task.pallet_label_data?.sku }}</p>
                    <p class="text-xs text-slate-500">
                        Batch: {{ task.pallet_label_data?.batch_code }} · Best Before: {{ task.pallet_label_data?.best_before }}
                    </p>
                    <p class="text-xs font-semibold text-slate-700">
                        {{ task.qty_cases }} cases · Suggested: {{ task.pallet_label_data?.location_code }}
                    </p>
                </div>
                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold uppercase text-slate-700">
                    {{ task.status }}
                </span>
            </div>

            <template v-if="task.status === 'pending'">
                <label class="block text-xs font-semibold text-slate-700">
                    Target Location
                    <select
                        v-model="task.target_location_id"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm"
                    >
                        <option v-for="loc in locations" :key="loc.id" :value="loc.id">
                            {{ loc.code }} ({{ loc.zone_type }})
                        </option>
                    </select>
                </label>

                <label
                    v-if="Number(task.target_location_id) !== Number(task.suggested_location_id)"
                    class="block text-xs font-semibold text-amber-800"
                >
                    Override Reason (Required)
                    <input
                        v-model="task.override_reason"
                        type="text"
                        placeholder="Why was the suggested location changed?"
                        class="mt-1 w-full rounded-xl border border-amber-300 px-3 py-2.5 text-sm"
                    />
                </label>

                <button
                    type="button"
                    class="min-h-[48px] w-full rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white active:bg-emerald-700"
                    @click="confirmTask(task)"
                >
                    Confirm Putaway
                </button>
            </template>
        </article>
    </main>
</template>
