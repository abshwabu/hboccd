<script setup>
import { onMounted, ref } from 'vue';
import CameraCapture from '../components/CameraCapture.vue';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const auth = useAuthStore();
const sync = useSyncStore();

const truckPlate = ref('');
const driverName = ref('');
const driverIdNumber = ref('');
const loadNumber = ref('');
const sealNumber = ref('');
const deliveryNote = ref(true);
const bottlerInvoice = ref(true);
const waybill = ref(false);
const notes = ref('');

const documentPhoto = ref(null);
const sealPhoto = ref(null);

const gateLogs = ref([]);
const submitting = ref(false);
const loadingList = ref(false);
const statusMessage = ref('');
const errorMessage = ref('');

function generateUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}

async function loadGateLogs() {
    if (!auth.token || !sync.isOnline) {
        return;
    }

    loadingList.value = true;
    try {
        const response = await fetch('/api/field/v1/gate-logs', {
            headers: {
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
            },
        });
        if (response.ok) {
            const payload = await response.json();
            gateLogs.value = Array.isArray(payload.data) ? payload.data : [];
        }
    } catch {
        // Offline or unreachable — keep cached list.
    } finally {
        loadingList.value = false;
    }
}

async function uploadPhoto(gateLogId, photoType, captured) {
    if (!captured?.blob) {
        return;
    }

    const formData = new FormData();
    formData.append('photo_type', photoType);
    formData.append('file', captured.blob, `${photoType}-${gateLogId}.jpg`);

    await fetch(`/api/field/v1/gate-logs/${gateLogId}/photos`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
        },
        body: formData,
    });
}

async function submitArrival() {
    errorMessage.value = '';
    statusMessage.value = '';

    const plate = truckPlate.value.trim().toUpperCase();
    if (!plate || !driverName.value.trim() || !driverIdNumber.value.trim()) {
        errorMessage.value = 'Enter truck plate, driver name, and driver ID number.';
        return;
    }

    const clientUuid = generateUuid();
    const payload = {
        truck_plate: plate,
        driver_name: driverName.value.trim(),
        driver_id_number: driverIdNumber.value.trim(),
        load_number: loadNumber.value.trim() || null,
        seal_number: sealNumber.value.trim() || null,
        documents_received: {
            delivery_note: deliveryNote.value,
            bottler_invoice: bottlerInvoice.value,
            waybill: waybill.value,
        },
        client_uuid: clientUuid,
        notes: notes.value.trim() || null,
    };

    submitting.value = true;
    try {
        if (!sync.isOnline) {
            await sync.enqueue('receiving.gate_log.arrive', payload);
            statusMessage.value = `Saved offline for ${plate}. Will sync when connected.`;
            resetForm();
            return;
        }

        const response = await fetch('/api/field/v1/gate-logs', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                Authorization: `Bearer ${auth.token}`,
                'Idempotency-Key': clientUuid,
            },
            body: JSON.stringify(payload),
        });

        const body = await response.json().catch(() => ({}));
        if (!response.ok) {
            errorMessage.value = body.message || 'Unable to record gate arrival.';
            return;
        }

        const created = body.data;
        if (created?.id) {
            await uploadPhoto(created.id, 'document', documentPhoto.value);
            await uploadPhoto(created.id, 'seal', sealPhoto.value);
        }

        statusMessage.value = `Gate log ${created?.gate_log_no || plate} recorded.`;
        resetForm();
        await loadGateLogs();
    } catch {
        await sync.enqueue('receiving.gate_log.arrive', payload);
        statusMessage.value = `Connection lost. Queued ${plate} for offline sync.`;
        resetForm();
    } finally {
        submitting.value = false;
    }
}

async function admitTruck(log) {
    errorMessage.value = '';
    statusMessage.value = '';

    const response = await fetch(`/api/field/v1/gate-logs/${log.id}/admit`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': generateUuid(),
        },
        body: JSON.stringify({
            documents_received: {
                delivery_note: Boolean(log.documents_received?.delivery_note),
                bottler_invoice: Boolean(log.documents_received?.bottler_invoice),
                waybill: Boolean(log.documents_received?.waybill),
            },
        }),
    });

    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        errorMessage.value = body.message || 'Could not admit truck.';
        return;
    }

    statusMessage.value = `${log.truck_plate} admitted.`;
    await loadGateLogs();
}

async function releaseTruck(log) {
    errorMessage.value = '';
    statusMessage.value = '';

    const response = await fetch(`/api/field/v1/gate-logs/${log.id}/release`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': generateUuid(),
        },
    });

    const body = await response.json().catch(() => ({}));
    if (!response.ok) {
        errorMessage.value = body.message || 'Could not release truck.';
        return;
    }

    statusMessage.value = `${log.truck_plate} released.`;
    await loadGateLogs();
}

