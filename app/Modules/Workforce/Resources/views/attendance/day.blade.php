@php
    use App\Core\Support\IndonesianNumber;

    $dayUrl = fn ($date) => route('workforce.attendance.day', [$project, $date->toDateString()]);
@endphp

<div>
    <x-page-head :title="$day->translatedFormat('l, j F Y')" :back="route('workforce.attendance.index', [$project, 'minggu' => $day->toDateString()])" back-label="Absensi">
        <x-slot:intro>
            @if ($sheet)
                Terakhir disimpan {{ $sheet->recorder->name }}, {{ $sheet->updated_at->translatedFormat('j M Y H.i') }}.
            @elseif ($day->isAfter(today()))
                Hari ini belum tiba.
            @else
                Belum ada absensi untuk hari ini.
            @endif
        </x-slot:intro>
        <x-slot:actions>
            <a href="{{ $dayUrl($day->copy()->subDay()) }}" class="btn"><x-icon name="left" /> Sebelumnya</a>
            @if ($day->isBefore(today()))
                <a href="{{ $dayUrl($day->copy()->addDay()) }}" class="btn">Berikutnya <x-icon name="right" /></a>
            @endif
        </x-slot:actions>
    </x-page-head>

    @if ($pending)
        <p class="panel mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 bg-safety-wash! px-[18px] py-3.5">
            <span class="flag text-safety-ink">Ada koreksi untuk tanggal ini yang menunggu persetujuan.</span>
            <a href="{{ route('workforce.corrections.show', [$project, $pending]) }}" class="link">Lihat koreksinya</a>
        </p>
    @endif

    <div @class(['grid items-start gap-5', 'wide:grid-cols-[minmax(0,1fr)_320px]' => $sheet !== null])>
        <div class="min-w-0">
            @if ($workers->isEmpty())
                <x-panel>
                    <x-empty title="Belum ada pekerja di tanggal ini">
                        Absensi memakai daftar pekerja proyek. Periksa juga tanggal mulai bekerjanya.
                        <x-slot:actions><a href="{{ route('workforce.crew.index', $project) }}" class="btn btn-main">Buka pekerja proyek</a></x-slot:actions>
                    </x-empty>
                </x-panel>
            @elseif ($isEditing)
                <section wire:ignore wire:key="grid" class="rounded-panel border border-line bg-white" x-data="attendanceSheet({ source: 'attendance-groups', draft: @js($grid['draft'].($isOpen ? '' : '.koreksi')) })">
                    <script type="application/json" id="attendance-groups">@json($grid['groups'])</script>

                    <header class="panel-head">
                        <h2>{{ $isOpen ? 'Isi absensi' : 'Ajukan koreksi' }}</h2>
                        <button type="button" class="btn btn-small max-desk:w-full" x-on:click="fillRest()" x-show="count('')"><x-icon name="check" /> Isi sisanya hadir</button>
                        @if (count($workers) > 12)
                            <div class="w-full">
                                <label for="find" class="sr-only">Cari nama pekerja</label>
                                <input id="find" type="search" class="control" placeholder="Cari nama pekerja" autocomplete="off" x-model="query">
                            </div>
                        @endif
                    </header>

                    @unless ($isOpen)
                        <p class="border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm">Absensi ini tidak bisa diubah langsung lagi sejak {{ $lastDay->copy()->addDay()->translatedFormat('j F Y') }}. Ubah yang perlu saja, lalu tulis alasannya. Absensi baru berubah setelah disetujui.</p>
                    @endunless

                    <p x-cloak x-show="isRestored" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm" role="status">
                        Isian yang belum sempat disimpan sudah dikembalikan. Periksa, lalu simpan.
                        <button type="button" class="link" x-on:click="discard()">Buang isian ini</button>
                    </p>

                    <template x-for="group in groups" :key="group.label">
                        <div>
                            <p class="flex flex-wrap justify-between gap-x-4 border-b border-line-soft bg-[#f7f9f9] px-[18px] py-2 text-sm">
                                <span style="font-weight: 650" x-text="group.label"></span>
                                <span class="text-muted" x-text="`Jam kerja ${group.from} sampai ${group.until}`"></span>
                            </p>
                            <template x-for="row in group.rows" :key="row.id">
                                <fieldset :id="`row-${row.id}`" x-show="isShown(row)" class="grid gap-x-4 gap-y-2.5 border-b border-line-soft px-[18px] py-3.5 desk:grid-cols-[minmax(150px,1fr)_minmax(330px,1.5fr)_156px] desk:items-start">
                                    <legend class="sr-only" x-text="row.name"></legend>
                                    <div class="flex min-w-0 items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="break-words" style="font-weight: 640" x-text="row.name"></p>
                                            <p class="text-sm break-words text-muted" x-text="row.detail"></p>
                                            <p x-show="row.elsewhere" class="text-sm" style="font-weight: 560" x-text="row.elsewhere === 1 ? 'Sudah tercatat penuh di proyek lain' : 'Sudah tercatat setengah hari di proyek lain'"></p>
                                        </div>
                                        <button type="button" class="link shrink-0 py-1 text-sm" x-show="row.status" x-on:click="clear(row)" :aria-label="`Kosongkan absensi ${row.name}`">Kosongkan</button>
                                    </div>
                                    <div class="grid gap-2">
                                        <div class="choices" role="radiogroup" :aria-label="`Kehadiran ${row.name}`">
                                            @foreach ($statuses as $status)
                                                <label data-tone="{{ $status->tone() }}">
                                                    <input type="radio" :name="`status-${row.id}`" value="{{ $status->value }}" :checked="row.status === @js($status->value)" x-on:change="choose(group, row, @js($status->value))">
                                                    {{ $status === App\Modules\Workforce\AttendanceStatus::HalfDay ? '½ hari' : $status->label() }}
                                                </label>
                                            @endforeach
                                        </div>
                                        <div x-show="needsNote(row)">
                                            <label class="sr-only" :for="`note-${row.id}`" x-text="`Catatan ${row.name}`"></label>
                                            <input :id="`note-${row.id}`" type="text" maxlength="200" class="control" placeholder="Catatan, boleh kosong" x-model="row.note">
                                        </div>
                                        <p x-show="row.error" class="text-sm text-bad" style="font-weight: 560" x-text="row.error"></p>
                                    </div>
                                    <div x-show="isAtWork(row)" class="grid grid-cols-[1fr_1fr_auto] items-center gap-2 desk:grid-cols-2">
                                        <input type="text" inputmode="decimal" maxlength="5" class="control text-center" placeholder="Masuk" :aria-label="`Jam masuk ${row.name}`" :aria-invalid="Boolean(row.error)" x-model="row.in" x-on:change="tidyTime(row, 'in')">
                                        <input type="text" inputmode="decimal" maxlength="5" class="control text-center" placeholder="Pulang" :aria-label="`Jam pulang ${row.name}`" :aria-invalid="Boolean(row.error)" x-model="row.out" x-on:change="tidyTime(row, 'out')">
                                        <button type="button" class="link text-sm max-desk:px-1 desk:col-span-2 desk:text-left" x-show="!needsNote(row)" x-on:click="row.showsNote = true; $nextTick(() => document.getElementById(`note-${row.id}`).focus())">Catatan</button>
                                    </div>
                                </fieldset>
                            </template>
                        </div>
                    </template>

                    <footer class="sticky bottom-[calc(58px+env(safe-area-inset-bottom))] z-[5] grid gap-2.5 rounded-b-panel border-t border-line bg-white px-[18px] py-3 shadow-[0_-8px_20px_rgb(10_43_43/0.06)] desk:bottom-0">
                        @unless ($isOpen)
                            <div>
                                <label for="reason" class="mb-1 block text-sm text-muted" style="font-weight: 560">Alasan koreksi</label>
                                <input id="reason" type="text" maxlength="300" class="control" placeholder="Pak Budi lupa dicatat, ada di foto lapangan" :aria-invalid="Boolean(reasonError)" x-model="reason" x-on:input="reasonError = ''">
                                <p x-cloak x-show="reasonError" class="mt-1 text-sm text-bad" style="font-weight: 560" x-text="reasonError"></p>
                            </div>
                        @endunless
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <p class="text-sm" aria-live="polite">
                                @foreach ($statuses as $status)
                                    <span x-show="count(@js($status->value))" class="mr-2 whitespace-nowrap"><b style="font-weight: 680" x-text="count(@js($status->value))"></b> {{ Str::lower($status->label()) }}</span>
                                @endforeach
                                <span x-show="count('')" class="flag whitespace-nowrap"><b style="font-weight: 680" x-text="count('')"></b> belum diisi</span>
                            </p>
                            <div class="flex gap-2 max-desk:w-full max-desk:*:flex-1">
                                @if ($isOpen)
                                    <button type="button" class="btn btn-main" x-on:click="save()" :disabled="isBusy || !changed.length" x-text="saveLabel">Simpan absensi</button>
                                @else
                                    <a href="{{ $dayUrl($day) }}" class="btn">Batal</a>
                                    <button type="button" class="btn btn-main" x-on:click="requestCorrection()" :disabled="isBusy || !changed.length">Ajukan koreksi</button>
                                @endif
                            </div>
                        </div>
                    </footer>
                </section>
            @else
                <x-panel title="Absensi">
                    @if ($canCorrect)
                        <x-slot:aside><a href="{{ route('workforce.attendance.day', [$project, $date, 'koreksi' => 1]) }}" class="btn btn-small">Ajukan koreksi</a></x-slot:aside>
                    @endif
                    <table class="data-table">
                        <thead><tr><th>Pekerja</th><th>Golongan</th><th>Kehadiran</th></tr></thead>
                        <tbody>
                            @foreach ($workers as $worker)
                                <tr wire:key="worker-{{ $worker->id }}">
                                    <td>
                                        <a href="{{ route('workforce.workers.show', $worker) }}" class="link">{{ $worker->name }}</a>
                                        <span class="block text-sm text-muted">{{ $worker->position->name }}, {{ $worker->code }}</span>
                                    </td>
                                    <td data-label="Golongan">{{ ($records->get($worker->id)->worker_class ?? $worker->class)->label() }}</td>
                                    <td data-label="Kehadiran"><x-workforce::entry :entry="$records->get($worker->id)?->entry()" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-panel>
            @endif
        </div>

        @if ($sheet)
            <div class="grid min-w-0 gap-5">
                @if ($overtimes?->isNotEmpty() || ($overtimes !== null && $canPlanOvertime))
                    <x-panel title="Lembur">
                        @if ($canPlanOvertime)
                            <x-slot:aside><a href="{{ route('workforce.overtime.create', [$project, 'tanggal' => $date]) }}" class="btn btn-small">Atur lembur</a></x-slot:aside>
                        @endif
                        @if ($overtimes->isEmpty())
                            <p class="px-[18px] py-3.5 text-sm text-muted">Belum ada lembur pada tanggal ini. Orangnya dipilih dari yang hadir seharian.</p>
                        @else
                            <ul class="rows">
                                @foreach ($overtimes as $overtime)
                                    <li>
                                        <a href="{{ route('workforce.overtime.show', [$project, $overtime]) }}" class="link">{{ $overtime->purpose }}</a>
                                        <p class="mt-1 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-sm text-muted">{{ $overtime->crew_count }} orang <x-tag :tone="$overtime->status->tone()">{{ $overtime->status->label() }}</x-tag></p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-panel>
                @endif
                <livewire:documents::attachment-panel :subject="$sheet" wire:key="files-{{ $sheet->id }}" />
            </div>
        @endif
    </div>
</div>
