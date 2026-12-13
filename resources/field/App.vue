<script setup>
import { onMounted } from 'vue';
import { useAuthStore } from './stores/auth';
import { useSyncStore } from './stores/sync';
import OnlineStatusBanner from './components/OnlineStatusBanner.vue';
import InstallPromptBanner from './components/InstallPromptBanner.vue';
import BottomNav from './components/BottomNav.vue';

const auth = useAuthStore();
const sync = useSyncStore();

onMounted(() => {
    sync.startBackgroundSync();
});
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900">
        <InstallPromptBanner />
        <OnlineStatusBanner />
        <RouterView />
        <BottomNav v-if="auth.isAuthenticated" />
    </div>
</template>
