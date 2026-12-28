@if ($exception instanceof App\Core\ModuleRegistry\ModuleIsInactive)
    <x-error-page title="Modul {{ $exception->module }} sedang dimatikan">
        Halaman ini milik modul yang sedang tidak dipakai{{ $exception->project === null ? '' : " di {$exception->project->name}" }}. Datanya tetap tersimpan dan tampil lagi setelah modulnya diaktifkan.
        <x-slot:actions>
            @if ($exception->project !== null)
                <a href="{{ route('projects.show', $exception->project) }}" class="btn btn-main">Ke ringkasan proyek</a>
            @endif
            <a href="{{ url('/') }}" @class(['btn', 'btn-main' => $exception->project === null])>Ke beranda</a>
        </x-slot:actions>
    </x-error-page>
@else
    <x-error-page title="Halaman tidak ditemukan">
        Alamatnya salah, atau Anda tidak ditugaskan ke proyek tersebut.
        <x-slot:actions><a href="{{ url('/') }}" class="btn btn-main">Ke beranda</a></x-slot:actions>
    </x-error-page>
@endif
