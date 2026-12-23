<div>
    <x-page-head title="Riwayat perubahan" :back="$project ? route('projects.show', $project) : null" :back-label="$project?->name">
        <x-slot:intro>Siapa mengubah apa, dan kapan. Catatan ini tidak bisa diubah atau dihapus.</x-slot:intro>
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="grid items-end gap-3 border-b border-line-soft px-[18px] py-3.5 max-desk:grid-cols-2 desk:flex desk:flex-wrap" role="search">
            <div class="desk:flex-[1_1_170px]">
                <label for="user_id" class="mb-1 block text-sm text-muted" style="font-weight: 560">Dilakukan oleh</label>
                <select id="user_id" wire:model="user_id" class="control">
                    <option value="">Semua orang</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="desk:flex-[1_1_150px]">
                <label for="type" class="mb-1 block text-sm text-muted" style="font-weight: 560">Jenis data</label>
                <select id="type" wire:model="type" class="control">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}">{{ Str::ucfirst($label) }}</option>
                    @endforeach
                </select>
            </div>
            <x-date-input label="Dari tanggal" name="from" wire:model="from" bare field-class="desk:flex-[1_1_150px]" />
            <x-date-input label="Sampai tanggal" name="until" wire:model="until" bare field-class="desk:flex-[1_1_150px]" />
            <button type="submit" class="btn max-desk:col-span-2"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($entries === [])
            <x-empty :title="$isFiltered ? 'Tidak ada catatan yang cocok' : 'Belum ada catatan'">
                {{ $isFiltered ? 'Ubah orang, jenis, atau rentang tanggalnya.' : 'Perubahan data akan tercatat di sini dengan sendirinya.' }}
                @if ($isFiltered)
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @endif
            </x-empty>
        @else
            <ol class="rows">
                @foreach ($entries as $entry)
                    <li wire:key="audit-{{ $entry->log->id }}" class="grid gap-x-6 gap-y-1 desk:grid-cols-[150px_minmax(0,1fr)_minmax(0,1.2fr)]">
                        <time datetime="{{ $entry->log->created_at->toIso8601String() }}" class="text-sm text-muted">{{ $entry->log->created_at->translatedFormat('j M Y, H.i') }}</time>
                        <div class="min-w-0">
                            <p>{{ $entry->sentence() }} <b class="break-words" style="font-weight: 640">{{ $entry->log->subject_label }}</b></p>
                            <p class="text-sm text-muted">
                                {{ $entry->who() }}@if (! $project && $entry->log->project && $entry->log->subject_type !== 'project'), {{ $entry->log->project->name }}@endif
                            </p>
                        </div>
                        <div class="min-w-0 text-sm">
                            @foreach ($entry->changes() as $change)
                                <p class="break-words">
                                    <span class="text-muted">{{ $change['field'] }}:</span>
                                    @if ($change['before'] !== null && $change['after'] !== null)
                                        <del class="text-muted">{{ $change['before'] }}</del> menjadi <ins class="no-underline" style="font-weight: 600">{{ $change['after'] }}</ins>
                                    @else
                                        {{ $change['after'] ?? $change['before'] }}
                                    @endif
                                </p>
                            @endforeach
                            @if ($entry->log->note)
                                <p class="break-words"><span class="text-muted">Alasan:</span> {{ $entry->log->note }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            {{ $logs->links() }}
        @endif
    </x-panel>
</div>
