<x-layouts.guest title="Ganti kata sandi" heading="Ganti kata sandi sementara">
    <p class="mb-6 text-muted">Kata sandi Anda dibuat oleh administrator. Buat yang baru, yang hanya Anda ketahui.</p>

    <form novalidate method="post" action="{{ route('user-password.update') }}" class="grid gap-4">
        @csrf
        @method('put')
        <input type="hidden" name="first_sign_in" value="1">
        <x-password label="Kata sandi baru" name="password" autocomplete="new-password" hint="Minimal 10 karakter, memuat huruf dan angka." required autofocus />
        <x-password label="Ulangi kata sandi baru" name="password_confirmation" autocomplete="new-password" required />
        <button type="submit" class="btn btn-main">Simpan dan lanjutkan</button>
    </form>

    <form method="post" action="{{ route('logout') }}" class="mt-5">
        @csrf
        <button type="submit" class="link">Keluar</button>
    </form>
</x-layouts.guest>
