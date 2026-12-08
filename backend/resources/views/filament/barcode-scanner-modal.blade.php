<div
    x-data="{
        scanner: null,
        error: null,
        loadScript() {
            if (window.Html5Qrcode) return Promise.resolve();
            return new Promise((resolve, reject) => {
                const existing = document.querySelector('script[data-html5-qrcode]');
                if (existing) {
                    existing.addEventListener('load', resolve);
                    existing.addEventListener('error', reject);
                    return;
                }
                const script = document.createElement('script');
                script.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
                script.dataset.html5Qrcode = 'true';
                script.onload = resolve;
                script.onerror = reject;
                document.head.appendChild(script);
            });
        },
        init() {
            this.loadScript().then(() => {
                this.scanner = new Html5Qrcode('barcode-reader');
                this.scanner.start(
                    { facingMode: 'environment' },
                    { fps: 10, qrbox: { width: 250, height: 150 } },
                    (decodedText) => {
                        this.scanner.stop().catch(() => {});
                        $wire.searchByBarcode(decodedText);
                    },
                    () => {}
                ).catch(() => {
                    this.error = 'تعذّر الوصول للكاميرا — تأكد من إعطاء الإذن للمتصفح';
                });
            }).catch(() => {
                this.error = 'تعذّر تحميل مكتبة المسح — تحقق من الاتصال بالإنترنت';
            });
        },
        destroy() {
            if (this.scanner) {
                this.scanner.stop().catch(() => {});
            }
        }
    }"
    x-init="init()"
>
    <div id="barcode-reader" style="width: 100%;"></div>

    <p x-show="error" x-text="error" class="fi-color-danger text-sm mt-2"></p>

    <p class="text-sm text-gray-500 mt-2">وجّه الكاميرا نحو باركود المنتج</p>
</div>
