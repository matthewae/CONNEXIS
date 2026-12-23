<div>
    <x-panel title="Lampiran">
        @if ($canAdd)
            <x-slot:aside><button type="button" class="btn btn-small" x-on:click="$dispatch('open-dialog', { name: 'attachment' })"><x-icon name="upload" /> Tambah</button></x-slot:aside>
        @endif

        @if ($rows->isEmpty())
            <x-empty title="Belum ada lampiran">
                {{ $canAdd ? 'Foto dari ponsel juga bisa. Ukurannya diperkecil dengan sendirinya.' : 'Berkas yang dilampirkan akan tampil di sini.' }}
            </x-empty>
        @else
            <ul class="rows">
                @foreach ($rows as $row)
                    @php($file = route('projects.documents.file', [$project, $row->document, $row->document->latestVersion->version]))
                    <li wire:key="attachment-{{ $row->id }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2.5">
                        <div class="min-w-0 flex-[1_1_180px]">
                            <p style="font-weight: 600">{{ $row->kind->label() }}</p>
                            <p class="text-sm break-words text-muted">{{ $row->document->reference_number ? "Nomor {$row->document->reference_number}" : $row->document->latestVersion->original_name }}</p>
                            <p class="text-sm text-muted">{{ $row->document->author->name }}, {{ $row->created_at->translatedFormat('j M Y') }}</p>
                        </div>
                        <div class="flex items-center gap-2 max-desk:w-full max-desk:*:flex-1">
                            @if (in_array($row->id, $readable, true))
                                <a href="{{ $file }}{{ $row->document->latestVersion->fileType()->opensInBrowser() ? '' : '?unduh=1' }}" target="_blank" rel="noopener" class="btn btn-small">Buka</a>
                                <a href="{{ route('projects.documents.show', [$project, $row->document]) }}" class="btn btn-small" aria-label="Rincian {{ Str::lower($row->kind->label()) }}">Rincian</a>
                            @else
                                <span class="flex items-center gap-1.5 text-sm text-muted"><x-icon name="lock" class="size-4" /> Akses terbatas</span>
                            @endif
                            @if ($canRemove)
                                <button type="button" class="btn btn-small btn-plain desk:px-1.5 max-desk:border-line-strong" x-on:click="$dispatch('confirm', {
                                    title: 'Lepaskan lampiran ini?',
                                    message: 'Berkasnya tetap tercatat sebagai dokumen batal.',
                                    action: 'Lepaskan',
                                    run: () => $wire.remove({{ $row->id }}),
                                })" aria-label="Lepaskan {{ Str::lower($row->kind->label()) }}"><x-icon name="close" /></button>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-panel>

    @if ($canAdd)
        <x-dialog name="attachment" title="Tambah lampiran">
            <form novalidate wire:submit="add" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
                <div class="grid gap-4 p-[18px]">
                    <x-select label="Jenis" name="kind" wire:model="kind">
                        @foreach ($kinds as $kind)
                            <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                        @endforeach
                    </x-select>
                    <x-file-input label="Berkas" name="file" :$accept :$maxBytes />
                    <x-input label="Nomor pada kertasnya" name="reference_number" wire:model="reference_number" maxlength="100" optional />
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Batal</button>
                    <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="add">Lampirkan</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
