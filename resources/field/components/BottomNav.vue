<script setup>
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useSyncStore } from '../stores/sync';

const router = useRouter();
const auth = useAuthStore();
const sync = useSyncStore();

async function handleLogout() {
    await auth.logout();
    await router.push({ name: 'login' });
}
</script>

<template>
    <nav
        aria-label="Field navigation"
        class="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] shadow-lg"
    >
        <div class="mx-auto grid max-w-lg grid-cols-5">
            <RouterLink
                to="/"
                class="flex min-h-[60px] flex-col items-center justify-center gap-1 text-xs font-semibold text-slate-600"
                active-class="text-red-600"
            >
                <span>Home</span>
            </RouterLink>
            <RouterLink
                to="/queue"
                class="relative flex min-h-[60px] flex-col items-center justify-center gap-1 text-xs font-semibold text-slate-600"
                active-class="text-red-600"
            >
                <span>Queue</span>
                <span
                    v-if="sync.pendingCommands.length > 0"
                    class="rounded-full bg-red-600 px-2 py-0.5 text-[10px] font-bold text-white"
                >
                    {{ sync.pendingCommands.length }}
                </span>
            </RouterLink>
            <RouterLink
                to="/gate"
                class="flex min-h-[60px] flex-col items-center justify-center gap-1 text-xs font-semibold text-slate-600"
                active-class="text-red-600"
            >
                <span>Gate</span>
            </RouterLink>
            <RouterLink
                to="/capture"
                class="flex min-h-[60px] flex-col items-center justify-center gap-1 text-xs font-semibold text-slate-600"
                active-class="text-red-600"
            >
                <span>Camera</span>
            </RouterLink>
            <button
                type="button"
                class="flex min-h-[60px] flex-col items-center justify-center gap-1 text-xs font-semibold text-slate-600 active:text-red-600"
                @click="handleLogout"
            >
                <span>Sign Out</span>
            </button>
        </div>
    </nav>
</template>
