<script setup>
import { ref } from 'vue';
import CameraCapture from '../components/CameraCapture.vue';
import { useAuthStore } from '../stores/auth';

const auth = useAuthStore();
const caseId = ref('');
const captured = ref(null);
const notice = ref('');
const error = ref('');
const uploading = ref(false);

async function upload() {
    error.value = '';
    notice.value = '';
    if (!caseId.value || !captured.value?.blob) {
        error.value = 'Enter Quarantine Case ID and capture a photo.';
        return;
    }

    uploading.value = true;
    try {
        const formData = new FormData();
        formData.append('file', captured.value.blob, `quarantine-${caseId.value}.jpg`);

        const resp = await fetch(`/api/field/v1/quarantine-cases/${caseId.value}/photos`, {
            method: 'POST',
            headers: { Accept: 'application/json', Authorization: `Bearer ${auth.token}` },
            body: formData,
        });
        const body = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            error.value = body.message || 'Upload failed.';
            return;
        }
        notice.value = `Photo attached to Quarantine Case #${caseId.value}.`;
        captured.value = null;
    } finally {
        uploading.value = false;
    }
}
</script>

<template>
    <main class="mx-auto max-w-lg space-y-5 px-4 py-5 pb-24">
        <header>
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Quality &amp; Quarantine</p>
            <h1 class="text-xl font-bold text-slate-900">Quarantine Evidence Photo</h1>
        </header>

        <p v-if="notice" class="rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800">{{ notice }}</p>
        <p v-if="error" class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-700">{{ error }}</p>

        <label class="block text-sm font-semibold text-slate-700">
            Quarantine Case ID
            <input
                v-model="caseId"
                type="number"
                placeholder="e.g. 12"
                class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-3 text-base"
            />
        </label>

        <CameraCapture label="Take Quarantine Evidence Photo" @captured="captured = $event" />

        <button
            type="button"
            :disabled="uploading"
            class="min-h-[56px] w-full rounded-xl bg-red-600 px-5 text-base font-bold text-white shadow"
            @click="upload"
        >
            {{ uploading ? 'Uploading…' : 'Attach Quarantine Photo' }}
        </button>
    </main>
</template>
