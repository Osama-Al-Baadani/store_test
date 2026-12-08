<x-filament-panels::page>
    <style>
        .ss-actions { margin-top: 1.5rem; display: flex; flex-wrap: wrap; gap: .75rem; justify-content: flex-start; }
    </style>

    <form wire:submit="save">
        {{ $this->form }}

        <div class="ss-actions">
            <x-filament::button type="submit" size="lg" color="primary">
                💾 حفظ الإعدادات
            </x-filament::button>

            <x-filament::button
                type="button"
                size="lg"
                color="danger"
                wire:click="sendPromoNotification"
                wire:loading.attr="disabled"
            >
                📢 إرسال إشعار العرض للجميع
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
