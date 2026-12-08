<x-filament-panels::page>
    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .wa-tabs { margin-bottom: 1rem; display: flex; gap: .5rem; }
        .wa-empty { color: #6b7280; }
        .wa-list { display: flex; flex-direction: column; gap: .75rem; }
        .wa-row { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }
        .wa-row-top { display: flex; align-items: center; justify-content: space-between; }
        .wa-phone { font-weight: 700; color: #111; }
        .wa-sub { font-size: .875rem; color: #6b7280; margin-top: .125rem; }
        .wa-row-actions { display: flex; gap: .5rem; }

        .wa-thread { margin-top: 1rem; border-top: 1px solid #e5e7eb; padding-top: 1rem; display: flex; flex-direction: column; gap: .5rem; }
        .wa-messages { max-height: 20rem; overflow-y: auto; display: flex; flex-direction: column; gap: .5rem; }
        .wa-message { font-size: .875rem; }
        .wa-message.wa-in { text-align: right; }
        .wa-message.wa-out { text-align: left; }
        .wa-bubble { display: inline-block; border-radius: .5rem; padding: .25rem .75rem; }
        .wa-bubble.wa-in { background: #f3f4f6; }
        .wa-bubble.wa-out { background: #dcfce7; }
        .wa-message-meta { font-size: .75rem; color: #9ca3af; }

        .wa-reply-row { display: flex; gap: .5rem; }
        .wa-reply-row .fi-input-wrp { flex: 1; }
    </style>

    <div class="wa-tabs">
        <x-filament::button wire:click="$set('activeTab', 'escalated')" :color="$activeTab === 'escalated' ? 'primary' : 'gray'" :outlined="$activeTab !== 'escalated'">
            محوَّلة لموظف
        </x-filament::button>
        <x-filament::button wire:click="$set('activeTab', 'active')" :color="$activeTab === 'active' ? 'primary' : 'gray'" :outlined="$activeTab !== 'active'">
            نشطة مع الذكاء الاصطناعي
        </x-filament::button>
    </div>

    @php($conversations = $this->getConversations())

    @if ($conversations->isEmpty())
        <p class="wa-empty">
            {{ $activeTab === 'active' ? 'لا توجد محادثات نشطة مع البوت حالياً.' : 'لا توجد محادثات واتساب محوَّلة لموظف حالياً.' }}
        </p>
    @else
        <div class="wa-list">
            @foreach ($conversations as $conversation)
                <div class="wa-row">
                    <div class="wa-row-top">
                        <div>
                            <div class="wa-phone">{{ $conversation->phone }}</div>
                            <div class="wa-sub">
                                آخر رسالة: {{ $conversation->last_message_at?->format('d/m/Y H:i') }}
                            </div>
                            @if ($conversation->assigned_user_id === auth()->id())
                                <span class="fi-badge fi-color-info">مسندة لك</span>
                            @endif
                        </div>
                        <div class="wa-row-actions">
                            @if ($activeTab === 'active')
                                <x-filament::button wire:click="toggleView({{ $conversation->id }})" color="gray" outlined>
                                    {{ $openConversationId === $conversation->id ? 'إخفاء' : 'عرض الرسائل' }}
                                </x-filament::button>
                                <x-filament::button wire:click="claim({{ $conversation->id }})" color="warning">
                                    تدخّل
                                </x-filament::button>
                            @else
                                <x-filament::button wire:click="claim({{ $conversation->id }})" color="primary">
                                    {{ $conversation->assigned_user_id === auth()->id() ? 'عرض المحادثة' : 'استلام' }}
                                </x-filament::button>
                                @if ($conversation->assigned_user_id === auth()->id())
                                    <x-filament::button wire:click="resolve({{ $conversation->id }})" color="success" outlined>
                                        إغلاق
                                    </x-filament::button>
                                @endif
                            @endif
                        </div>
                    </div>

                    @if ($openConversationId === $conversation->id)
                        <div class="wa-thread">
                            <div class="wa-messages">
                                @foreach ($conversation->messages()->orderBy('created_at')->get() as $message)
                                    <div class="wa-message {{ $message->direction === 'in' ? 'wa-in' : 'wa-out' }}">
                                        <span class="wa-bubble {{ $message->direction === 'in' ? 'wa-in' : 'wa-out' }}">
                                            {{ $message->body }}
                                        </span>
                                        <div class="wa-message-meta">{{ $message->sent_by }} — {{ $message->created_at->format('H:i') }}</div>
                                    </div>
                                @endforeach
                            </div>

                            @if ($conversation->status === 'escalated' && $conversation->assigned_user_id === auth()->id())
                                <div class="wa-reply-row">
                                    <x-filament::input.wrapper>
                                        <x-filament::input type="text" wire:model="replyBody" placeholder="اكتب ردك..." />
                                    </x-filament::input.wrapper>
                                    <x-filament::button wire:click="reply({{ $conversation->id }})">
                                        إرسال
                                    </x-filament::button>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
