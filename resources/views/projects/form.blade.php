<div class="max-w-[860px]">
    <x-page-head
        :title="$project ? 'Ubah proyek' : 'Buat proyek'"
        :back="$project ? route('projects.show', $project) : route('projects.index')"
        :back-label="$project ? $project->name : 'Semua proyek'"
    />

    @if ($clients->isEmpty())
        <x-panel>
            <x-empty title="Catat pemberi kerja lebih dulu">
                Setiap proyek dimiliki satu pemberi kerja.
                @can('clients.manage')
                    <x-slot:actions><a href="{{ route('clients.index') }}" class="btn btn-main">Buka pemberi kerja</a></x-slot:actions>
                @else
                    Minta administrator perusahaan menambahkannya.
                @endcan
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save" class="panel">
            <div class="grid gap-4 p-[18px] desk:grid-cols-6">
                <x-input label="Nama proyek" name="name" wire:model="name" maxlength="150" hint="Tulis lengkap, karena nama ini tercetak di surat dan laporan." field-class="desk:col-span-4" required />
                <x-input label="Kode proyek" name="code" wire:model="code" maxlength="20" hint="Contoh: RUKO-2027" class="uppercase placeholder:normal-case" field-class="desk:col-span-2" required />

                @if ($folders !== null)
                    <div class="grid items-start gap-4 desk:col-span-6 desk:grid-cols-2" x-data>
                        <x-select label="Folder" name="folder" wire:model="folder" hint="Untuk menyatukan proyek yang berkaitan, misalnya SD dan SMP dari satu sekolah." optional>
                            <option value="">Tanpa folder</option>
                            @foreach ($folders as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                            <option value="{{ App\Core\Projects\Livewire\ProjectForm::NEW_FOLDER }}">Buat folder baru</option>
                        </x-select>
                        <div x-cloak x-show="$wire.folder === @js(App\Core\Projects\Livewire\ProjectForm::NEW_FOLDER)">
                            <x-input label="Nama folder baru" name="folder_name" wire:model="folder_name" maxlength="150" hint="Contoh: Revitalisasi Sekolah Alam" />
                        </div>
                    </div>
                @endif

                <x-select label="Pemberi kerja" name="client_id" wire:model="client_id" field-class="desk:col-span-3" required>
                    <option value="">Pilih pemberi kerja</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}">{{ $client->name }}</option>
                    @endforeach
                </x-select>
                <x-select label="Jenis kontrak" name="contract_context" wire:model="contract_context" field-class="desk:col-span-3" required>
                    <option value="">Pilih jenis kontrak</option>
                    @foreach ($contexts as $context)
                        <option value="{{ $context->value }}">{{ $context->label() }}</option>
                    @endforeach
                </x-select>

                <x-input label="Nomor kontrak" name="contract_number" wire:model="contract_number" maxlength="100" field-class="desk:col-span-3" optional />
                <x-input label="Lokasi" name="location" wire:model="location" maxlength="255" field-class="desk:col-span-3" optional />

                <x-date-input label="Tanggal mulai" name="starts_on" wire:model="starts_on" field-class="desk:col-span-2" />
                <x-date-input label="Tanggal selesai" name="ends_on" wire:model="ends_on" field-class="desk:col-span-2" optional />
                <x-select label="Status" name="status" wire:model="status" field-class="desk:col-span-2">
                    @foreach ($statuses as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-select>
            </div>

            <x-form-actions :cancel="$project ? route('projects.show', $project) : route('projects.index')" :label="$project ? 'Simpan perubahan' : 'Buat proyek'" />
        </form>
    @endif
</div>
