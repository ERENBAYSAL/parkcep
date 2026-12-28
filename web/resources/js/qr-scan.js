import { api, codeText } from './api.js';
import { formatPlate } from './format.js';

const fresh = () => ({ open: false, camera: 'off', code: '', error: '', busy: false });

/** Rezervasyon QR'ı: kamerayla, USB okuyucuyla veya yapıştırarak okutulur; plakayı ve yeri kendisi doldurur. */
export function qrScanTools() {
    let stream = null;
    let timer = null;

    return {
        scan: fresh(),

        async openScan() {
            this.scan = { ...fresh(), open: true };
            this.$nextTick(() => this.$refs.scanCode?.focus());

            if (!navigator.mediaDevices?.getUserMedia) {
                this.scan.camera = 'none';

                return;
            }

            this.scan.camera = 'starting';

            try {
                const { default: jsQR } = await import('jsqr');

                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });

                // İzin penceresi beklerken ekran kapatılmış olabilir.
                if (!this.scan.open) {
                    this.stopCamera();

                    return;
                }

                const video = this.$refs.scanVideo;

                video.srcObject = stream;
                await video.play();
                this.scan.camera = 'on';
                this.readFrames(video, jsQR);
            } catch (_) {
                this.stopCamera();
                this.scan.camera = 'none';
            }
        },

        readFrames(video, jsQR) {
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d', { willReadFrequently: true });

            clearInterval(timer);
            timer = setInterval(() => {
                if (!video.videoWidth || this.scan.busy) return;

                canvas.width = 480;
                canvas.height = Math.round((480 * video.videoHeight) / video.videoWidth);
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                const found = jsQR(ctx.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);

                // Aynı hatalı kod kamerada durdukça tekrar tekrar sorulmaz.
                if (found?.data && found.data !== this.scan.code) {
                    this.scan.code = found.data;
                    this.submitScan();
                }
            }, 250);
        },

        stopCamera() {
            clearInterval(timer);
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
        },

        closeScan() {
            this.stopCamera();
            this.scan = fresh();
        },

        async submitScan() {
            const code = this.scan.code.trim();

            this.scan.error = '';

            if (!code) {
                this.scan.error = 'QR kodunu okutun veya yapıştırın.';

                return;
            }

            this.scan.busy = true;

            try {
                const res = await api('POST', this.lotUrl('/qr/verify'), { code });

                if (!res.valid) {
                    this.scan.error = codeText(res.reason) ?? res.message;

                    return;
                }

                this.closeScan();
                this.entry.plate = formatPlate(res.reservation.vehicle.plate);
                await this.doLookup();
                this.entry.code = code;
            } catch (e) {
                this.scan.error = (e.errors?.code || [])[0] || e.message;
            } finally {
                this.scan.busy = false;
            }
        },
    };
}
