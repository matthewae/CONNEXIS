<x-layouts.guest title="Lupa kata sandi" heading="Lupa kata sandi">
    <p class="mb-6 text-muted">Tulis email akun Anda. Kami kirim tautan untuk membuat kata sandi baru.</p>

    <x-status />

    <form novalidate method="post" action="{{ route('password.email') }}" class="grid gap-4">
        @csrf
        <x-input label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus />
        <button type="submit" class="btn btn-main">Kirim tautan</button>
    </form>

    <p class="mt-6 text-muted">Email tidak masuk? Administrator bisa memberi kata sandi sementara.</p>
    <a href="{{ route('login') }}" class="link mt-2 inline-block">Kembali ke halaman masuk</a>
</x-layouts.guest>
