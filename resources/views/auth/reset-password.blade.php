<x-layouts.guest title="Kata sandi baru" heading="Buat kata sandi baru">
    <p class="mb-6 text-muted">Setelah disimpan, masuk lagi dengan kata sandi baru.</p>

    <form novalidate method="post" action="{{ route('password.update') }}" class="grid gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ request()->route('token') }}">
        <x-input label="Email" name="email" type="email" :value="old('email', request()->string('email'))" autocomplete="username" required />
        <x-password label="Kata sandi baru" name="password" autocomplete="new-password" hint="Minimal 10 karakter, memuat huruf dan angka." required autofocus />
        <x-password label="Ulangi kata sandi baru" name="password_confirmation" autocomplete="new-password" required />
        <button type="submit" class="btn btn-main">Simpan kata sandi</button>
    </form>
</x-layouts.guest>
