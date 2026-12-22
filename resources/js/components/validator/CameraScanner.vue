<script setup lang="ts">
import { AlertTriangle, CameraOff, RefreshCw, X } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';

interface DetectedBarcode {
    rawValue?: string;
}

interface BarcodeDetectorInstance {
    detect: (source: ImageBitmapSource) => Promise<DetectedBarcode[]>;
}

interface BarcodeDetectorConstructor {
    new (options?: { formats?: string[] }): BarcodeDetectorInstance;
    getSupportedFormats?: () => Promise<string[]>;
}

const emit = defineEmits<{
    detected: [value: string];
    close: [];
}>();

const videoRef = ref<HTMLVideoElement | null>(null);
const status = ref<'initializing' | 'scanning' | 'unsupported' | 'error'>(
    'initializing',
);
const errorMessage = ref('');

let stream: MediaStream | null = null;
let scanTimer: ReturnType<typeof setTimeout> | null = null;
let detector: BarcodeDetectorInstance | null = null;
let active = true;
let lastDetectedValue = '';
let lastDetectedAt = 0;

function stopCamera(): void {
    active = false;

    if (scanTimer !== null) {
        clearTimeout(scanTimer);
        scanTimer = null;
    }

    if (stream !== null) {
        stream.getTracks().forEach((track) => track.stop());
        stream = null;
    }

    if (videoRef.value !== null) {
        videoRef.value.srcObject = null;
    }
}

async function resolveDetector(): Promise<BarcodeDetectorInstance | null> {
    const DetectorClass = (
        window as unknown as { BarcodeDetector?: BarcodeDetectorConstructor }
    ).BarcodeDetector;

    if (!DetectorClass) {
        return null;
    }

    if (typeof DetectorClass.getSupportedFormats === 'function') {
        const formats = await DetectorClass.getSupportedFormats();
        if (!formats.includes('qr_code')) {
            return null;
        }
    }

    return new DetectorClass({ formats: ['qr_code'] });
}

function scheduleNextFrame(): void {
    if (!active) {
        return;
    }

    scanTimer = setTimeout(async () => {
        if (!active || !detector || !videoRef.value) {
            return;
        }

        if (videoRef.value.readyState >= 2) {
            try {
                const results = await detector.detect(videoRef.value);
                const raw = results[0]?.rawValue?.trim() ?? '';

                if (raw !== '') {
                    const now = Date.now();
                    const isDuplicate =
                        raw === lastDetectedValue &&
                        now - lastDetectedAt < 2500;

                    lastDetectedValue = raw;
                    lastDetectedAt = now;

                    if (!isDuplicate) {
                        emit('detected', raw);
                    }
                }
            } catch {
                // Skip transient frame read errors while camera stabilizes.
            }
        }

        scheduleNextFrame();
    }, 250);
}

async function startCamera(): Promise<void> {
    stopCamera();
    active = true;
    status.value = 'initializing';
    errorMessage.value = '';

    if (
        typeof navigator === 'undefined' ||
        !navigator.mediaDevices?.getUserMedia
    ) {
        status.value = 'unsupported';
        return;
    }

    try {
        detector = await resolveDetector();
    } catch {
        detector = null;
    }

    if (detector === null) {
        status.value = 'unsupported';
        return;
    }

    let streamAcquired = false;

    try {
        const mediaStream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' } },
            audio: false,
        });

        if (!active) {
            mediaStream.getTracks().forEach((track) => track.stop());
            return;
        }

        stream = mediaStream;
        streamAcquired = true;

        if (videoRef.value !== null) {
            videoRef.value.srcObject = mediaStream;
            await videoRef.value.play();
        }

        status.value = 'scanning';
        scheduleNextFrame();
    } catch (error) {
        stopCamera();
        const errName = error instanceof Error ? error.name : '';
        if (
            !streamAcquired &&
            (errName === 'NotAllowedError' ||
                errName === 'PermissionDeniedError')
        ) {
            errorMessage.value =
                'Izin kamera ditolak. Aktifkan izin kamera di browser atau gunakan input manual.';
        } else if (
            !streamAcquired &&
            (errName === 'NotFoundError' || errName === 'DevicesNotFoundError')
        ) {
            errorMessage.value =
                'Kamera tidak ditemukan pada perangkat ini. Gunakan input manual atau pemindai barcode.';
        } else {
            errorMessage.value =
                'Kamera belum bisa dibuka. Coba lagi atau gunakan input manual.';
        }
        status.value = 'error';
    }
}

function handleClose(): void {
    stopCamera();
    emit('close');
}

onMounted(() => {
    void startCamera();
});

onUnmounted(() => {
    stopCamera();
});
</script>

<template>
    <div
        class="space-y-3 rounded-2xl border border-border/50 bg-[var(--surface)] p-4 sm:p-5"
    >
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-foreground sm:text-base">
                Pemindai Kamera QR
            </h2>
            <button
                type="button"
                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-border/60 bg-background px-3.5 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--neutral-bg)]/50"
                @click="handleClose"
            >
                <X class="size-4 shrink-0" aria-hidden="true" />
                <span>Tutup Kamera</span>
            </button>
        </div>

        <div
            v-if="status === 'unsupported'"
            role="status"
            class="flex items-start gap-3 rounded-xl border border-[var(--warning-text)]/35 bg-[var(--warning-bg)] p-4 text-sm text-[var(--warning-text)]"
        >
            <CameraOff class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
            <div class="space-y-1">
                <p class="font-bold">
                    Pemindai kamera QR belum didukung browser ini
                </p>
                <p>
                    Gunakan pemindai barcode USB atau ketik kode tiket 10
                    karakter pada kolom input manual di atas.
                </p>
            </div>
        </div>

        <div
            v-else-if="status === 'error'"
            role="alert"
            class="space-y-3 rounded-xl border border-[var(--danger)]/35 bg-[var(--danger-bg)] p-4 text-sm text-[var(--danger-text)]"
        >
            <div class="flex items-start gap-3">
                <AlertTriangle
                    class="mt-0.5 size-5 shrink-0"
                    aria-hidden="true"
                />
                <p class="font-medium">{{ errorMessage }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-[var(--danger)] px-4 text-sm font-semibold text-white transition-opacity hover:opacity-90"
                    @click="startCamera"
                >
                    <RefreshCw class="size-4 shrink-0" aria-hidden="true" />
                    <span>Coba Lagi</span>
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border/60 bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-[var(--neutral-bg)]/50"
                    @click="handleClose"
                >
                    Gunakan Input Manual
                </button>
            </div>
        </div>

        <div v-else class="space-y-2">
            <div
                class="relative aspect-video w-full overflow-hidden rounded-xl border border-border/50 bg-foreground"
            >
                <video
                    ref="videoRef"
                    autoplay
                    playsinline
                    muted
                    width="640"
                    height="360"
                    class="h-full w-full object-cover"
                />
                <div
                    v-if="status === 'initializing'"
                    role="status"
                    class="absolute inset-0 flex items-center justify-center bg-foreground/80 px-4 text-center text-sm font-medium text-background"
                >
                    Menyalakan kamera...
                </div>
            </div>
            <p class="text-xs text-muted-foreground">
                Arahkan kode QR tiket ke bingkai kamera hingga terbaca otomatis.
            </p>
        </div>
    </div>
</template>