function resetForm() {
    truckPlate.value = '';
    driverName.value = '';
    driverIdNumber.value = '';
    loadNumber.value = '';
    sealNumber.value = '';
    notes.value = '';
    documentPhoto.value = null;
    sealPhoto.value = null;
}

onMounted(() => {
    void loadGateLogs();
});
</script>

<template>
    <div class="space-y-6 pb-24">
        <header>
            <h1 class="text-xl font-bold text-slate-900">Gate Security Log</h1>
            <p class="text-sm text-slate-600">Scan or enter truck plate, verify documents, and capture seal &amp; document photos.</p>
        </header>

        <p v-if="statusMessage" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">
            {{ statusMessage }}
        </p>
        <p v-if="errorMessage" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">
            {{ errorMessage }}
        </p>

        <form class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" @submit.prevent="submitArrival">
            <h2 class="text-base font-semibold text-slate-900">Record Truck Arrival</h2>

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700">
                    Truck Plate (Scan or Type) *
                    <input
                        v-model="truckPlate"
                        type="text"
                        required
                        placeholder="e.g. AA-3-88421"
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base uppercase"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    Seal Number
                    <input
                        v-model="sealNumber"
                        type="text"
                        placeholder="e.g. SEAL-44021"
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    Driver Name *
                    <input
                        v-model="driverName"
                        type="text"
                        required
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700">
                    Driver ID Number *
                    <input
                        v-model="driverIdNumber"
                        type="text"
                        required
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base"
                    />
                </label>

                <label class="block text-sm font-medium text-slate-700 sm:col-span-2">
                    Load Number
                    <input
                        v-model="loadNumber"
                        type="text"
                        placeholder="Bottler load / dispatch ref"
                        class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2.5 text-base"
                    />
                </label>
            </div>

            <fieldset class="space-y-2 rounded-xl bg-slate-50 p-3">
                <legend class="text-xs font-semibold uppercase tracking-wide text-slate-600">
                    Documents Received (Required to Admit)
                </legend>
                <label class="flex items-center gap-2 text-sm text-slate-800">
                    <input v-model="deliveryNote" type="checkbox" class="h-5 w-5 rounded border-slate-300 text-red-600" />
                    <span>Delivery Note</span>
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-800">
                    <input v-model="bottlerInvoice" type="checkbox" class="h-5 w-5 rounded border-slate-300 text-red-600" />
                    <span>Bottler Invoice</span>
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-800">
                    <input v-model="waybill" type="checkbox" class="h-5 w-5 rounded border-slate-300 text-red-600" />
                    <span>Waybill (Optional)</span>
                </label>
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <CameraCapture label="Photo of Documents" @captured="documentPhoto = $event" />
                <CameraCapture label="Photo of Seal" @captured="sealPhoto = $event" />
            </div>

            <button
                type="submit"
                :disabled="submitting"
                class="w-full rounded-xl bg-red-600 px-5 py-3.5 text-base font-semibold text-white shadow active:bg-red-700 disabled:opacity-60"
            >
                {{ submitting ? 'Recording Arrival…' : 'Record Arrival' }}
            </button>
        </form>

        <section class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Recent Gate Entries</h2>
                <button type="button" class="text-xs font-semibold text-red-600" @click="loadGateLogs">
                    {{ loadingList ? 'Refreshing…' : 'Refresh' }}
                </button>
            </div>

            <p v-if="gateLogs.length === 0" class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-sm text-slate-500">
                No gate logs recorded yet.
            </p>

            <article
                v-for="log in gateLogs"
                :key="log.id"
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-base font-bold text-slate-900">{{ log.truck_plate }}</p>
                        <p class="text-xs text-slate-500">{{ log.gate_log_no }} · {{ log.driver_name }} ({{ log.driver_id_number }})</p>
                        <p v-if="log.seal_number" class="text-xs text-slate-600">Seal: {{ log.seal_number }}</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold uppercase text-slate-700">
                        {{ log.status }}
                    </span>
                </div>

                <div class="mt-3 flex gap-2">
                    <button
                        v-if="log.status === 'arrived'"
                        type="button"
                        class="rounded-lg bg-sky-600 px-3 py-2 text-xs font-semibold text-white"
                        @click="admitTruck(log)"
                    >
                        Admit Truck
                    </button>
                    <button
                        v-if="log.status === 'admitted' || log.status === 'offloading'"
                        type="button"
                        class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white"
                        @click="releaseTruck(log)"
                    >
                        Release Truck
                    </button>
                </div>
            </article>
        </section>
    </div>
</template>
