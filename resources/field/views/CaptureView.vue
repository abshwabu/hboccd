<script setup>
import { ref } from 'vue';
import CameraCapture from '../components/CameraCapture.vue';

const lastCapture = ref(null);

function handleCaptured(result) {
    lastCapture.value = result;
}
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header>
            <h1 class="text-xl font-bold text-slate-900">Camera Capture</h1>
            <p class="mt-1 text-sm text-slate-500">
                Photos are resized and compressed on-device before upload.
            </p>
        </header>

        <CameraCapture @captured="handleCaptured" />

        <p v-if="lastCapture" class="text-xs text-emerald-700">
            Ready for upload ({{ Math.round(lastCapture.compressedBytes / 1024) }} KB JPEG).
        </p>
    </main>
</template>
