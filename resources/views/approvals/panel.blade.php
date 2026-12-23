@php
    use App\Core\Approval\ApprovalStatus;
@endphp

<div>
    <x-panel title="Persetujuan">
        @if ($latest === null)
            <x-empty title="Belum diajukan">Setelah diajukan, urutan penyetuju dan keputusannya tampil di sini.</x-empty>
        @else
            <x-slot:aside><x-tag :tone="$latest->status->tone()">{{ $latest->status->label() }}</x-tag></x-slot:aside>

            <ol class="rows">
                <li>
                    <p style="font-weight: 600">Diajukan {{ $latest->submitter->name }}</p>
                    <p class="text-sm text-muted">{{ $latest->created_at->translatedFormat('j M Y H.i') }}</p>
                </li>
                @foreach ($latest->steps as $index => $step)
                    @php
                        $number = $index + 1;
                        $action = $latest->actions->firstWhere('step', $number);
                        $isWaiting = $latest->status === ApprovalStatus::Pending && $latest->current_step === $number;
                    @endphp
                    <li wire:key="step-{{ $number }}" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                        <div class="min-w-0">
                            <p @class(['flag' => $isWaiting, 'text-muted' => ! $action && ! $isWaiting]) style="font-weight: 600">{{ $step['role'] }}</p>
                            @if ($action)
                                <p class="text-sm text-muted">{{ $action->user->name }}, {{ $action->created_at->translatedFormat('j M Y H.i') }}</p>
                                @if ($action->note)
                                    <p class="mt-1 text-sm break-words">{{ $action->note }}</p>
                                @endif
                            @endif
                        </div>
                        <span class="text-sm {{ $action?->decision === ApprovalStatus::Rejected ? 'text-bad' : ($action?->decision === ApprovalStatus::Approved ? 'text-good' : 'text-muted') }}" style="font-weight: 600">
                            {{ $action?->decision->label() ?? ($isWaiting ? 'Menunggu' : 'Belum giliran') }}
                        </span>
                    </li>
                @endforeach
            </ol>

            @if ($canDecide)
                <div class="flex gap-2 border-t border-line-soft px-[18px] py-3.5 *:flex-1">
                    <button type="button" class="btn" x-on:click="$dispatch('open-dialog', { name: 'reject' })">Tolak</button>
                    <button type="button" class="btn btn-main" x-on:click="$dispatch('confirm', {
                        title: 'Setujui dokumen ini?',
                        message: @js("{$latest->subject_label}. Keputusan ini tercatat atas nama Anda."),
                        action: 'Setujui',
                        tone: 'main',
                        run: () => $wire.approve({{ $latest->id }}, {{ $latest->current_step }}),
                    })">Setujui</button>
                </div>
            @elseif ($canWithdraw)
                <div class="border-t border-line-soft px-[18px] py-3.5">
                    <button type="button" class="btn w-full" x-on:click="$dispatch('confirm', {
                        title: 'Tarik pengajuan ini?',
                        message: 'Dokumen kembali bisa diubah dan perlu diajukan lagi.',
                        action: 'Tarik pengajuan',
                        run: () => $wire.withdraw({{ $latest->id }}),
                    })">Tarik pengajuan</button>
                </div>
            @endif

            @if ($earlier->isNotEmpty())
                <details class="border-t border-line-soft px-[18px] py-3.5">
                    <summary class="link">Pengajuan sebelumnya ({{ $earlier->count() }})</summary>
                    <ul class="mt-2.5 grid gap-3 text-sm">
                        @foreach ($earlier as $request)
                            @php($last = $request->actions->last())
                            <li>
                                <p><b style="font-weight: 600">{{ $request->subject_label }}</b>: {{ Str::lower($request->status->label()) }}</p>
                                <p class="text-muted">{{ $last?->user->name }}, {{ $request->completed_at?->translatedFormat('j M Y H.i') }}</p>
                                @if ($last?->note)
                                    <p class="break-words">{{ $last->note }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endif
    </x-panel>

    @if ($canDecide)
        <x-dialog name="reject" title="Tolak pengajuan ini?">
            <form novalidate wire:submit="reject({{ $latest->id }}, {{ $latest->current_step }})">
                <div class="p-[18px]">
                    <x-field label="Alasan" name="reason" hint="Pengaju membaca alasan ini untuk memperbaiki dokumennya.">
                        <textarea id="reason" rows="3" maxlength="500" wire:model="reason" class="control" aria-describedby="reason-note"></textarea>
                    </x-field>
                </div>
                <footer class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
                    <button type="button" class="btn" x-on:click="$el.closest('dialog').close()">Kembali</button>
                    <button type="submit" class="btn btn-danger" wire:loading.attr="disabled" wire:target="reject">Tolak</button>
                </footer>
            </form>
        </x-dialog>
    @endif
</div>
