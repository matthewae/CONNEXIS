<div>
    <x-page-head title="Dokumen" :back="route('projects.show', $project)" :back-label="$project->name">
        @if ($canManage)
            <x-slot:actions><a href="{{ route('projects.documents.create', $project) }}" class="btn btn-main"><x-icon name="upload" /> Unggah dokumen</a></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[2_1_220px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari judul atau nomor</label>
                <input id="search" type="search" wire:model="search" class="control">
            </div>
            <div class="flex-[1_1_150px]">
                <label for="category" class="mb-1 block text-sm text-muted" style="font-weight: 560">Kategori</label>
                <select id="category" wire:model="category" class="control">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-[1_1_150px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" class="control">
                    <option value="">Selain lampiran dan yang batal</option>
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn max-desk:w-full"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($documents->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada dokumen yang cocok' : 'Belum ada dokumen'">
                @if ($isFiltered)
                    Ubah kata pencarian, kategori, atau statusnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Simpan kontrak, gambar kerja, surat, dan berita acara proyek di sini supaya mudah dicari.
                @endif
            </x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Dokumen</th><th>Kategori</th><th>Diunggah</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($documents as $document)
                        <tr wire:key="document-{{ $document->id }}">
                            <td>
                                <a href="{{ route('projects.documents.show', [$project, $document]) }}" class="link">{{ $document->title }}</a>
                                @if ($document->confidentiality->permission())
                                    <span title="{{ $document->confidentiality->label() }}"><x-icon name="lock" class="inline size-4 text-muted" /><span class="sr-only">Akses terbatas</span></span>
                                @endif
                                <span class="block text-sm text-muted">{{ $document->number }}, versi {{ $document->latestVersion->version }}</span>
                            </td>
                            <td data-label="Kategori">{{ $document->category->label() }}</td>
                            <td data-label="Diunggah"><span>{{ $document->created_at->translatedFormat('j M Y') }} <span class="block text-sm text-muted">{{ $document->author->name }}</span></span></td>
                            <td data-label="Status"><x-tag :tone="$document->status->tone()">{{ $document->status->label() }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $documents->links() }}
        @endif
    </x-panel>
</div>
