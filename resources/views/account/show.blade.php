<x-layouts.app title="Akun saya">
    @php($user = auth()->user())

    <x-page-head title="Akun saya">
        <x-slot:actions>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn max-desk:w-full"><x-icon name="exit" /> Keluar</button>
            </form>
        </x-slot:actions>
    </x-page-head>

    <div class="grid items-start gap-5 wide:grid-cols-2">
        <x-panel title="Data akun">
            <dl class="rows">
                @foreach ([
                    'Nama' => $user->name,
                    'Email' => $user->email,
                    'Telepon' => $user->phone ?? 'Belum diisi',
                    'Peran perusahaan' => $user->roles->pluck('label')->join(', ') ?: 'Tidak ada. Akses Anda mengikuti penugasan di proyek.',
                ] as $label => $value)
                    <div class="grid gap-x-4 desk:grid-cols-[160px_minmax(0,1fr)]">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="break-words" style="font-weight: 560">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="border-t border-line-soft px-[18px] py-3 text-sm text-muted">Ada data yang salah? Minta administrator memperbaikinya.</p>
        </x-panel>

        <x-panel title="Ganti kata sandi">
            <form novalidate method="post" action="{{ route('user-password.update') }}" class="grid gap-4 p-[18px]">
                @csrf
                @method('put')
                <x-password label="Kata sandi saat ini" name="current_password" autocomplete="current-password" required />
                <x-password label="Kata sandi baru" name="password" autocomplete="new-password" hint="Minimal 10 karakter, memuat huruf dan angka." required />
                <x-password label="Ulangi kata sandi baru" name="password_confirmation" autocomplete="new-password" required />
                <p class="text-sm text-muted">Setelah diganti, perangkat lain yang memakai akun ini otomatis keluar.</p>
                <button type="submit" class="btn btn-main desk:justify-self-start">Ganti kata sandi</button>
            </form>
        </x-panel>
    </div>
</x-layouts.app>
