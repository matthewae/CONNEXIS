@php
    use App\Modules\Workforce\ClockTime;
    use App\Modules\Workforce\OvertimeCandidateStatus;
    use App\Modules\Workforce\OvertimeDraw;
    use App\Modules\Workforce\OvertimeStatus;

    $status = $overtime->status;
    $plannedEnd = ClockTime::write($overtime->planned_end);
    $decliningOne = $crew->firstWhere('id', $declining);
    // Three digits after the comma, also when the last ones are zero, so that numbers line up.
    $fraction = fn (float $value): string => number_format($value, 3, ',', '');
@endphp

<div>
    <x-page-head :title="'Lembur '.$overtime->work_date->translatedFormat('l, j F Y')" :back="route('workforce.overtime.index', $project)" back-label="Lembur">
        <x-slot:intro>{{ $overtime->purpose }}</x-slot:intro>
        <x-slot:actions>
            @if ($canPrint)
                <a href="{{ route('workforce.overtime.pdf', [$project, $overtime]) }}" target="_blank" rel="noopener" class="btn"><x-icon name="print" /> Cetak surat lembur</a>
            @endif
            @if ($canChange)
                <button type="button" class="btn" x-on:click="$dispatch('open-dialog', { name: 'plan' })">Ubah rencana</button>
                <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval" @disabled($unasked > 0 || $crew->isEmpty())>Ajukan persetujuan</button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Nomor' => $overtime->number,
            'Paling lambat' => $plannedEnd,
            'Cara memilih' => $overtime->method->label(),
            'Dibuat oleh' => $overtime->author->name,
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$overtime->awaitsHours() ? 'wait' : $status->tone()">{{ $status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <div class="grid min-w-0 gap-5">
            <x-panel :title="$isRecordingHours ? 'Jam selesai' : 'Yang lembur'">
                @if ($canChange && $unasked > 1)
                    <x-slot:aside><button type="button" class="btn btn-small" wire:click="accept(null)" wire:loading.attr="disabled" wire:target="accept"><x-icon name="check" /> Semua bersedia</button></x-slot:aside>
                @elseif ($canRecordHours && ! $isRecordingHours)
                    <x-slot:aside><button type="button" class="btn btn-small" wire:click="$set('editing_hours', true)">Ubah jam</button></x-slot:aside>
                @endif

                @if ($canChange)
                    <p class="border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm" role="status">
                        @if ($crew->isEmpty())
                            Tidak ada lagi yang ikut. Batalkan lembur ini, atau {{ $overtime->isDrawn() ? 'buat lembur baru' : 'tambahkan orang lain' }}.
                        @elseif ($unasked > 0)
                            Tanyakan kesediaan setiap orang. Tinggal {{ $unasked }} dari {{ $crew->count() }} orang.
                        @else
                            Semua bersedia. Ajukan supaya lemburnya disetujui.
                        @endif
                    </p>
                @elseif ($isRecordingHours)
                    <p class="border-b border-line-soft bg-petrol-50 px-[18px] py-3 text-sm">Isi jam pekerja benar-benar selesai, paling lambat {{ $plannedEnd }}. Hanya jam ini yang masuk hitungan upah.</p>
                @endif

                @if ($isRecordingHours)
                    <form novalidate wire:submit="saveHours" x-data>
                        <ul class="rows">
                            @foreach ($crew as $candidate)
                                <li wire:key="hours-{{ $candidate->id }}" class="grid gap-x-4 gap-y-2 desk:grid-cols-[minmax(0,1fr)_auto_auto] desk:items-center">
                                    <div class="min-w-0">
                                        <p class="break-words" style="font-weight: 640">{{ $candidate->worker->name }}</p>
                                        <p class="text-sm text-muted">{{ $candidate->worker->position->name }}, mulai {{ ClockTime::write($candidate->starts_at) }}</p>
                                        @error("ends.{$candidate->id}")
                                            <p class="text-sm text-bad" style="font-weight: 560" id="ends-{{ $candidate->id }}-note">{{ $message }}</p>
                                        @enderror
                                    </div>
                                    <div class="flex items-center gap-4 desk:contents">
                                        <input type="text" inputmode="decimal" maxlength="5" class="control w-[92px]! text-center" placeholder="Selesai" aria-label="Jam selesai {{ $candidate->worker->name }}" @error("ends.{$candidate->id}") aria-invalid="true" aria-describedby="ends-{{ $candidate->id }}-note" @enderror wire:model="ends.{{ $candidate->id }}" x-bind:disabled="Boolean($wire.skipped[{{ $candidate->id }}])">
                                        <label class="flex min-h-10 items-center gap-2 text-sm"><input type="checkbox" class="check" wire:model="skipped.{{ $candidate->id }}" aria-label="{{ $candidate->worker->name }} tidak jadi lembur"> Tidak jadi</label>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                            <button type="button" class="btn" x-on:click="$wire.ends = Object.fromEntries(Object.entries($wire.ends).map(([id, end]) => [id, end || @js($plannedEnd)]))">Isi sisanya {{ $plannedEnd }}</button>
                            <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveHours">Simpan jam</button>
                        </footer>
                    </form>
                @else
                    <ul class="rows">
                        @foreach ($crew as $candidate)
                            <li wire:key="crew-{{ $candidate->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5">
                                <div class="min-w-0 flex-[1_1_220px]">
                                    <p class="break-words" style="font-weight: 640">
                                        @if ($canOpenWorkers)
                                            <a href="{{ route('workforce.workers.show', $candidate->worker) }}" class="link">{{ $candidate->worker->name }}</a>
                                        @else
                                            {{ $candidate->worker->name }}
                                        @endif
                                    </p>
                                    <p class="text-sm text-muted">{{ $candidate->worker->position->name }}, {{ $candidate->worker_class->label() }}</p>
                                </div>
                                <p class="text-sm desk:min-w-[170px]">
                                    @if ($candidate->minutes !== null)
                                        <span @class(['text-muted' => $candidate->minutes === 0]) style="font-weight: 600">{{ $candidate->describeHours() }}</span>
                                    @else
                                        <span class="text-muted">{{ ClockTime::write($candidate->starts_at) }} sampai {{ $plannedEnd }}, {{ ClockTime::duration($candidate->expectedMinutes()) }}</span>
                                    @endif
                                </p>
                                @if ($canChange)
                                    <div class="flex flex-wrap items-center gap-2 max-desk:w-full">
                                        @if ($candidate->status === OvertimeCandidateStatus::Selected)
                                            <button type="button" class="btn btn-small max-desk:flex-1" wire:click="accept({{ $candidate->id }})" wire:loading.attr="disabled" wire:target="accept" aria-label="{{ $candidate->worker->name }} bersedia">Bersedia</button>
                                        @else
                                            <x-tag :tone="$candidate->status->tone()">{{ $candidate->status->label() }}</x-tag>
                                        @endif
                                        <button type="button" class="btn btn-small max-desk:flex-1" wire:click="askToDecline({{ $candidate->id }})" aria-label="{{ $candidate->worker->name }} tidak ikut">Tidak ikut</button>
                                    </div>
                                @elseif ($candidate->minutes === null)
                                    <x-tag :tone="$candidate->status->tone()">{{ $candidate->status->label() }}</x-tag>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    @if ($status === OvertimeStatus::Completed)
                        <p class="flex justify-between gap-4 border-t border-line-soft bg-[#f7f9f9] px-[18px] py-3" style="font-weight: 640"><span>Jumlah jam lembur</span><span>{{ ClockTime::duration($crew->sum('minutes')) }}</span></p>
                    @endif
                @endif

                @if ($canChange && ! $overtime->isDrawn())
                    <div class="border-t border-line-soft px-[18px] py-3"><button type="button" class="btn btn-small" x-on:click="$dispatch('open-dialog', { name: 'add-worker' })"><x-icon name="plus" /> Tambah pekerja</button></div>
                @endif

                @if ($declined->isNotEmpty())
                    <div class="border-t border-line-soft px-[18px] py-3.5">
                        <h3 class="text-sm text-muted" style="font-weight: 600">Tidak ikut</h3>
                        <ul class="mt-1.5 grid gap-1.5 text-sm">
                            @foreach ($declined as $candidate)
                                <li class="break-words"><b style="font-weight: 600">{{ $candidate->worker->name }}</b>: {{ $candidate->note }}@if ($candidate->replacement). <span class="text-muted">Digantikan {{ $candidate->replacement->worker->name }}.</span>@endif</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-panel>

            @if ($tickets !== null)
                <x-panel title="Hasil undian">
                    <x-slot:aside><x-tag :tone="$isRepeatable ? 'good' : 'bad'">{{ $isRepeatable ? 'Cocok saat diundi ulang' : 'Tidak cocok saat diundi ulang' }}</x-tag></x-slot:aside>
                    <div class="px-[18px] py-3.5 text-sm">
                        <p>Nomor undian <b style="font-weight: 640">{{ $overtime->draw_seed }}</b>, dibuat sistem {{ $overtime->created_at->translatedFormat('j M Y H.i') }}. {{ $tickets->count() }} orang ikut, {{ $overtime->requested_count }} dibutuhkan.</p>
                        @unless ($isRepeatable)
                            <p class="mt-1.5 text-bad" style="font-weight: 560">Catatan undian ini berubah setelah diundi. Hubungi administrator sebelum menyetujui.</p>
                        @endunless
                    </div>
                    <details class="border-t border-line-soft">
                        <summary class="link px-[18px] py-3">Lihat urutan dan angkanya</summary>
                        <p class="px-[18px] pb-3 text-sm text-muted">Setiap orang mendapat angka acak antara 0 dan 1. Angka itu dipangkatkan 1 + jumlah lemburnya dalam {{ $overtime->lookback_days }} hari sebelumnya, sehingga nilai orang yang sering lembur mengecil. Nilai terbesar terpilih lebih dulu, dan yang tidak terpilih menjadi cadangan sesuai urutan.</p>
                        <table class="data-table border-t border-line-soft">
                            <thead><tr><th>Urutan</th><th class="text-right!">Lembur</th><th class="text-right!">Angka acak</th><th class="text-right!">Nilai</th><th>Hasil</th></tr></thead>
                            <tbody>
                                @foreach ($tickets as $candidate)
                                    <tr wire:key="ticket-{{ $candidate->id }}">
                                        <td style="font-weight: 600">{{ $candidate->draw_rank }}. {{ $candidate->worker->name }}</td>
                                        <td data-label="Lembur" class="desk:text-right">{{ $candidate->recent_count }} kali</td>
                                        <td data-label="Angka acak" class="desk:text-right">{{ $fraction($candidate->draw_number / OvertimeDraw::NUMBERS) }}</td>
                                        <td data-label="Nilai" class="desk:text-right">{{ $fraction($candidate->ticket()->score()) }}</td>
                                        <td data-label="Hasil">{{ $candidate->status->label() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </details>
                </x-panel>
            @endif

            @if ($others->isNotEmpty())
                <x-panel title="Lembur lain pada tanggal ini">
                    <ul class="rows">
                        @foreach ($others as $other)
                            <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1.5">
                                <div class="min-w-0">
                                    <a href="{{ route('workforce.overtime.show', [$project, $other]) }}" class="link">{{ $other->number }}</a>
                                    <p class="text-sm break-words text-muted">{{ $other->purpose }}, {{ Str::lower($other->method->label()) }}</p>
                                </div>
                                <x-tag :tone="$other->status->tone()">{{ $other->status->label() }}</x-tag>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            @if ($canCancel)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'cancel' })">Batalkan lembur ini</button></p>
            @endif
        </div>

        <div class="grid min-w-0 gap-5">
            <livewire:approvals::approval-panel :subject="$overtime" />
            <livewire:documents::attachment-panel :subject="$overtime" />
        </div>
    </div>

    @if ($canChange)
        <x-dialog name="plan" title="Ubah rencana lembur">
            <form novalidate wire:submit="reschedule">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Pekerjaan" name="purpose" wire:model="purpose" maxlength="200" />
                    <x-input label="Paling lambat sampai jam" name="until" wire:model="until" inputmode="decimal" maxlength="5" :hint="'Batasnya '.$latestEnd.'. Bila jamnya diperpanjang, kesediaan semua orang ditanyakan lagi.'" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="reschedule">Simpan</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="decline" :title="($decliningOne?->worker->name ?? 'Orang ini').' tidak ikut?'">
            <form novalidate wire:submit="decline">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="Alasan" name="decline_reason" wire:model="decline_reason" maxlength="200" placeholder="Ada acara keluarga" />
                    @if ($overtime->isDrawn())
                        <p class="text-sm text-muted">{{ $nextReserve ? "Penggantinya cadangan berikutnya di urutan undian, yaitu {$nextReserve->worker->name}, selama masih memenuhi syarat." : 'Tidak ada cadangan lagi, jadi jumlah orangnya berkurang.' }}</p>
                    @else
                        <x-select label="Pengganti" name="replacement_id" wire:model="replacement_id" optional>
                            <option value="">Tanpa pengganti</option>
                            @foreach ($joinable as $option)
                                <option value="{{ $option->worker->id }}">{{ $option->worker->name }}, {{ $option->worker->position->name }}</option>
                            @endforeach
                        </x-select>
                    @endif
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="decline">{{ $overtime->isDrawn() && $nextReserve ? 'Ganti orangnya' : 'Keluarkan' }}</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canChange && ! $overtime->isDrawn())
        <x-dialog name="add-worker" title="Tambah pekerja">
            <form novalidate wire:submit="addWorker">
                <div class="grid gap-4 p-[18px]">
                    <x-select label="Pekerja yang bisa lembur" name="worker_id" wire:model="worker_id">
                        <option value="">Pilih pekerja</option>
                        @foreach ($joinable as $option)
                            <option value="{{ $option->worker->id }}">{{ $option->worker->name }}, {{ $option->worker->position->name }}</option>
                        @endforeach
                    </x-select>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="addWorker">Tambahkan</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canCancel)
        <x-dialog name="cancel" title="Batalkan lembur ini?">
            <form novalidate wire:submit="cancel">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $overtime->isDrawn() ? 'Hasil undiannya tetap tersimpan dan terlihat oleh penyetuju lembur lain pada tanggal ini.' : 'Catatannya tetap tersimpan dan bisa dibaca.' }}</p>
                    <x-input label="Alasan" name="cancel_reason" wire:model="cancel_reason" maxlength="300" placeholder="Hujan, pengecoran ditunda" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="cancel">Batalkan lembur</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
