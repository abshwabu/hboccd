<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const auth = useAuthStore();

const email = ref('');
const password = ref('');

async function submit() {
    const ok = await auth.login(email.value.trim(), password.value);
    if (ok) {
        await router.push({ name: 'home' });
    }
}
</script>

<template>
    <main class="mx-auto flex min-h-[calc(100vh-48px)] max-w-md flex-col justify-center px-5 py-8">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-6">
                <p class="text-xs font-bold uppercase tracking-wider text-red-600">
                    Haji Buno OCCD ERP
                </p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Field Sign In</h1>
                <p class="mt-1 text-sm text-slate-500">
                    Sign in with your branch operator account.
                </p>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div>
                    <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                    <input
                        id="email"
                        v-model="email"
                        type="email"
                        required
                        autocomplete="username"
                        class="mt-1 block min-h-[52px] w-full rounded-xl border border-slate-300 px-4 text-base focus:border-red-600 focus:outline-none"
                        placeholder="operator@hboccd.local"
                    />
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                    <input
                        id="password"
                        v-model="password"
                        type="password"
                        required
                        autocomplete="current-password"
                        class="mt-1 block min-h-[52px] w-full rounded-xl border border-slate-300 px-4 text-base focus:border-red-600 focus:outline-none"
                    />
                </div>

                <p v-if="auth.error" class="rounded-xl bg-red-50 p-3 text-sm text-red-700">
                    {{ auth.error }}
                </p>

                <button
                    type="submit"
                    :disabled="auth.loading"
                    class="flex min-h-[56px] w-full items-center justify-center rounded-xl bg-red-600 px-5 text-base font-semibold text-white shadow active:bg-red-700 disabled:opacity-60"
                >
                    {{ auth.loading ? 'Signing in…' : 'Sign In' }}
                </button>
            </form>
        </div>
    </main>
</template>
