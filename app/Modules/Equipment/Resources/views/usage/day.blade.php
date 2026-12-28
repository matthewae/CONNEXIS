@php
    use App\Modules\Equipment\UsageState;

    $dayUrl = fn ($date) => route('equipment.usage.day', [$project, $date->toDateString()]);
@endphp

<div>
    <x-page-head :title="$day->translatedFormat('l, j F Y')" :back="route('equipment.site.index', $project)" back-label="Alat">
        <x-slot:intro>Pemakaian alat. Hari pakai alat milik sendiri dan jam alat sewa per jam menjadi biaya proyek.</x-slot:intro>
        <x-slot:actions>
            <a href="{{ $dayUrl($day->copy()->subDay()) }}" class="btn"><x-icon name="left" /> Sebelumnya</a>
            @if ($day->isBefore(today()))
                <a href="{{ $dayUrl($day->copy()->addDay()) }}" class="btn">Berikutnya <x-icon name="right" /></a>
            @endif
        </x-slot:actions>
    </x-page-head>

    @if ($units->isEmpty())
        <x-panel>
            <x-empty :title="$day->isAfter(today()) ? 'Hari ini belum tiba' : 'Tidak ada alat di tanggal ini'">
                Lembar ini memuat alat yang sedang berada di proyek pada tanggal tersebut.
                <x-slot:actions><a href="{{ route('equipment.site.index', $project) }}" class="btn">Kembali ke daftar alat</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @elseif ($isEditing)
        <section wire:ignore wire:key="sheet" class="rounded-panel border border-line bg-white" x-data="usageSheet({ source: 'usage-rows', draft: @js($draft) })">
            <script type="application/json" id="usage-rows">@json($rows)</script>

            <header class="panel-head">
                <h2>Isi pemakaian</h2>
                <button type="button" class="btn btn-small max-desk:w-full" x-on:click="fillRest('used')" x-show="count('')"><x-icon name="check" /> Isi sisanya dipakai</button>
                @if (count($units) > 12)
                    <div class="w-full">
                        <label for="find" class="sr-only">Cari alat</label>
                        <input id="find" type="search" class="control" placeholder="Cari nama atau kode alat" autocomplete="off" x-model="query">
                    </div>
                @endif
            </header>

            @if ($lastDay->lt(today()))
                <p class="border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm">Masa pengisian tanggal ini berakhir {{ $lastDay->translatedFormat('j F Y') }}. Anda masih bisa mengubahnya karena berhak menyetujui, dan setiap perubahan tercatat di riwayat.</p>
            @endif

            <p x-cloak x-show="isRestored" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm" role="status">
                Isian yang belum sempat disimpan sudah dikembalikan. Periksa, lalu simpan.
                <button type="button" class="link" x-on:click="discard()">Buang isian ini</button>
            </p>

            <template x-for="row in rows" :key="row.id">
                <fieldset :id="`row-${row.id}`" x-show="isShown(row)" class="grid gap-x-4 gap-y-2.5 border-b border-line-soft px-[18px] py-3.5 desk:grid-cols-[minmax(150px,1fr)_minmax(360px,1.5fr)_130px] desk:items-start">
                    <legend class="sr-only" x-text="`${row.name} ${row.detail}`"></legend>
                    <div class="flex min-w-0 items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="break-words" style="font-weight: 640" x-text="row.name"></p>
                            <p class="text-sm break-words text-muted" x-text="row.detail"></p>
                        </div>
                        <button type="button" class="link shrink-0 py-1 text-sm" x-show="row.state" x-on:click="clear(row)" :aria-label="`Kosongkan pemakaian ${row.name} ${row.detail}`">Kosongkan</button>
                    </div>
                    <div class="grid gap-2">
                        <div class="choices" role="radiogroup" :aria-label="`Pemakaian ${row.name}`">
                            @foreach ($states as $state)
                                <label data-tone="{{ $state->tone() }}">
                                    <input type="radio" :name="`state-${row.id}`" value="{{ $state->value }}" :checked="row.state === @js($state->value)" x-on:change="choose(row, @js($state->value))">
                                    {{ $state === UsageState::HalfDay ? '½ hari' : $state->label() }}
                                </label>
                            @endforeach
                        </div>
                        <div x-show="needsNote(row)">
                            <label class="sr-only" :for="`note-${row.id}`" x-text="`Catatan ${row.name}`"></label>
                            <input :id="`note-${row.id}`" type="text" maxlength="200" class="control" :placeholder="row.state === 'broken' ? 'Apa yang rusak' : 'Pekerjaannya, boleh kosong'" x-model="row.notes">
                        </div>
                        <p x-show="row.error" class="text-sm text-bad" style="font-weight: 560" x-text="row.error"></p>
                    </div>
                    <div x-show="isWorking(row)" class="grid grid-cols-[1fr_auto] items-center gap-2 desk:grid-cols-1">
                        <div class="relative">
                            <input type="text" inputmode="decimal" maxlength="6" class="control pr-11" :placeholder="row.needsHours ? 'Wajib' : ''" :aria-label="`Jam pakai ${row.name}`" :aria-invalid="Boolean(row.error)" x-model="row.hours" x-on:input="row.error = ''">
                            <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-sm text-muted" aria-hidden="true">jam</span>
                        </div>
                        <button type="button" class="link text-left text-sm max-desk:px-1" x-show="!needsNote(row)" x-on:click="row.showsNote = true; $nextTick(() => document.getElementById(`note-${row.id}`).focus())">Catatan</button>
                    </div>
                </fieldset>
            </template>

            <footer class="sticky bottom-[calc(58px+env(safe-area-inset-bottom))] z-[5] flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-b-panel border-t border-line bg-white px-[18px] py-3 shadow-[0_-8px_20px_rgb(10_43_43/0.06)] desk:bottom-0">
                <p class="text-sm" aria-live="polite">
                    @foreach ($states as $state)
                        <span x-show="count(@js($state->value))" class="mr-2 whitespace-nowrap"><b style="font-weight: 680" x-text="count(@js($state->value))"></b> {{ Str::lower($state->label()) }}</span>
                    @endforeach
                    <span x-show="count('')" class="flag whitespace-nowrap"><b style="font-weight: 680" x-text="count('')"></b> belum diisi</span>
                </p>
                <button type="button" class="btn btn-main max-desk:w-full" x-on:click="save()" :disabled="isBusy || !changed.length" x-text="saveLabel">Simpan pemakaian</button>
            </footer>
        </section>
    @else
        <x-panel title="Pemakaian">
            @if ($canManage && $project->status->isOpen() && ! $day->isAfter(today()))
                <p class="border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm">Pemakaian tanggal ini tidak bisa diubah lagi sejak {{ $lastDay->copy()->addDay()->translatedFormat('j F Y') }}. Bila ada yang salah, minta manajer proyek memperbaikinya.</p>
            @endif
            <table class="data-table">
                <thead><tr><th>Alat</th><th>Pemakaian</th><th>Catatan</th></tr></thead>
                <tbody>
                    @foreach ($units as $unit)
                        @php($entry = $usages->get($unit->id)?->entry())
                        <tr wire:key="unit-{{ $unit->id }}">
                            <td>
                                <a href="{{ route('equipment.units.show', $unit) }}" class="link">{{ $unit->item->name }}</a>
                                <span class="block text-sm break-words text-muted">{{ collect([$unit->code, $unit->description])->filter()->join(', ') }}</span>
                            </td>
                            <td data-label="Pemakaian">
                                @if ($entry)
                                    <x-tag :tone="$entry->state->tone()">{{ $entry->describe() }}</x-tag>
                                @else
                                    <span class="text-muted">Tidak diisi</span>
                                @endif
                            </td>
                            <td data-label="Catatan"><span class="min-w-0 break-words">{{ $entry?->notes }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-panel>
    @endif
</div>
