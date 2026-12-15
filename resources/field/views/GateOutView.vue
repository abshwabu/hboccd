<script setup>
import { ref } from 'vue';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();

const scanInput = ref('');
const pass = ref(null);
const vehiclePlate = ref('');
const driverName = ref('');
const loadMatched = ref(false);
const odometerOut = ref(0);
const message = ref('');
const error = ref('');

const inspection = ref({
    tyres: true,
    lights: true,
    brakes: true,
    tarp: true,
    fuel: true,
    cleanliness: true,
});

async function lookupPass() {
    error.value = '';
    message.value = '';
    if (!scanInput.value.trim()) return;

    const resp = await fetch(`/api/field/v1/gate-passes/${encodeURIComponent(scanInput.value.trim())}`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${auth.token}` },
    });
    if (!resp.ok) {
        error.value = 'Gate pass not found.';
        pass.value = null;
        return;
    }
    const json = await resp.json();
    pass.value = json.data;
    vehiclePlate.value = json.data.vehicle_plate || '';
    driverName.value = json.data.driver || '';
}

async function submitInspection() {
    if (!pass.value) return;
    error.value = '';
    const resp = await fetch(`/api/field/v1/gate-passes/${encodeURIComponent(pass.value.qr_token)}/inspection`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
        },
        body: JSON.stringify({ answers: inspection.value }),
    });
    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = json.message || 'Inspection failed.';
        return;
    }
    message.value = json.data.is_complete
        ? 'Pre-trip inspection PASSED.'
        : `Inspection INCOMPLETE: missing ${json.data.missing_keys.join(', ')}`;
}

async function confirmGateOut() {
    if (!pass.value) return;
    error.value = '';
    message.value = '';
    const resp = await fetch(`/api/field/v1/gate-passes/${encodeURIComponent(pass.value.qr_token)}/gate-out`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            Authorization: `Bearer ${auth.token}`,
            'Idempotency-Key': crypto.randomUUID(),
        },
        body: JSON.stringify({
            vehicle_plate: vehiclePlate.value,
            driver: driverName.value,
            load_matched: loadMatched.value,
            odometer_out: Number(odometerOut.value || 0),
        }),
    });
    const json = await resp.json().catch(() => ({}));
    if (!resp.ok) {
        error.value = json.message || 'Gate-out blocked.';
        return;
    }
    message.value = `Vehicle released at ${json.data.released_at} (Odometer: ${json.data.odometer_out}).`;
    pass.value = null;
    scanInput.value = '';
}
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Security Gate-Out</p>
            <h1 class="mt-1 text-xl font-bold text-slate-900">Gate Pass Scan &amp; Pre-Trip Inspection</h1>
            <p class="mt-1 text-sm text-slate-500">
                Scan gate pass QR, verify pre-trip inspection, match vehicle/driver/load, and record odometer out.
            </p>
        </header>

        <p v-if="message" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ message }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <section class="flex gap-2">
            <input
                v-model="scanInput"
                type="text"
                placeholder="Scan QR token or enter GP-..."
                class="flex-1 rounded-xl border border-slate-300 px-3 py-3 text-base"
                @keyup.enter="lookupPass"
            />
            <button
                type="button"
                class="rounded-xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white"
                @click="lookupPass"
            >
                Find
            </button>
        </section>

        <section v-if="pass" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="border-b pb-3">
                <p class="font-bold text-slate-900">{{ pass.pass_no }}</p>
                <p class="text-xs text-slate-500">
                    Vehicle: {{ pass.vehicle_plate }} · Driver: {{ pass.driver }} · Status: {{ pass.status }}
                </p>
            </div>

            <div class="space-y-2">
                <p class="text-xs font-bold uppercase text-slate-600">Pre-Trip Inspection</p>
                <div class="grid grid-cols-2 gap-2 text-sm">
                    <label v-for="(val, key) in inspection" :key="key" class="flex items-center gap-2">
                        <input v-model="inspection[key]" type="checkbox" class="h-4 w-4" />
                        <span class="capitalize">{{ key }}</span>
                    </label>
                </div>
                <button
                    type="button"
                    class="w-full rounded-xl bg-slate-800 py-2.5 text-sm font-semibold text-white"
                    @click="submitInspection"
                >
                    Save Pre-Trip Inspection
                </button>
            </div>

            <div class="space-y-3 border-t pt-3">
                <p class="text-xs font-bold uppercase text-slate-600">Security Match &amp; Release</p>
                <input v-model="vehiclePlate" type="text" placeholder="Verify Vehicle Plate" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <input v-model="driverName" type="text" placeholder="Verify Driver Name" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <input v-model.number="odometerOut" type="number" min="0" placeholder="Odometer Out (km)" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" />
                <label class="flex items-center gap-2 text-sm font-medium">
                    <input v-model="loadMatched" type="checkbox" class="h-5 w-5" />
                    <span>Physical load matches dispatch sheet &amp; gate pass</span>
                </label>
                <button
                    type="button"
                    class="flex min-h-[52px] w-full items-center justify-center rounded-xl bg-red-600 px-5 text-base font-semibold text-white"
                    @click="confirmGateOut"
                >
                    Confirm Gate-Out Release
                </button>
            </div>
        </section>
    </main>
</template>
