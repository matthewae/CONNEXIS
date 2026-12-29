<div class="max-w-[860px]">
    <x-page-head title="Notifikasi">
        @if ($hasUnread)
            <x-slot:actions><button type="button" class="btn" wire:click="markAllAsRead">Tandai semua sudah dibaca</button></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        @if ($notifications->isEmpty())
            <x-empty title="Belum ada notifikasi">Kabar tentang persetujuan dan penugasan Anda akan muncul di sini.</x-empty>
        @else
            <ul>
                @foreach ($notifications as $notification)
                    <li wire:key="notification-{{ $notification->id }}" class="border-t border-line-soft first:border-t-0">
                        <button type="button" wire:click="open('{{ $notification->id }}')" class="flex w-full flex-wrap items-baseline justify-between gap-x-5 gap-y-0.5 px-[18px] py-3 text-left hover:bg-petrol-50">
                            <span class="min-w-0 flex-[1_1_300px]">
                                <span @class(['block break-words', 'text-muted' => $notification->read_at]) style="font-weight: {{ $notification->read_at ? 500 : 640 }}">
                                    @unless ($notification->read_at)
                                        <i class="mr-1.5 inline-block size-2 rounded-full bg-petrol-600"></i><span class="sr-only">Belum dibaca:</span>
                                    @endunless
                                    {{ $notification->data['title'] }}
                                </span>
                                <span class="block text-sm break-words text-muted">{{ $notification->data['message'] }}</span>
                            </span>
                            <time class="text-sm text-muted" datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->translatedFormat('j M Y H.i') }}</time>
                        </button>
                    </li>
                @endforeach
            </ul>
            {{ $notifications->links() }}
        @endif
    </x-panel>
</div>
