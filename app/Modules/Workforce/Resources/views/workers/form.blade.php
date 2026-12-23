<div class="max-w-[760px]">
    <x-page-head
        :title="$worker ? 'Ubah data pekerja' : 'Daftarkan pekerja'"
        :back="$worker ? route('workforce.workers.show', $worker) : route('workforce.workers.index')"
        :back-label="$worker?->name ?? 'Pekerja'"
    />

    <form novalidate wire:submit="save" class="panel">
        <div class="grid gap-4 p-[18px] desk:grid-cols-2">
            <x-input label="Nama lengkap" name="name" wire:model="name" maxlength="120" hint="Sesuai KTP." autocomplete="off" field-class="desk:col-span-2" required />

            @if ($namesake !== '')
                <div class="rounded-control bg-safety-wash px-3.5 py-3 desk:col-span-2" role="alert">
                    <p class="flag text-safety-ink">Nama ini sudah terdaftar: {{ $namesake }}.</p>
                    <label class="mt-2 flex items-start gap-2.5">
                        <input type="checkbox" class="check mt-0.5" wire:model="is_namesake">
                        <span>Ini orang lain dengan nama yang sama</span>
                    </label>
                </div>
            @endif

            <fieldset class="desk:col-span-2">
                <legend class="mb-1.5 text-sm text-muted" style="font-weight: 560">Golongan</legend>
                <div class="grid gap-2.5 desk:grid-cols-2">
                    @foreach ($classes as $option)
                        <label class="flex items-start gap-2.5 rounded-control border border-line-strong p-3 has-checked:border-petrol-600 has-checked:bg-petrol-50">
                            <input type="radio" class="check mt-0.5" name="class" value="{{ $option->value }}" wire:model="class">
                            <span><span style="font-weight: 600">{{ $option->label() }}</span><span class="block text-sm text-muted">{{ $option->description() }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('class')
                    <p class="mt-1 text-sm text-bad" style="font-weight: 560">{{ $message }}</p>
                @enderror
            </fieldset>

            <x-select label="Jabatan" name="position_id" wire:model="position_id" required>
                <option value="">Pilih jabatan</option>
                @foreach ($positions as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </x-select>
            <x-input label="Nomor telepon" name="phone" wire:model="phone" type="tel" maxlength="30" placeholder="0812 3456 7890" optional />

            @unless ($worker)
                <x-select label="Proyek" name="project_id" wire:model="project_id" :hint="$needsProject ? null : 'Bisa diisi nanti.'">
                    <option value="">{{ $needsProject ? 'Pilih proyek' : 'Belum di proyek' }}</option>
                    @foreach ($projects as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </x-select>
                <x-date-input label="Mulai bekerja" name="starts_on" wire:model="starts_on" />
                @if ($canSetWage)
                    <x-input label="Tarif harian (rupiah)" name="daily_rate" wire:model="daily_rate" inputmode="decimal" placeholder="150.000" hint="Berlaku di semua proyek sejak tanggal mulai bekerja." optional />
                @endif
            @endunless

            <x-field label="Catatan" name="notes" optional class="desk:col-span-2">
                <textarea id="notes" name="notes" rows="2" maxlength="500" wire:model="notes" class="control" aria-describedby="notes-note"></textarea>
            </x-field>
        </div>

        @unless ($worker)
            <fieldset class="border-t border-line-soft p-[18px]">
                <legend class="float-left mb-1 flex w-full items-center gap-2" style="font-weight: 640"><x-icon name="lock" class="text-muted" /> Data pribadi</legend>
                <p class="clear-both mb-3 max-w-[60ch] text-sm text-muted">Disimpan terenkripsi, dan setiap kali dibuka tercatat siapa yang membukanya. Foto KTP diunggah di halaman pekerja setelah ini disimpan.</p>
                <div class="grid gap-4 desk:grid-cols-2">
                    <x-input label="NIK" name="identity_number" wire:model="identity_number" inputmode="numeric" maxlength="24" placeholder="16 angka" autocomplete="off" optional />
                    <x-input label="Alamat" name="address" wire:model="address" maxlength="300" autocomplete="off" optional />
                </div>
            </fieldset>
        @endunless

        <footer class="flex flex-wrap justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
            <a href="{{ $worker ? route('workforce.workers.show', $worker) : route('workforce.workers.index') }}" class="btn">Batal</a>
            @unless ($worker)
                <button type="button" class="btn" wire:click="save(true)" wire:loading.attr="disabled" wire:target="save">Simpan dan tambah lagi</button>
            @endunless
            <button type="submit" class="btn btn-main max-desk:basis-full" wire:loading.attr="disabled" wire:target="save">{{ $worker ? 'Simpan perubahan' : 'Daftarkan pekerja' }}</button>
        </footer>
    </form>
</div>
