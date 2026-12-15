<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../lib/api';

const payslips = ref([]);
const loading = ref(false);

async function loadPayslips() {
    loading.value = true;
    try {
        const res = await api.get('/hr/my-payslips');
        payslips.value = res.data?.data ?? [];
    } finally {
        loading.value = false;
    }
}

onMounted(loadPayslips);
</script>

<template>
    <main class="mx-auto max-w-lg space-y-4 px-4 py-5 pb-24">
        <header class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-wider text-red-600">Employee Self-Service</p>
            <h1 class="mt-1 text-lg font-bold text-slate-900">My Payslips (Read-Only)</h1>
        </header>

        <section v-if="loading" class="text-center text-sm text-slate-500">Loading payslips…</section>

        <section v-else class="space-y-3">
            <article v-for="slip in payslips" :key="slip.payslip_id" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2 text-xs">
                <div class="flex items-center justify-between font-bold text-slate-900">
                    <span>Payslip #{{ slip.payslip_id }}</span>
                    <span class="text-emerald-700">Net: {{ slip.net }} ETB</span>
                </div>
                <div class="grid grid-cols-2 gap-1 text-slate-600">
                    <span>Gross: {{ slip.gross }}</span>
                    <span>Income Tax: {{ slip.income_tax }}</span>
                    <span>Pension (Emp): {{ slip.pension_employee }}</span>
                    <span>Loans: {{ slip.loans_deducted }}</span>
                </div>
            </article>
            <p v-if="!payslips.length" class="rounded-2xl border border-slate-200 bg-white p-4 text-center text-sm text-slate-500">
                No posted payslips available yet.
            </p>
        </section>
    </main>
</template>
