@php
    use App\Core\Support\IndonesianNumber;
@endphp

<div>
    <x-page-head title="Pekerja proyek">
        <x-slot:intro>Nama di daftar ini yang muncul di absensi proyek.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions>
                <a href="{{ route('workforce.workers.create', ['proyek' => $project->code]) }}" class="btn">Daftarkan baru</a>
                <button type="button" class="btn btn-main" x-on:click="$dispatch('open-dialog', { name: 'crew' })"><x-icon name="plus" /> Tambah pekerja</button>
            </x-slot:actions>
        @endif
    </x-page-head>

    <x-panel :title="$crew->whereNull('left_on')->count().' pekerja'">
        <x-slot:aside><label class="flex items-center gap-2 text-sm"><input type="checkbox" class="check" wire:model.live="with_former"> Termasuk yang sudah keluar</label></x-slot:aside>

        @if ($crew->isEmpty())
            <x-empty title="Belum ada pekerja di proyek ini">
                {{ $canManage ? 'Tambahkan dari data pekerja, atau daftarkan orang baru.' : 'Pengawas atau petugas tenaga kerja yang menambahkannya.' }}
            </x-empty>
        @else
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pekerja</th><th>Golongan</th><th>Jabatan</th><th>Mulai</th>
                        @if ($rates !== null)
                            <th class="text-right!">Tarif harian</th>
                        @endif
                        @if ($canManage)
                            <th><span class="sr-only">Tindakan</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($crew as $member)
                        <tr wire:key="crew-{{ $member->id }}">
                            <td>
                                <a href="{{ route('workforce.workers.show', $member->worker) }}" class="link">{{ $member->worker->name }}</a>
                                <span class="block text-sm text-muted">{{ $member->worker->code }}</span>
                            </td>
                            <td data-label="Golongan">{{ $member->worker->class->label() }}</td>
                            <td data-label="Jabatan">{{ $member->worker->position->name }}</td>
                            <td data-label="Mulai">
                                <span>{{ $member->joined_on->translatedFormat('j M Y') }}@if ($member->left_on)<span class="block text-sm text-muted">keluar {{ $member->left_on->translatedFormat('j M Y') }}</span>@endif</span>
                            </td>
                            @if ($rates !== null)
                                <td data-label="Tarif harian" class="desk:text-right">
                                    @if (isset($rates[$member->worker_id]))
                                        {{ IndonesianNumber::rupiah($rates[$member->worker_id]) }}
                                    @else
                                        <span class="flag">Belum diisi</span>
                                    @endif
                                </td>
                            @endif
                            @if ($canManage)
                                <td class="row-actions desk:text-right">
                                    @if ($member->left_on === null)
                                        <button type="button" class="btn btn-small max-desk:w-full" wire:click="askToLeave({{ $member->id }})">Keluarkan</button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-panel>

    @if ($canManage)
        <x-dialog name="crew" title="Tambah pekerja ke proyek">
            <form novalidate wire:submit="add">
                <div wire:ignore x-data="workerPicker('crew-candidates')" class="p-[18px] pb-0">
                    <script type="application/json" id="crew-candidates">@json($candidates)</script>
                    <label for="crew-search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari nama, nomor, atau jabatan</label>
                    <input id="crew-search" type="search" class="control" autocomplete="off" x-model="query" x-on:keydown.enter.prevent>
                    <p class="mt-1.5 text-sm text-muted" aria-live="polite" x-text="selected.length ? `${selected.length} dipilih` : 'Centang nama yang bekerja di proyek ini.'"></p>
                    <ul class="mt-2 max-h-[min(300px,40dvh)] overflow-y-auto rounded-control border border-line">
                        <template x-for="option in shown" :key="option.id">
                            <li class="border-b border-line-soft last:border-b-0">
                                <label class="flex items-start gap-3 px-3 py-2.5 has-checked:bg-petrol-50">
                                    <input type="checkbox" class="check mt-0.5" :value="option.id" x-model.number="selected">
                                    <span class="min-w-0">
                                        <span class="block break-words" style="font-weight: 600" x-text="option.name"></span>
                                        <span class="block text-sm text-muted" x-text="`${option.code}, ${option.detail}`"></span>
                                    </span>
                                </label>
                            </li>
                        </template>
                        <li x-show="!found.length" class="px-3 py-3 text-muted" x-text="options.length ? 'Tidak ada yang cocok.' : 'Semua pekerja aktif sudah ada di proyek ini.'"></li>
                        <li x-show="found.length > shown.length" class="px-3 py-2.5 text-sm text-muted" x-text="`${found.length - shown.length} lagi. Ketik nama untuk mempersempit.`"></li>
                    </ul>
                </div>
                <div class="grid gap-4 p-[18px]">
                    @error('selected')
                        <p class="text-sm text-bad" style="font-weight: 560">{{ $message }}</p>
                    @enderror
                    <x-date-input label="Mulai bekerja di proyek ini" name="joined_on" wire:model="joined_on" hint="Absensi sebelum tanggal ini tidak bisa diisi." />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="add">Tambahkan</button>
                </footer>
            </form>
        </x-dialog>

        <x-dialog name="leave" title="Keluarkan dari proyek?">
            <form novalidate wire:submit="leave">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">{{ $leavingName }} tidak muncul lagi di absensi setelah hari terakhirnya. Catatan lama tetap ada.</p>
                    <x-date-input label="Hari terakhir di proyek ini" name="left_on" wire:model="left_on" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="leave">Keluarkan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
