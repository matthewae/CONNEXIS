<x-layouts.app title="Beranda">
    <section class="mb-5 rounded-panel bg-petrol-900 px-3.5 pt-4 pb-5 text-white desk:px-[22px] desk:pt-[18px]">
        <div class="mb-4 flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
            <h1>{{ today()->translatedFormat('l, j F Y') }}</h1>
            @if ($openCount > 0)
                <p class="text-petrol-200">
                    @if ($openCount > count($timeline->bars))
                        {{ count($timeline->bars) }} dari {{ $openCount }} proyek yang belum selesai.
                    @else
                        {{ $openCount }} proyek belum selesai.
                    @endif
                </p>
            @endif
        </div>

        @if ($timeline->bars === [])
            <p class="max-w-[56ch] text-petrol-200">
                @if ($hasProjects)
                    Semua proyek yang bisa Anda buka sudah selesai atau dibatalkan.
                @elseif ($canCreate)
                    Jadwal proyek akan tampil di sini setelah proyek pertama dibuat.
                @else
                    Anda belum ditugaskan ke proyek mana pun. Minta manajer proyek atau administrator menugaskan Anda.
                @endif
            </p>
        @else
            <div class="relative grid gap-y-2 desk:grid-cols-[210px_minmax(0,1fr)]">
                @foreach ($timeline->bars as $bar)
                    <a href="{{ route('projects.show', $bar['project']) }}" class="on-dark self-center pr-4 leading-tight text-white no-underline hover:underline max-desk:mt-1.5">
                        <span class="line-clamp-1" style="font-weight: 560">{{ $bar['project']->name }}</span>
                        <small class="block text-xs text-petrol-200">{{ $bar['project']->code }}, {{ Str::lower($bar['project']->status->label()) }}</small>
                    </a>
                    <div class="relative h-9 rounded-[3px]">
                        @foreach ($timeline->months as $month)
                            <i class="absolute inset-y-0 w-px bg-petrol-700" style="left: {{ $month['left'] }}%"></i>
                        @endforeach
                        <div
                            @class([
                                'absolute inset-y-0 flex items-center overflow-hidden rounded px-2.5 whitespace-nowrap',
                                'hazard text-safety-ink' => $bar['isLate'],
                                'bg-petrol-300 text-petrol-950' => ! $bar['isLate'] && $bar['project']->status === App\Core\Projects\ProjectStatus::Active,
                                'bg-[#d5e4e2] text-petrol-950' => ! $bar['isLate'] && $bar['project']->status !== App\Core\Projects\ProjectStatus::Active,
                                'open-ended' => $bar['isOpenEnded'],
                            ])
                            style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%; font-weight: 600"
                        >
                            <span class="relative z-10 truncate bg-inherit pr-1">
                                @if ($bar['isLate'])
                                    Lewat {{ $bar['project']->ends_on->translatedFormat('j M') }}
                                @elseif ($bar['isOpenEnded'])
                                    Mulai {{ $bar['project']->starts_on->translatedFormat('j M Y') }}
                                @else
                                    Sampai {{ $bar['project']->ends_on->translatedFormat('j M Y') }}
                                @endif
                            </span>
                        </div>
                        <i class="absolute -inset-y-1 w-0.5 bg-white desk:hidden" style="left: {{ $timeline->today }}%"></i>
                    </div>
                @endforeach

                <div class="relative h-5 text-xs text-petrol-200 desk:col-start-2">
                    @foreach ($timeline->months as $month)
                        <span class="absolute pl-1 whitespace-nowrap {{ count($timeline->months) > 7 && $loop->index % 3 ? 'max-desk:hidden' : '' }}" style="left: {{ $month['left'] }}%">{{ $month['label'] }}</span>
                    @endforeach
                </div>

                <div class="h-5 desk:col-start-2"></div>

                <div class="pointer-events-none absolute inset-y-0 right-0 left-0 desk:left-[210px]" aria-hidden="true">
                    <i class="absolute bottom-0 w-0.5 bg-white max-desk:h-10 desk:top-0" style="left: {{ $timeline->today }}%"></i>
                    <b class="absolute bottom-0 -translate-x-1/2 rounded bg-white px-1.5 text-xs leading-5 text-petrol-900" style="left: clamp(26px, {{ $timeline->today }}%, calc(100% - 26px))">Hari ini</b>
                </div>
            </div>
        @endif
    </section>

    @if ($serverProblems !== [])
        <x-panel title="Server perlu diperiksa" class="mb-5">
            <x-slot:aside><a href="{{ route('system.index') }}" class="btn btn-small">Buka halaman Server</a></x-slot:aside>
            <ul class="rows">
                @foreach ($serverProblems as $check)
                    <li>
                        <span class="flag" style="font-weight: 600">{{ $check->label }}: {{ Str::lcfirst($check->value) }}</span>
                        <span class="block text-sm text-muted">{{ $check->advice }}</span>
                    </li>
                @endforeach
            </ul>
        </x-panel>
    @endif

    @if ($waiting->isNotEmpty())
        <x-panel title="Menunggu persetujuan Anda" class="mb-5">
            <x-slot:aside><x-tag tone="wait">{{ $waiting->count() }} dokumen</x-tag></x-slot:aside>
            <ul class="rows">
                @foreach ($waiting->take($waitingLimit) as $request)
                    <li><x-approval-row :$request /></li>
                @endforeach
            </ul>
            @if ($waiting->count() > $waitingLimit)
                <p class="border-t border-line-soft px-[18px] py-3"><a href="{{ route('approvals.index') }}" class="link">Lihat semua</a></p>
            @endif
        </x-panel>
    @endif

    @if (! $hasProjects && $canCreate)
        <x-panel title="Mulai dari sini">
            <ol class="rows">
                @can('clients.manage')
                    <li class="flex flex-wrap items-center justify-between gap-3">
                        <span><b>Catat pemberi kerja</b><span class="block text-muted">Perusahaan atau instansi pemilik proyek. Mereka tidak mendapat akun.</span></span>
                        <a href="{{ route('clients.index') }}" class="btn">Buka pemberi kerja</a>
                    </li>
                @endcan
                <li class="flex flex-wrap items-center justify-between gap-3">
                    <span><b>Buat proyek pertama</b><span class="block text-muted">Isi kode, jadwal, dan jenis kontraknya.</span></span>
                    <a href="{{ route('projects.create') }}" class="btn btn-main">Buat proyek</a>
                </li>
                @can('users.manage')
                    <li class="flex flex-wrap items-center justify-between gap-3">
                        <span><b>Tambahkan karyawan</b><span class="block text-muted">Buat akunnya, lalu tugaskan ke proyek beserta perannya.</span></span>
                        <a href="{{ route('users.create') }}" class="btn">Tambah pengguna</a>
                    </li>
                @endcan
            </ol>
        </x-panel>
    @elseif ($followUps !== [])
        <x-panel title="Perlu dilengkapi">
            <x-slot:aside><x-tag tone="wait">{{ count($followUps) }} hal</x-tag></x-slot:aside>
            <ul class="rows">
                @foreach ($followUps as $item)
                    <li class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2.5">
                        <span class="min-w-0 flex-[1_1_260px]">
                            <span class="flag" style="font-weight: 600">{{ $item['title'] }}</span>
                            <span class="block text-sm text-muted">{{ $item['project']->name }}. {{ $item['detail'] }}</span>
                        </span>
                        <a href="{{ route($item['route'], $item['project']) }}" class="btn btn-small max-desk:w-full">{{ $item['action'] }}</a>
                    </li>
                @endforeach
            </ul>
        </x-panel>
    @endif
</x-layouts.app>
