<div class="max-w-[760px]">
    <x-page-head
        :title="$document ? 'Ubah keterangan dokumen' : 'Unggah dokumen'"
        :back="$document ? route('projects.documents.show', [$project, $document]) : route('projects.documents.index', $project)"
        :back-label="$document?->title ?? 'Dokumen'"
    />

    <form novalidate wire:submit="save" class="panel" x-data="{ busy: false }" x-on:file-busy="busy = $event.detail">
        <div class="grid gap-4 p-[18px] desk:grid-cols-2">
            @unless ($document)
                <x-file-input label="Berkas" name="file" :$accept :$maxBytes hint="PDF, foto, Word, Excel, atau DWG." field-class="desk:col-span-2" />
            @endunless
            <x-input label="Judul" name="title" wire:model="title" maxlength="150" placeholder="Kontrak induk" field-class="desk:col-span-2" required />
            <x-select label="Kategori" name="category" wire:model.live="category" required>
                <option value="">Pilih kategori</option>
                @foreach ($categories as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </x-select>
            <x-select label="Yang boleh membuka" name="confidentiality" wire:model="confidentiality" hint="Anda selalu bisa membuka berkas yang Anda unggah sendiri." required>
                @foreach ($levels as $level)
                    <option value="{{ $level->value }}" @disabled($category === 'identity' && $level->value !== 'personal_data')>{{ $level->label() }}</option>
                @endforeach
            </x-select>
            <x-input label="Nomor pada dokumen" name="reference_number" wire:model="reference_number" maxlength="100" optional />
            <x-date-input label="Tanggal dokumen" name="document_date" wire:model="document_date" optional />
        </div>
        <footer class="flex flex-wrap justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
            <a href="{{ $document ? route('projects.documents.show', [$project, $document]) : route('projects.documents.index', $project) }}" class="btn">Batal</a>
            <button type="submit" class="btn btn-main" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save">Simpan dokumen</button>
        </footer>
    </form>
</div>
