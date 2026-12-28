@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Workforce\WorkerFileKind;
@endphp

<div>
    <x-page-head :title="$worker->name" :back="route('workforce.workers.index')" back-label="Pekerja">
        @if ($canManage)
            <x-slot:actions>
                @if ($canSwitch)
                    @if ($worker->is_active)
                        <button type="button" class="btn" x-on:click="$dispatch('confirm', {
                            title: @js("Nonaktifkan {$worker->name}?"),
                            message: 'Pekerja ini keluar dari semua proyek hari ini dan tidak muncul lagi di absensi. Catatan lamanya tetap ada.',
                            action: 'Nonaktifkan',
                            run: () => $wire.setActive(false),
                        })">Nonaktifkan</button>
                    @else
                        <button type="button" class="btn" wire:click="setActive(true)" wire:loading.attr="disabled">Aktifkan lagi</button>
                    @endif
                @endif
                <a href="{{ route('workforce.workers.edit', $worker) }}" class="btn">Ubah data</a>
            </x-slot:actions>
        @endif
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Nomor' => $worker->code,
            'Golongan' => $worker->class->label(),
            'Jabatan' => $worker->position->name,
            'Telepon' => $worker->phone,
        ] as $label => $value)
            @if ($value)
                <div class="min-w-0">
                    <dt class="text-sm text-muted">{{ $label }}</dt>
                    <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$worker->is_active ? 'good' : 'flat'">{{ $worker->is_active ? 'Aktif' : 'Nonaktif' }}</x-tag></dd>
        </div>
        @if ($worker->notes)
            <div class="col-span-2 desk:basis-full">
                <dt class="text-sm text-muted">Catatan</dt>
                <dd class="max-w-[80ch] break-words whitespace-pre-line">{{ $worker->notes }}</dd>
            </div>
        @endif
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            @if ($canSeeWages)
                <x-panel title="Tarif harian">
                    <x-slot:aside><span class="flex items-center gap-1.5 text-sm text-muted"><x-icon name="lock" class="size-4" /> Tidak pernah tampil di laporan eksternal</span></x-slot:aside>

                    @if ($canSetWages)
                        <form novalidate wire:submit="saveRate" class="grid items-start gap-3 border-b border-line-soft bg-petrol-50 px-[18px] py-3.5 desk:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_minmax(0,1fr)_auto]">
                            <x-input label="Tarif per hari" name="daily_rate" wire:model="daily_rate" inputmode="decimal" placeholder="150.000" />
                            <x-select label="Proyek" name="rate_project_id" wire:model="rate_project_id">
                                <option value="">Semua proyek</option>
                                @foreach ($rateProjects as $project)
                                    <option value="{{ $project->id }}">{{ $project->name }}</option>
                                @endforeach
                            </x-select>
                            <x-date-input label="Mulai berlaku" name="effective_from" wire:model="effective_from" />
                            <button type="submit" class="btn btn-main desk:mt-[25px]" wire:loading.attr="disabled" wire:target="saveRate">Simpan tarif</button>
                        </form>
                    @endif

                    @if ($rates->isEmpty())
                        <x-empty title="Tarif belum diisi">Absensi tetap bisa dicatat, tetapi upah baru bisa dihitung setelah tarifnya ada.</x-empty>
                    @else
                        <table class="data-table">
                            <thead><tr><th>Tarif per hari</th><th>Proyek</th><th>Mulai berlaku</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($rates as $rate)
                                    <tr wire:key="rate-{{ $rate->id }}">
                                        <td style="font-weight: 640">{{ IndonesianNumber::rupiah($rate->daily_rate) }}</td>
                                        <td data-label="Proyek">{{ $rate->project?->name ?? 'Semua proyek' }}</td>
                                        <td data-label="Mulai berlaku">{{ $rate->effective_from->translatedFormat('j M Y') }}</td>
                                        <td data-label="Status">
                                            <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                @if ($rate->isScheduled())
                                                    <x-tag tone="wait">Dijadwalkan</x-tag>
                                                    @if ($canSetWages)
                                                        <button type="button" class="link text-sm" x-on:click="$dispatch('confirm', {
                                                            title: 'Batalkan tarif ini?',
                                                            message: 'Tarif ini belum mulai berlaku, jadi aman dibatalkan.',
                                                            action: 'Batalkan tarif',
                                                            run: () => $wire.cancelRate({{ $rate->id }}),
                                                        })">Batalkan</button>
                                                    @endif
                                                @elseif (in_array($rate->id, $currentRateIds, true))
                                                    <x-tag tone="good">Berlaku</x-tag>
                                                @else
                                                    <x-tag>Sudah diganti</x-tag>
                                                @endif
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </x-panel>
            @endif

            @if ($canSeeWages && ($advances->isNotEmpty() || $payslips->isNotEmpty() || ! $owed->isZero()))
                <x-panel title="Kasbon dan slip upah">
                    <x-slot:aside><span class="text-sm">{{ $owed->isZero() ? 'Tidak punya sisa kasbon' : 'Sisa kasbon '.IndonesianNumber::rupiah($owed) }}</span></x-slot:aside>
                    <ul class="rows">
                        @foreach ($payslips as $payslip)
                            <li wire:key="payslip-{{ $payslip->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                <span class="min-w-0"><a href="{{ route('workforce.payroll.payslip', [$payslip->period->project, $payslip->period, $worker]) }}" class="link">Upah {{ $payslip->period->label() }}</a><span class="block text-sm text-muted">{{ $payslip->period->project->name }}</span></span>
                                <span class="desk:text-right"><span style="font-weight: 600">{{ IndonesianNumber::rupiah($payslip->net_pay) }}</span><span class="text-sm text-muted desk:block max-desk:ml-2">{{ $payslip->paid_on ? 'Dibayar '.$payslip->paid_on->translatedFormat('j M Y') : 'Belum dibayar' }}</span></span>
                            </li>
                        @endforeach
                        @foreach ($advances as $advance)
                            <li wire:key="advance-{{ $advance->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                <span class="min-w-0"><a href="{{ route('workforce.cash-advances.show', [$advance->project, $advance]) }}" class="link">Kasbon {{ $advance->requested_on->translatedFormat('j M Y') }}</a><span class="block text-sm break-words text-muted">{{ $advance->purpose }}, {{ $advance->project->name }}</span></span>
                                <span class="desk:text-right"><span style="font-weight: 600">{{ IndonesianNumber::rupiah($advance->amount) }}</span><span class="text-sm text-muted desk:block max-desk:ml-2">{{ $advance->outstanding()->isZero() ? $advance->statusLabel() : 'Sisa '.IndonesianNumber::rupiah($advance->outstanding()) }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif

            <x-panel title="Proyek">
                @if ($crews->isEmpty())
                    <x-empty title="Belum di proyek mana pun">Buka proyeknya, lalu tambahkan pekerja ini di menu Pekerja proyek.</x-empty>
                @else
                    <ul class="rows">
                        @foreach ($crews as $crew)
                            <li wire:key="crew-{{ $crew->id }}" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                <a href="{{ route('workforce.crew.index', $crew->project) }}" class="link">{{ $crew->project->name }}</a>
                                <span class="text-sm text-muted">{{ $crew->joined_on->translatedFormat('j M Y') }} {{ $crew->left_on ? "sampai {$crew->left_on->translatedFormat('j M Y')}" : 'sampai sekarang' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-panel>

            <x-panel title="Absensi terakhir">
                @if ($attendances->isEmpty())
                    <x-empty title="Belum ada absensi">Catatan hariannya tampil di sini setelah absensi proyek diisi.</x-empty>
                @else
                    <table class="data-table">
                        <thead><tr><th>Tanggal</th><th>Kehadiran</th><th>Jam</th><th>Proyek</th></tr></thead>
                        <tbody>
                            @foreach ($attendances as $attendance)
                                <tr wire:key="attendance-{{ $attendance->id }}">
                                    <td><a href="{{ route('workforce.attendance.day', [$attendance->project, $attendance->work_date->toDateString()]) }}" class="link">{{ $attendance->work_date->translatedFormat('l, j M Y') }}</a></td>
                                    <td data-label="Kehadiran"><span><x-workforce::status :status="$attendance->status" />@if ($attendance->note)<span class="mt-0.5 block text-sm break-words text-muted">{{ $attendance->note }}</span>@endif</span></td>
                                    <td data-label="Jam">{{ $attendance->entry()->hours() }}</td>
                                    <td data-label="Proyek">{{ $attendance->project->name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-panel>
        </div>

        <div class="grid gap-5">
            <section class="panel" x-data="{ identity: null, busy: false }" x-on:identity-changed.window="identity = null">
                <header class="panel-head">
                    <h2>Data pribadi</h2>
                    @if ($canManage && ($canSeePersonal || ! $hasIdentity))
                        <button type="button" class="btn btn-small" wire:click="editIdentity" wire:loading.attr="disabled" wire:target="editIdentity">{{ $hasIdentity ? 'Ubah' : 'Isi NIK' }}</button>
                    @endif
                </header>
                @if (! $hasIdentity)
                    <x-empty title="NIK belum diisi">{{ $canManage ? 'NIK mencegah satu orang terdaftar dua kali.' : 'Petugas tenaga kerja yang mengisinya.' }}</x-empty>
                @elseif (! $canSeePersonal)
                    <p class="flex items-start gap-2.5 px-[18px] py-4 text-muted"><x-icon name="lock" class="mt-0.5" /> NIK sudah tersimpan. Hanya peran dengan izin data pribadi yang bisa membukanya.</p>
                @else
                    <div class="px-[18px] py-4">
                        <dl class="grid gap-3">
                            <div>
                                <dt class="text-sm text-muted">NIK</dt>
                                <dd class="tracking-wide" style="font-weight: 640" x-text="identity ? (identity.number ?? 'Belum diisi').replace(/(\d{4})(?=\d)/g, '$1 ') : '•••• •••• •••• ••••'">•••• •••• •••• ••••</dd>
                            </div>
                            <div x-cloak x-show="identity">
                                <dt class="text-sm text-muted">Alamat</dt>
                                <dd class="break-words" x-text="identity?.address ?? 'Belum diisi'"></dd>
                            </div>
                        </dl>
                        <button type="button" class="btn btn-small mt-3" x-show="!identity" :disabled="busy" x-on:click="busy = true; $wire.revealIdentity().then((values) => (identity = values ?? null)).finally(() => (busy = false))">Lihat</button>
                        <button type="button" class="btn btn-small mt-3" x-cloak x-show="identity" x-on:click="identity = null">Sembunyikan</button>
                        <p class="mt-2.5 text-sm text-muted">Setiap kali dibuka, nama Anda dan waktunya tercatat di riwayat.</p>
                    </div>
                @endif
            </section>

            <x-panel title="Berkas pribadi">
                @if ($canManage)
                    <x-slot:aside><button type="button" class="btn btn-small" x-on:click="$dispatch('open-dialog', { name: 'worker-file' })"><x-icon name="upload" /> Tambah</button></x-slot:aside>
                @endif

                @if ($files->isEmpty())
                    <x-empty title="Belum ada berkas">{{ $canManage ? 'Foto KTP dari ponsel juga bisa. Berkasnya disimpan terenkripsi.' : 'KTP dan berkas lain tampil di sini.' }}</x-empty>
                @else
                    <ul class="rows">
                        @foreach ($files as $record)
                            <li wire:key="file-{{ $record->id }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2.5">
                                <div class="min-w-0 flex-[1_1_160px]">
                                    <p style="font-weight: 600">{{ WorkerFileKind::from($record->kind)->label() }}</p>
                                    @if ($record->note)
                                        <p class="text-sm break-words">{{ $record->note }}</p>
                                    @endif
                                    <p class="text-sm text-muted">{{ $record->uploader->name }}, {{ $record->created_at->translatedFormat('j M Y') }}, {{ IndonesianNumber::fileSize($record->size) }}</p>
                                </div>
                                <div class="flex items-center gap-2 max-desk:w-full max-desk:*:flex-1">
                                    @if ($readable($record))
                                        <a href="{{ route('workforce.workers.file', [$worker, $record->id]) }}" target="_blank" rel="noopener" class="btn btn-small">Buka</a>
                                    @else
                                        <span class="flex items-center gap-1.5 text-sm text-muted"><x-icon name="lock" class="size-4" /> Akses terbatas</span>
                                    @endif
                                    @if ($canManage && $canSeePersonal)
                                        <button type="button" class="btn btn-small btn-plain desk:px-1.5 max-desk:border-line-strong" wire:click="askToRemove({{ $record->id }})" aria-label="Hapus {{ WorkerFileKind::from($record->kind)->label() }}"><x-icon name="close" /></button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-panel>
        </div>
    </div>

    @if ($canManage)
        <x-dialog name="identity" title="NIK dan alamat">
            <form novalidate wire:submit="saveIdentity">
                <div class="grid gap-4 p-[18px]">
                    <x-input label="NIK" name="identity_number" wire:model="identity_number" inputmode="numeric" maxlength="24" placeholder="16 angka" autocomplete="off" />
                    <x-input label="Alamat" name="address" wire:model="address" maxlength="300" autocomplete="off" optional />
                    @unless ($canSeePersonal)
                        <p class="text-sm text-muted">Periksa sekali lagi. Setelah disimpan, Anda tidak bisa melihat atau mengubahnya.</p>
                    @endunless
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="saveIdentity">Simpan</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="worker-file" title="Tambah berkas pribadi">
            <form novalidate wire:submit="addFile" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
                <div class="grid gap-4 p-[18px]">
                    <x-select label="Jenis" name="kind" wire:model="kind">
                        @foreach ($kinds as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-file-input label="Berkas" name="file" :$accept :$maxBytes />
                    <x-input label="Keterangan" name="note" wire:model="note" maxlength="200" optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="addFile">Simpan berkas</button>
                </footer>
            </form>
        </x-dialog>

        @if ($canSeePersonal)
            <x-dialog name="remove-file" title="Hapus berkas ini?">
                <form novalidate wire:submit="removeFile">
                    <div class="grid gap-4 p-[18px]">
                        <p class="text-muted">Berkas dihapus dari server dan tidak bisa dikembalikan dari sini. Riwayat mencatat siapa yang menghapus dan alasannya.</p>
                        <x-input label="Alasan" name="remove_reason" wire:model="remove_reason" maxlength="300" placeholder="Fotonya buram, diganti yang baru" />
                    </div>
                    <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                        <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                        <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="removeFile">Hapus berkas</button>
                    </footer>
                </form>
            </x-dialog>
        @endif
    @endif
</div>
