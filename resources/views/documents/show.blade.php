<div>
    <x-page-head :title="$document->title" :back="route('projects.documents.index', $project)" back-label="Dokumen">
        <x-slot:actions>
            @if ($canChange && $document->status->isOpen())
                <a href="{{ route('projects.documents.edit', [$project, $document]) }}" class="btn">Ubah keterangan</a>
            @endif
            @if ($canChange && $document->status->acceptsNewVersion())
                <button type="button" class="btn" x-on:click="$dispatch('open-dialog', { name: 'version' })"><x-icon name="upload" /> Versi baru</button>
            @endif
            @if ($canChange && $document->status->isOpen())
                <button type="button" class="btn btn-main" wire:click="submitForApproval" wire:loading.attr="disabled" wire:target="submitForApproval">Ajukan persetujuan</button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Nomor register' => $document->number,
            'Kategori' => $document->category->label(),
            'Nomor pada dokumen' => $document->reference_number,
            'Tanggal dokumen' => $document->document_date?->translatedFormat('j M Y'),
            'Yang boleh membuka' => $document->confidentiality->label(),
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
            <dd><x-tag :tone="$document->status->tone()">{{ $document->status->label() }}</x-tag></dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.62fr)_minmax(0,1fr)]">
        <div class="grid gap-5">
            <x-panel title="Berkas">
                @if ($showsPreview)
                    <a href="{{ route('projects.documents.file', [$project, $document, $latest->version]) }}" target="_blank" rel="noopener" class="block border-b border-line-soft bg-line-soft">
                        <img src="{{ route('projects.documents.file', [$project, $document, $latest->version]) }}" alt="{{ $document->title }}, versi {{ $latest->version }}" class="mx-auto max-h-[440px] w-auto object-contain" loading="lazy">
                    </a>
                @endif
                <ul class="rows">
                    @foreach ($versions as $version)
                        @php($file = route('projects.documents.file', [$project, $document, $version->version]))
                        <li wire:key="version-{{ $version->id }}" class="flex flex-wrap items-start justify-between gap-x-5 gap-y-2.5">
                            <div class="flex min-w-0 flex-[1_1_260px] items-start gap-3.5">
                                <x-icon name="file" class="mt-0.5 text-petrol-600" />
                                <div class="min-w-0">
                                    <p style="font-weight: 600">Versi {{ $version->version }}@if ($loop->first && $versions->count() > 1) <span class="text-sm text-muted" style="font-weight: 400">(terbaru)</span>@endif</p>
                                    <p class="text-sm break-words text-muted">{{ $version->original_name }}, {{ App\Core\Support\IndonesianNumber::fileSize($version->size) }}</p>
                                    <p class="text-sm text-muted">{{ $version->uploader->name }}, {{ $version->created_at->translatedFormat('j M Y H.i') }}</p>
                                    @if ($version->note)
                                        <p class="mt-1 text-sm break-words">{{ $version->note }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="flex gap-2 max-desk:w-full max-desk:*:flex-1">
                                @if (in_array($version->id, $readable, true))
                                    @if ($version->fileType()->opensInBrowser())
                                        <a href="{{ $file }}" target="_blank" rel="noopener" class="btn btn-small">Buka</a>
                                    @endif
                                    <a href="{{ $file }}?unduh=1" class="btn btn-small">Unduh</a>
                                @else
                                    <span class="flex items-center gap-1.5 text-sm text-muted"><x-icon name="lock" class="size-4" /> Akses terbatas</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-panel>

            @if ($canVoid)
                <p><button type="button" class="link" x-on:click="$dispatch('open-dialog', { name: 'void' })">Batalkan dokumen ini</button></p>
            @endif
        </div>

        @if ($transaction)
            <x-panel title="Lampiran transaksi">
                <div class="px-[18px] py-4">
                    <p class="text-muted">Berkas ini bukti untuk</p>
                    @if ($canOpenTransaction)
                        <a href="{{ $transaction->attachmentUrl() }}" class="link">{{ $transaction->attachmentLabel() }}</a>
                    @else
                        <p style="font-weight: 600">{{ $transaction->attachmentLabel() }}</p>
                    @endif
                </div>
            </x-panel>
        @elseif ($document->status !== App\Core\Documents\DocumentStatus::Attached)
            <livewire:approvals::approval-panel :subject="$document" />
        @endif
    </div>

    @if ($canChange && $document->status->acceptsNewVersion())
        <x-dialog name="version" title="Unggah versi baru">
            <form novalidate wire:submit="addVersion" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
                <div class="grid gap-4 p-[18px]">
                    @if ($document->status === App\Core\Documents\DocumentStatus::Approved)
                        <p class="rounded-control bg-safety-wash px-3.5 py-3 text-safety-ink">Dokumen ini sudah disetujui. Setelah berkasnya diganti, dokumen perlu diajukan lagi.</p>
                    @endif
                    <x-file-input label="Berkas" name="file" :$accept :$maxBytes />
                    <x-input label="Yang berubah" name="note" wire:model="note" maxlength="300" placeholder="Volume pekerjaan atap diperbaiki" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="addVersion">Simpan versi</button>
                </footer>
            </form>
        </x-dialog>
    @endif

    @if ($canVoid)
        <x-dialog name="void" title="Batalkan dokumen ini?">
            <form novalidate wire:submit="void">
                <div class="grid gap-4 p-[18px]">
                    <p class="text-muted">Dokumen tetap tersimpan dan bisa dibaca, tetapi ditandai batal. Tindakan ini tidak bisa dikembalikan.</p>
                    <x-input label="Alasan" name="reason" wire:model="reason" maxlength="300" placeholder="Salah unggah proyek" />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="void">Batalkan dokumen</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
