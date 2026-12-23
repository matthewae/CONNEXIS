<div>
    <x-page-head title="Pengguna">
        <x-slot:intro>Karyawan yang memakai CONNEXIS. Akun yang tidak dipakai lagi dinonaktifkan, bukan dihapus, supaya riwayatnya tetap ada.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><a href="{{ route('users.create') }}" class="btn btn-main"><x-icon name="plus" /> Tambah pengguna</a></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form wire:submit="filter" class="flex flex-wrap items-end gap-3 border-b border-line-soft px-[18px] py-3.5" role="search">
            <div class="flex-[1_1_180px]">
                <label for="search" class="mb-1 block text-sm text-muted" style="font-weight: 560">Cari pengguna</label>
                <input id="search" type="search" wire:model="search" placeholder="Nama, email, atau telepon" class="control">
            </div>
            <div class="flex-[0_1_180px]">
                <label for="status" class="mb-1 block text-sm text-muted" style="font-weight: 560">Status</label>
                <select id="status" wire:model="status" wire:change="filter" class="control">
                    <option value="">Semua</option>
                    <option value="aktif">Aktif</option>
                    <option value="nonaktif">Nonaktif</option>
                </select>
            </div>
            <button type="submit" class="btn"><x-icon name="search" /> Cari</button>
        </form>

        @if ($users->isEmpty())
            <x-empty title="Tidak ada pengguna yang cocok">Ubah kata pencarian atau pilihan statusnya.</x-empty>
        @else
            <table class="data-table">
                <thead><tr><th>Nama</th><th>Peran perusahaan</th><th>Proyek</th><th>Terakhir masuk</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td>
                                <a href="{{ route('users.edit', $user) }}" class="link">{{ $user->name }}</a>
                                <span class="block text-sm break-all text-muted">{{ $user->email }}</span>
                            </td>
                            <td data-label="Peran perusahaan">{{ $user->roles->pluck('label')->join(', ') ?: 'Tidak ada' }}</td>
                            <td data-label="Proyek">{{ $user->projectMemberships->pluck('project.code')->unique()->join(', ') ?: 'Tidak ada' }}</td>
                            <td data-label="Terakhir masuk" class="desk:whitespace-nowrap">{{ $user->last_login_at?->translatedFormat('j M Y, H.i') ?? 'Belum pernah' }}</td>
                            <td data-label="Status"><x-tag :tone="$user->is_active ? 'good' : 'flat'">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</x-tag></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $users->links() }}
        @endif
    </x-panel>
</div>
