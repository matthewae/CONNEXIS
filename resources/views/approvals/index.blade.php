<div>
    <x-page-head title="Persetujuan" />

    <x-panel title="Menunggu keputusan Anda" class="mb-5">
        @if ($waiting->isEmpty())
            <x-empty title="Tidak ada yang menunggu">Dokumen yang perlu Anda setujui akan muncul di sini.</x-empty>
        @else
            <x-slot:aside><x-tag tone="wait">{{ $waiting->count() }} dokumen</x-tag></x-slot:aside>
            <ul class="rows">
                @foreach ($waiting as $request)
                    <li wire:key="waiting-{{ $request->id }}"><x-approval-row :$request /></li>
                @endforeach
            </ul>
        @endif
    </x-panel>

    <x-panel title="Yang Anda ajukan">
        @if ($submitted->isEmpty())
            <x-empty title="Belum ada pengajuan">Ajukan dokumen dari halaman dokumennya.</x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Dokumen</th><th>Proyek</th><th>Diajukan</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($submitted as $request)
                        @php($isOpen = $authority->isOpen($request))
                        <tr wire:key="submitted-{{ $request->id }}">
                            <td>
                                @if ($isOpen && $request->approvable->canBeOpenedBy(auth()->user()))
                                    <a href="{{ $request->approvable->approvalUrl() }}" class="link">{{ $request->subject_label }}</a>
                                @else
                                    <span style="font-weight: 600">{{ $request->subject_label }}</span>
                                @endif
                                <span class="block text-sm text-muted">{{ $catalog->get($request->document_type)->label }}</span>
                            </td>
                            <td data-label="Proyek">{{ $request->project->name }}</td>
                            <td data-label="Diajukan">{{ $request->created_at->translatedFormat('j M Y') }}</td>
                            <td data-label="Status">
                                <span>
                                    <x-tag :tone="$request->status->tone()">{{ $request->status->label() }}</x-tag>
                                    @if ($request->status === App\Core\Approval\ApprovalStatus::Pending)
                                        <span class="mt-0.5 block text-sm text-muted">{{ $isOpen ? $request->currentRoleLabel() : 'Modulnya sedang dimatikan' }}</span>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $submitted->links() }}
        @endif
    </x-panel>
</div>
