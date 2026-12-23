<div>
    <x-page-head title="Peran dan izin">
        <x-slot:intro>Peran menentukan apa yang bisa dilihat dan dikerjakan seseorang. Satu orang boleh memegang beberapa peran.</x-slot:intro>
        @if ($canManage)
            <x-slot:actions><a href="{{ route('roles.create') }}" class="btn btn-main"><x-icon name="plus" /> Buat peran</a></x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <table class="data-table">
            <thead><tr><th>Peran</th><th>Bisa diberikan</th><th>Dipakai</th></tr></thead>
            <tbody>
                @foreach ($roles as $role)
                    <tr wire:key="role-{{ $role->id }}">
                        <td>
                            <a href="{{ route('roles.edit', $role) }}" class="link">{{ $role->label }}</a>
                            @if ($role->description)
                                <span class="block text-sm text-muted">{{ $role->description }}</span>
                            @endif
                        </td>
                        <td data-label="Bisa diberikan">{{ $role->is_company_only ? 'Untuk seluruh perusahaan' : 'Untuk perusahaan atau satu proyek' }}</td>
                        <td data-label="Dipakai">{{ $role->users_count }} di perusahaan, {{ $role->project_members_count }} di proyek</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-panel>

    @unless ($canManage)
        <p class="mt-3 text-sm text-muted">Hanya Super Administrator yang bisa mengubah izin.</p>
    @endunless
</div>
