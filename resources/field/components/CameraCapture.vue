<script setup>
import { ref } from 'vue';

const props = defineProps({
    maxDimension: { type: Number, default: 1280 },
    quality: { type: Number, default: 0.72 },
    label: { type: String, default: 'Take or Choose Photo' },
});

const emit = defineEmits(['captured', 'error']);

const processing = ref(false);
const previewUrl = ref('');
const stats = ref(null);
const errorMessage = ref('');

function loadImage(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(new Error('Failed to read image file.'));
        reader.onload = () => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => reject(new Error('Invalid image file.'));
            img.src = String(reader.result);
        };
        reader.readAsDataURL(file);
    });
}

async function compressFile(file) {
    const img = await loadImage(file);
    let { width, height } = img;

    if (width > props.maxDimension || height > props.maxDimension) {
        const ratio = Math.min(props.maxDimension / width, props.maxDimension / height);
        width = Math.max(1, Math.round(width * ratio));
        height = Math.max(1, Math.round(height * ratio));
    }

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, width, height);

    const blob = await new Promise((resolve, reject) => {
        canvas.toBlob(
            (result) => (result ? resolve(result) : reject(new Error('Compression failed.'))),
            'image/jpeg',
            props.quality,
        );
    });

    const dataUrl = canvas.toDataURL('image/jpeg', props.quality);

    return {
        blob,
        dataUrl,
        width,
        height,
        originalBytes: file.size,
        compressedBytes: blob.size,
    };
}

async function onFileChange(event) {
    const file = event.target?.files?.[0];
    if (!file) {
        return;
    }

    processing.value = true;
    errorMessage.value = '';

    try {
        const result = await compressFile(file);
        previewUrl.value = result.dataUrl;
        stats.value = {
            originalKb: Math.round(result.originalBytes / 1024),
            compressedKb: Math.round(result.compressedBytes / 1024),
            width: result.width,
            height: result.height,
        };
        emit('captured', result);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : 'Unable to process photo.';
        emit('error', errorMessage.value);
    } finally {
        processing.value = false;
    }
}
</script>

<template>
    <div class="space-y-4">
        <label
            class="flex min-h-[56px] w-full cursor-pointer items-center justify-center rounded-xl bg-red-600 px-5 py-4 text-base font-semibold text-white shadow active:bg-red-700"
        >
            <span>{{ processing ? 'Compressing photo…' : label }}</span>
            <input
                type="file"
                accept="image/*"
                capture="environment"
                class="sr-only"
                :disabled="processing"
                @change="onFileChange"
            />
        </label>

        <p v-if="errorMessage" class="rounded-lg bg-red-50 p-3 text-sm text-red-700">
            {{ errorMessage }}
        </p>

        <div v-if="previewUrl" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <img :src="previewUrl" alt="Captured preview" class="max-h-72 w-full object-contain bg-slate-100" />
            <div v-if="stats" class="flex justify-between px-4 py-3 text-xs text-slate-600">
                <span>{{ stats.width }}×{{ stats.height }}px</span>
                <span>{{ stats.originalKb }} KB → {{ stats.compressedKb }} KB</span>
            </div>
        </div>
    </div>
</template>
