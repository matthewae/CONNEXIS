@props(['project', 'isNested' => false])

<tr {{ $attributes->class(['is-nested' => $isNested]) }}>
    <td @class(['desk:pl-[52px]!' => $isNested])>
        <a href="{{ route('projects.show', $project) }}" class="link">{{ $project->name }}</a>
        <span class="block text-sm text-muted">{{ $project->code }}@if ($project->location), {{ $project->location }}@endif</span>
    </td>
    <td data-label="Pemberi kerja">{{ $project->client->name }}</td>
    <td data-label="Jadwal" class="desk:whitespace-nowrap">{{ $project->starts_on->translatedFormat('j M Y') }} sampai {{ $project->ends_on?->translatedFormat('j M Y') ?? 'belum ditentukan' }}</td>
    <td data-label="Status"><x-project-status :status="$project->status" /></td>
</tr>
