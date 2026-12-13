<script setup>
import { onMounted, onUnmounted, ref } from 'vue';

const deferredPrompt = ref(null);
const dismissed = ref(false);

function handleBeforeInstallPrompt(event) {
    event.preventDefault();
    deferredPrompt.value = event;
}

async function installApp() {
    if (!deferredPrompt.value) {
        return;
    }

    deferredPrompt.value.prompt();
    await deferredPrompt.value.userChoice;
    deferredPrompt.value = null;
}

onMounted(() => {
    window.addEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
});

onUnmounted(() => {
    window.removeEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
});
</script>

<template>
    <div
        v-if="deferredPrompt && !dismissed"
        class="flex items-center justify-between gap-3 bg-slate-900 px-4 py-3 text-sm text-white"
    >
        <span>Install Haji Buno Field App for offline access.</span>
        <div class="flex items-center gap-2">
            <button
                type="button"
                class="min-h-[40px] rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white active:bg-red-700"
                @click="installApp"
            >
                Install
            </button>
            <button
                type="button"
                class="min-h-[40px] rounded-lg px-2 py-2 text-slate-300"
                aria-label="Dismiss install prompt"
                @click="dismissed = true"
            >
                ✕
            </button>
        </div>
    </div>
</template>
