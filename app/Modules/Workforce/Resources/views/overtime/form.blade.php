@php
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\OvertimeMethod;

    $dayName = $isToday ? 'hari ini' : $day?->translatedFormat('j F Y');
@endphp

<div>
    <x-page-head title="Atur lembur" :back="route('workforce.overtime.index', $project)" back-label="Lembur">
        <x-slot:intro>Hasilnya belum berlaku. Kesediaan setiap orang dicatat dulu, lalu lemburnya disetujui.</x-slot:intro>
    </x-page-head>

    <form novalidate wire:submit="save" class="grid items-start gap-5 wide:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <x-panel title="Rencana">
            <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                <x-date-input label="Tanggal" name="work_date" wire:model.live="work_date" />
                <x-input label="Paling lambat sampai jam" name="until" wire:model.live.blur="until" inputmode="decimal" maxlength="5" :hint="'Batasnya '.$latestEnd.'.'" />
                <x-input label="Pekerjaan" name="purpose" wire:model="purpose" maxlength="200" placeholder="Pengecoran kolom lantai 2" field-class="desk:col-span-2" />

                <fieldset class="grid gap-1 desk:col-span-2">
                    <legend class="mb-1 text-sm text-muted" style="font-weight: 560">Cara memilih orang</legend>
                    <div class="choices" role="radiogroup" aria-label="Cara memilih orang">
                        <label><input type="radio" name="method" value="{{ OvertimeMethod::Random->value }}" wire:model="method" @disabled(! $isToday)> <span @class(['text-muted' => ! $isToday])>Undian</span></label>
                        <label><input type="radio" name="method" value="{{ OvertimeMethod::Manual->value }}" wire:model="method"> Pilih langsung</label>
                    </div>
                    <p class="text-sm text-muted">
                        @if ($isToday)
                            <span x-show="$wire.method === 'random'">Sistem mengundi dari semua yang memenuhi syarat. Yang jarang lembur lebih berpeluang.</span>
                            <span x-cloak x-show="$wire.method === 'manual'">Centang orangnya di daftar.</span>
                        @else
                            Undian hanya untuk lembur hari ini.
                        @endif
                    </p>
                </fieldset>

                <div class="desk:col-span-2" x-show="$wire.method === 'random'" @if (! $isToday) x-cloak @endif>
                    <x-input label="Jumlah orang yang dibutuhkan" name="count" wire:model="count" inputmode="numeric" maxlength="3" :hint="$isRecorded ? $drawable.' orang ikut undian.' : null" class="desk:max-w-[180px]" />
                </div>
            </div>
        </x-panel>

        <x-panel :title="'Yang bisa lembur '.$dayName" x-data="{ query: '' }">
            @if (! $isPossible)
                <x-empty title="Pilih tanggalnya dulu">Lembur dipilih dari pekerja yang hadir, jadi baru bisa diatur pada harinya.</x-empty>
            @elseif (! $isRecorded)
                <x-empty title="Absensi {{ $dayName }} belum diisi">
                    Lembur hanya untuk orang yang tercatat hadir seharian.
                    <x-slot:actions><a href="{{ route('workforce.attendance.day', [$project, $day->toDateString()]) }}" class="btn btn-main">Isi absensi</a></x-slot:actions>
                </x-empty>
            @else
                @error('picked')
                    <p class="px-[18px] pt-3.5 text-sm text-bad" style="font-weight: 560">{{ $message }}</p>
                @enderror
                @if ($able->isEmpty())
                    <x-empty title="Tidak ada yang bisa lembur">Lihat alasannya di bawah.</x-empty>
                @endif
                @if ($able->count() > 12)
                    <div class="border-b border-line-soft px-[18px] py-3">
                        <label for="find" class="sr-only">Cari nama pekerja</label>
                        <input id="find" type="search" class="control" placeholder="Cari nama pekerja" autocomplete="off" x-model="query" x-on:keydown.enter.prevent>
                    </div>
                @endif
                <ul class="rows">
                    @foreach ($able as $option)
                        <li wire:key="able-{{ $option->worker->id }}" class="py-0!" x-show="!query || @js(mb_strtolower($option->worker->name)).includes(query.trim().toLowerCase())">
                            <label class="flex items-start gap-3 py-2.5">
                                <input type="checkbox" class="check mt-0.5" value="{{ $option->worker->id }}" wire:model="picked" x-show="$wire.method === 'manual'" @if ($isToday) x-cloak @endif>
                                <span class="min-w-0 flex-1">
                                    <span class="block break-words" style="font-weight: 600">{{ $option->worker->name }}</span>
                                    <span class="block text-sm text-muted">{{ $option->worker->position->name }}, {{ $option->class->label() }}, mulai {{ ClockTime::write($option->startsAt) }}</span>
                                    @if ($option->declined !== null)
                                        <span class="block text-sm break-words">Sudah menolak {{ $dayName }}: {{ $option->declined }}</span>
                                    @endif
                                </span>
                                <span class="shrink-0 text-right text-sm">
                                    {{ $option->recentCount === 0 ? 'Belum lembur' : "{$option->recentCount} kali lembur" }}
                                    <span class="block text-muted" x-show="$wire.method === 'random'" @if (! $isToday) x-cloak @endif>{{ $option->isDrawable() ? 'Peluang '.$option->chance() : 'Tidak ikut undian' }}</span>
                                </span>
                            </label>
                        </li>
                    @endforeach
                </ul>
                @if ($able->isNotEmpty() && $days > 0)
                    <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Jumlah lembur dihitung dari {{ $days }} hari sebelumnya, di semua proyek.<span x-show="$wire.method === 'random'" @if (! $isToday) x-cloak @endif> Peluang 1/3 berarti kira-kira sepertiga dari orang yang belum lembur.</span></p>
                @endif
                @if ($unable->isNotEmpty())
                    <details class="border-t border-line-soft px-[18px] py-3" @if ($able->isEmpty()) open @endif>
                        <summary class="link">{{ $unable->count() }} orang tidak bisa ikut</summary>
                        <ul class="mt-2 grid gap-1.5 text-sm">
                            @foreach ($unable as $option)
                                <li class="flex justify-between gap-4"><span class="min-w-0 break-words">{{ $option->worker->name }}</span><span class="max-w-[60%] text-right text-muted">{{ $option->problem }}</span></li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            @endif
        </x-panel>

        <footer class="sticky bottom-[calc(58px+env(safe-area-inset-bottom))] z-[5] flex flex-wrap items-center justify-end gap-2 rounded-panel border border-line bg-white px-[18px] py-3 shadow-[0_-8px_20px_rgb(10_43_43/0.06)] max-desk:*:flex-1 desk:bottom-3 wide:col-span-2">
            <p class="mr-auto text-sm max-desk:hidden" x-cloak x-show="$wire.method === 'manual'" aria-live="polite" x-text="$wire.picked.length ? `${$wire.picked.length} orang dipilih` : 'Belum ada yang dipilih'"></p>
            <a href="{{ route('workforce.overtime.index', $project) }}" class="btn">Batal</a>
            <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save" @disabled($able->isEmpty()) x-text="$wire.method === 'random' ? 'Undi sekarang' : 'Simpan daftar'">Simpan</button>
        </footer>
    </form>
</div>
