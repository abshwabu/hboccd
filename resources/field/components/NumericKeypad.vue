<script setup>
const props = defineProps({
    modelValue: { type: Number, default: 0 },
    label: { type: String, default: 'Cases Counted' },
});

const emit = defineEmits(['update:modelValue']);

function appendDigit(digit) {
    const next = Number(`${props.modelValue || 0}${digit}`);
    emit('update:modelValue', Number.isFinite(next) ? Math.min(999999, next) : 0);
}

function addDelta(delta) {
    emit('update:modelValue', Math.max(0, (props.modelValue || 0) + delta));
}

function backspace() {
    const str = String(props.modelValue || 0);
    const next = str.length <= 1 ? 0 : Number(str.slice(0, -1));
    emit('update:modelValue', Number.isFinite(next) ? next : 0);
}

function clearValue() {
    emit('update:modelValue', 0);
}
</script>

<template>
    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 space-y-3">
        <div class="flex items-center justify-between rounded-xl bg-white px-4 py-3 border border-slate-200">
            <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ label }}</span>
            <span class="text-3xl font-extrabold tabular-nums text-slate-900">{{ modelValue }}</span>
        </div>

        <div class="grid grid-cols-3 gap-2">
            <button
                v-for="n in [1, 2, 3, 4, 5, 6, 7, 8, 9]"
                :key="n"
                type="button"
                class="min-h-[56px] rounded-xl bg-white text-xl font-bold text-slate-900 shadow-sm border border-slate-200 active:bg-slate-200"
                @click="appendDigit(n)"
            >
                {{ n }}
            </button>
            <button
                type="button"
                class="min-h-[56px] rounded-xl bg-amber-100 text-sm font-bold text-amber-900 active:bg-amber-200"
                @click="clearValue"
            >
                Clear
            </button>
            <button
                type="button"
                class="min-h-[56px] rounded-xl bg-white text-xl font-bold text-slate-900 shadow-sm border border-slate-200 active:bg-slate-200"
                @click="appendDigit(0)"
            >
                0
            </button>
            <button
                type="button"
                class="min-h-[56px] rounded-xl bg-slate-200 text-lg font-bold text-slate-800 active:bg-slate-300"
                @click="backspace"
            >
                ⌫
            </button>
        </div>

        <div class="grid grid-cols-2 gap-2">
            <button
                type="button"
                class="min-h-[44px] rounded-xl bg-red-50 text-sm font-bold text-red-700 active:bg-red-100"
                @click="addDelta(1)"
            >
                +1 Case
            </button>
            <button
                type="button"
                class="min-h-[44px] rounded-xl bg-red-50 text-sm font-bold text-red-700 active:bg-red-100"
                @click="addDelta(10)"
            >
                +10 Cases
            </button>
        </div>
    </div>
</template>
