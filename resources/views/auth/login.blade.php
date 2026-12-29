<x-layouts.guest title="Masuk" heading="Masuk ke CONNEXIS">
    <p class="mb-6 text-muted">Pakai akun yang dibuatkan administrator perusahaan Anda.</p>

    <x-status />

    <form novalidate method="post" action="{{ route('login.store') }}" class="grid gap-4">
        @csrf
        <x-input label="Email" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus />
        <x-password label="Kata sandi" name="password" autocomplete="current-password" required />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="flex min-h-10 items-center gap-2.5"><input type="checkbox" name="remember" class="check"> Tetap masuk</label>
            <a href="{{ route('password.request') }}" class="link">Lupa kata sandi</a>
        </div>

        <button type="submit" class="btn btn-main">Masuk</button>
    </form>
</x-layouts.guest>
