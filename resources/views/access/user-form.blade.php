<div>
    <x-page-head :title="$user?->name ?? 'Tambah pengguna'" :back="route('users.index')" back-label="Semua pengguna">
        @if ($user && ! $user->is_active)
            <x-slot:intro>Akun ini dinonaktifkan dan tidak bisa dipakai masuk.</x-slot:intro>
        @endif
    </x-page-head>

    <div @class(['grid items-start gap-5', 'wide:grid-cols-[minmax(0,1.62fr)_minmax(0,1fr)]' => $user, 'max-w-[860px]' => ! $user])>
        <form novalidate wire:submit="save" class="panel">
            <fieldset @disabled(! $canManage)>
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    <x-input label="Nama lengkap" name="name" wire:model="name" maxlength="100" field-class="desk:col-span-2" required />
                    <x-input label="Email" name="email" type="email" wire:model="email" hint="Dipakai untuk masuk." required />
                    <x-input label="Telepon" name="phone" type="tel" wire:model="phone" maxlength="30" optional />
                </div>

                <fieldset class="border-t border-line-soft px-[18px] py-4" @disabled($isSelf)>
                    <legend class="sr-only">Peran perusahaan</legend>
                    <h2 aria-hidden="true">Peran perusahaan</h2>
                    <p class="mt-1 mb-3 max-w-[68ch] text-muted">
                        @if ($isSelf)
                            Peran Anda sendiri hanya bisa diubah oleh administrator lain.
                        @else
                            Berlaku di semua proyek. Kosongkan jika karyawan hanya bekerja di proyek tertentu, lalu tugaskan dari halaman proyeknya.
                        @endif
                    </p>
                    <div class="grid gap-x-4 desk:grid-cols-2">
                        @foreach ($roles as $role)
                            <label class="flex items-start gap-2.5 py-2" wire:key="role-{{ $role->id }}">
                                <input type="checkbox" value="{{ $role->id }}" wire:model="role_ids" class="check mt-0.5" @disabled($role->isSuperAdministrator() && ! auth()->user()->isSuperAdministrator())>
                                <span>
                                    <span class="block" style="font-weight: 600">{{ $role->label }}</span>
                                    @if ($role->description)
                                        <span class="block text-sm text-muted">{{ $role->description }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </fieldset>

            @if ($canManage)
                <x-form-actions :cancel="route('users.index')" :label="$user ? 'Simpan perubahan' : 'Buat akun'" />
            @endif
        </form>

        @if ($user)
            <div class="grid gap-5">
                <x-panel title="Penugasan proyek">
                    @if ($memberships->isEmpty())
                        <p class="px-[18px] py-4 text-muted">Belum ditugaskan ke proyek. Penugasan diatur dari halaman proyek.</p>
                    @else
                        <ul class="rows">
                            @foreach ($memberships as $membership)
                                <li class="flex items-baseline justify-between gap-4">
                                    <a href="{{ route('projects.show', $membership->project) }}" class="link">{{ $membership->project->name }}</a>
                                    <span class="text-right text-muted">{{ $membership->role->label }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-panel>

                @if ($canManage && ! $isSelf)
                    <x-panel title="Akses akun">
                        <div class="rows">
                            <div class="grid gap-2.5">
                                <p class="text-muted">Lupa kata sandi dan tidak bisa membuka email? Buat kata sandi sementara. Kata sandi lamanya langsung tidak berlaku.</p>
                                <button type="button" class="btn justify-self-start" x-on:click="$dispatch('confirm', {
                                    title: 'Buat kata sandi sementara?',
                                    message: @js("Kata sandi {$user->name} yang sekarang langsung tidak berlaku dan perangkatnya otomatis keluar."),
                                    action: 'Buat kata sandi',
                                    run: () => $wire.issuePassword(),
                                })">Buat kata sandi sementara</button>
                            </div>
                            <div class="grid gap-2.5">
                                @if ($user->is_active)
                                    <p class="text-muted">Karyawan keluar dari perusahaan? Nonaktifkan akunnya. Riwayat pekerjaannya tetap tersimpan.</p>
                                    <button type="button" class="btn justify-self-start" x-on:click="$dispatch('confirm', {
                                        title: @js("Nonaktifkan akun {$user->name}?"),
                                        message: 'Ia langsung keluar dan tidak bisa masuk lagi sampai akunnya diaktifkan kembali.',
                                        action: 'Nonaktifkan',
                                        run: () => $wire.setActive(false),
                                    })">Nonaktifkan akun</button>
                                @else
                                    <p class="text-muted">Akun bisa dipakai lagi dengan peran dan penugasan yang sama.</p>
                                    <button type="button" class="btn justify-self-start" wire:click="setActive(true)">Aktifkan kembali</button>
                                @endif
                            </div>
                        </div>
                    </x-panel>
                @endif
            </div>
        @endif
    </div>

    @if ($canManage)
        <x-temporary-password />
    @endif
</div>
