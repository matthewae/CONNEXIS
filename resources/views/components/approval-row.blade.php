@props(['request'])

<div class="flex flex-wrap items-center justify-between gap-x-5 gap-y-2.5">
    <span class="min-w-0 flex-[1_1_260px]">
        <span class="flag break-words" style="font-weight: 600">{{ $request->subject_label }}</span>
        <span class="block text-sm text-muted">{{ $request->project->name }}. Diajukan {{ $request->submitter->name }}, {{ $request->created_at->translatedFormat('j M Y') }}</span>
    </span>
    <a href="{{ $request->approvable->approvalUrl() }}" class="btn btn-small max-desk:w-full">Periksa</a>
</div>
