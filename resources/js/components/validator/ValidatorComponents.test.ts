import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { nextTick } from 'vue';
import CameraScanner from './CameraScanner.vue';
import ScanInput from './ScanInput.vue';
import ScanResultPanel from './ScanResultPanel.vue';
import ValidationOutcomeBadge from './ValidationOutcomeBadge.vue';
import type { TicketValidationOutcome } from '@/types/validator';

describe('Validator UI components', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('renders icon and text label for every validation outcome', () => {
        const outcomes: TicketValidationOutcome[] = [
            'accepted',
            'rejected_invalid_token',
            'rejected_not_found',
            'rejected_already_used',
            'rejected_not_valid',
            'rejected_outside_window',
        ];

        for (const outcome of outcomes) {
            const wrapper = mount(ValidationOutcomeBadge, {
                props: { outcome },
            });

            expect(wrapper.find('svg').exists()).toBe(true);
            expect(wrapper.text().trim().length).toBeGreaterThan(0);
        }
    });

    it('submits ScanInput on enter, disables while processing, and exposes validation errors accessibly', async () => {
        const wrapper = mount(ScanInput, {
            props: {
                modelValue: 'AB23CD45EF',
                processing: false,
                error: 'Format kode belum valid.',
            },
        });

        const input = wrapper.find('input');
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(input.attributes('aria-describedby')).toContain(
            'ticket-validation-error',
        );
        expect(wrapper.find('[role="alert"]').text()).toContain(
            'Format kode belum valid.',
        );

        await wrapper.find('form').trigger('submit.prevent');
        expect(wrapper.emitted('submit')).toHaveLength(1);

        await wrapper.setProps({ processing: true });
        expect(input.attributes('disabled')).toBeDefined();
        expect(wrapper.find('button[type="submit"]').text()).toContain(
            'Memeriksa...',
        );
    });

    it('renders accepted details, already used time, outside window schedule, and supports pause/auto-dismiss', async () => {
        vi.useFakeTimers();

        const wrapper = mount(ScanResultPanel, {
            props: {
                result: null,
                autoResetSeconds: 5,
            },
        });

        expect(wrapper.text()).toContain('Siap memindai tiket berikutnya');

        await wrapper.setProps({
            result: {
                outcome: 'accepted',
                message: 'Tiket valid. Silakan masuk.',
                attempted_at: '2026-12-22T11:30:00+00:00',
                details: {
                    film_title: 'Fajar di Jababeka',
                    studio_name: 'Studio 2',
                    studio_type: 'premier',
                    starts_at: '2026-12-22T12:00:00+00:00',
                    ends_at: '2026-12-22T14:00:00+00:00',
                    seat_label: 'A5',
                    used_at: null,
                },
            },
        });

        expect(wrapper.text()).toContain('Tiket valid. Silakan masuk.');
        expect(wrapper.text()).toContain('Fajar di Jababeka');
        expect(wrapper.text()).toContain('Studio 2');
        expect(wrapper.text()).toContain('A5');

        // Pause prevents auto-dismiss.
        await wrapper.find('button[aria-pressed="false"]').trigger('click');
        vi.advanceTimersByTime(6000);
        expect(wrapper.emitted('dismiss')).toBeUndefined();

        // Resume triggers auto-dismiss after configured delay.
        await wrapper.find('button[aria-pressed="true"]').trigger('click');
        vi.advanceTimersByTime(5000);
        expect(wrapper.emitted('dismiss')).toHaveLength(1);

        await wrapper.setProps({
            result: {
                outcome: 'rejected_already_used',
                message: 'Tiket sudah dipakai.',
                attempted_at: '2026-12-22T11:40:00+00:00',
                details: {
                    film_title: null,
                    studio_name: null,
                    studio_type: null,
                    starts_at: null,
                    ends_at: null,
                    seat_label: null,
                    used_at: '2026-12-22T11:30:00+00:00',
                },
            },
        });

        expect(wrapper.text()).toContain('Tiket sudah dipakai.');
        expect(wrapper.text()).toContain('Waktu pemakaian:');

        await wrapper.setProps({
            result: {
                outcome: 'rejected_outside_window',
                message: 'Belum waktunya atau jadwal sudah berakhir.',
                attempted_at: '2026-12-22T10:00:00+00:00',
                details: {
                    film_title: null,
                    studio_name: null,
                    studio_type: null,
                    starts_at: '2026-12-22T12:00:00+00:00',
                    ends_at: '2026-12-22T14:00:00+00:00',
                    seat_label: null,
                    used_at: null,
                },
            },
        });

        expect(wrapper.text()).toContain(
            'Belum waktunya atau jadwal sudah berakhir.',
        );
        expect(wrapper.text()).toContain('Jadwal film:');
    });

    it('falls back gracefully when BarcodeDetector is unavailable', async () => {
        const originalDetector = (
            window as unknown as { BarcodeDetector?: unknown }
        ).BarcodeDetector;
        delete (window as unknown as { BarcodeDetector?: unknown })
            .BarcodeDetector;

        const wrapper = mount(CameraScanner);
        await nextTick();
        await nextTick();

        expect(wrapper.text()).toContain(
            'Pemindai kamera QR belum didukung browser ini',
        );

        await wrapper.find('button').trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(1);

        if (originalDetector !== undefined) {
            (
                window as unknown as { BarcodeDetector?: unknown }
            ).BarcodeDetector = originalDetector;
        }
    });

    it('detects QR code via BarcodeDetector and stops media tracks on unmount', async () => {
        vi.useFakeTimers();

        const stopTrack = vi.fn();
        const fakeStream = {
            getTracks: () => [{ stop: stopTrack }],
        } as unknown as MediaStream;

        const getUserMedia = vi.fn().mockResolvedValue(fakeStream);
        Object.defineProperty(navigator, 'mediaDevices', {
            configurable: true,
            value: { getUserMedia },
        });

        const detect = vi
            .fn()
            .mockResolvedValue([
                { rawValue: 'RC1.ABCDEFGHIJKLMNOPQRSTUVWXYZ234567' },
            ]);

        class FakeBarcodeDetector {
            static getSupportedFormats() {
                return Promise.resolve(['qr_code']);
            }
            detect = detect;
        }

        (window as unknown as { BarcodeDetector?: unknown }).BarcodeDetector =
            FakeBarcodeDetector;

        const playSpy = vi
            .spyOn(HTMLMediaElement.prototype, 'play')
            .mockResolvedValue(undefined);
        const originalSrcObject = Object.getOwnPropertyDescriptor(
            HTMLMediaElement.prototype,
            'srcObject',
        );
        Object.defineProperty(HTMLMediaElement.prototype, 'srcObject', {
            configurable: true,
            get() {
                return fakeStream;
            },
            set() {},
        });

        const wrapper = mount(CameraScanner);
        await vi.waitFor(() => {
            expect(getUserMedia).toHaveBeenCalledTimes(1);
            expect(wrapper.find('video').exists()).toBe(true);
        });

        const videoEl = wrapper.find('video').element;
        Object.defineProperty(videoEl, 'readyState', {
            configurable: true,
            value: 2,
        });

        await vi.advanceTimersByTimeAsync(300);

        expect(wrapper.emitted('detected')).toHaveLength(1);
        expect(wrapper.emitted('detected')?.[0]).toEqual([
            'RC1.ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',
        ]);

        // Holding the same QR code in view beyond 2.5s must remain suppressed.
        await vi.advanceTimersByTimeAsync(3500);
        expect(wrapper.emitted('detected')).toHaveLength(1);

        wrapper.unmount();
        expect(stopTrack).toHaveBeenCalledTimes(1);

        playSpy.mockRestore();
        if (originalSrcObject) {
            Object.defineProperty(
                HTMLMediaElement.prototype,
                'srcObject',
                originalSrcObject,
            );
        } else {
            delete (HTMLMediaElement.prototype as { srcObject?: unknown })
                .srcObject;
        }
        delete (window as unknown as { BarcodeDetector?: unknown })
            .BarcodeDetector;
    });

    it('stops media tracks and shows generic error when video play fails after getUserMedia succeeds', async () => {
        const stopTrack = vi.fn();
        const fakeStream = {
            getTracks: () => [{ stop: stopTrack }],
        } as unknown as MediaStream;

        Object.defineProperty(navigator, 'mediaDevices', {
            configurable: true,
            value: { getUserMedia: vi.fn().mockResolvedValue(fakeStream) },
        });

        class FakeBarcodeDetector {
            static getSupportedFormats() {
                return Promise.resolve(['qr_code']);
            }
            detect = vi.fn().mockResolvedValue([]);
        }

        (window as unknown as { BarcodeDetector?: unknown }).BarcodeDetector =
            FakeBarcodeDetector;

        const playError = new Error('Playback blocked');
        playError.name = 'NotAllowedError';
        const playSpy = vi
            .spyOn(HTMLMediaElement.prototype, 'play')
            .mockRejectedValue(playError);
        const originalSrcObject = Object.getOwnPropertyDescriptor(
            HTMLMediaElement.prototype,
            'srcObject',
        );
        Object.defineProperty(HTMLMediaElement.prototype, 'srcObject', {
            configurable: true,
            get() {
                return fakeStream;
            },
            set() {},
        });

        const wrapper = mount(CameraScanner);
        await vi.waitFor(() => {
            expect(wrapper.find('[role="alert"]').exists()).toBe(true);
        });

        expect(stopTrack).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).toContain('Kamera belum bisa dibuka.');
        expect(wrapper.text()).not.toContain('Izin kamera ditolak.');

        wrapper.unmount();
        playSpy.mockRestore();
        if (originalSrcObject) {
            Object.defineProperty(
                HTMLMediaElement.prototype,
                'srcObject',
                originalSrcObject,
            );
        } else {
            delete (HTMLMediaElement.prototype as { srcObject?: unknown })
                .srcObject;
        }
        delete (window as unknown as { BarcodeDetector?: unknown })
            .BarcodeDetector;
    });
});
