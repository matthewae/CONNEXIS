<div>
    <x-page-head :title="$correction->approvalLabel()" :back="route('workforce.attendance.index', $project)" back-label="Absensi">
        <x-slot:actions><a href="{{ route('workforce.attendance.day', [$project, $correction->work_date->toDateString()]) }}" class="btn"><x-icon name="calendar" /> Lihat absensinya</a></x-slot:actions>
    </x-page-head>

    <dl class="panel mb-5 grid grid-cols-2 gap-x-5 gap-y-3 p-[18px] desk:flex desk:flex-wrap desk:gap-x-10">
        @foreach ([
            'Diajukan oleh' => $correction->requester->name,
            'Diajukan' => $correction->created_at->translatedFormat('j M Y H.i'),
        ] as $label => $value)
            <div class="min-w-0">
                <dt class="text-sm text-muted">{{ $label }}</dt>
                <dd class="break-words" style="font-weight: 640">{{ $value }}</dd>
            </div>
        @endforeach
        <div>
            <dt class="mb-0.5 text-sm text-muted">Status</dt>
            <dd><x-tag :tone="$correction->status->tone()">{{ $correction->status->label() }}</x-tag></dd>
        </div>
        <div class="col-span-2 desk:basis-full">
            <dt class="text-sm text-muted">Alasan</dt>
            <dd class="max-w-[80ch] break-words">{{ $correction->reason }}</dd>
        </div>
    </dl>

    <div class="grid items-start gap-5 wide:grid-cols-[minmax(0,1.9fr)_minmax(0,1fr)]">
        <x-panel title="Yang diubah">
            <table class="data-table">
                <thead><tr><th>Pekerja</th><th>Tercatat</th><th>Diubah menjadi</th></tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr wire:key="line-{{ $line->id }}">
                            <td>
                                <span style="font-weight: 600">{{ $line->worker->name }}</span>
                                <span class="block text-sm text-muted">{{ $line->worker->position->name }}, {{ $line->worker->class->label() }}</span>
                            </td>
                            <td data-label="Tercatat"><x-workforce::entry :entry="$line->entryBefore()" /></td>
                            <td data-label="Diubah menjadi">
                                @if ($line->after === null)
                                    <span class="text-bad" style="font-weight: 600">Dikosongkan</span>
                                @else
                                    <x-workforce::entry :entry="$line->entryAfter()" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-panel>

        <div class="grid gap-5">
            <livewire:approvals::approval-panel :subject="$correction" />
            <livewire:documents::attachment-panel :subject="$correction" />
        </div>
    </div>
</div>
