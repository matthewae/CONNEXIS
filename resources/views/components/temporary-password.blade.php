{{-- The password arrives in a browser event and exists only in this dialog. --}}
<dialog
    wire:ignore
    x-data="{ name: '', email: '', password: '', continueTo: null, copied: false }"
    x-on:temporary-password.window="({ name, email, password, continueTo } = $event.detail); copied = false; $el.showModal()"
    x-on:close="password = ''; continueTo && (window.location.href = continueTo)"
    aria-labelledby="temporary-password-title"
    class="w-[min(460px,calc(100vw-28px))] rounded-panel p-0 text-ink shadow-[0_18px_60px_rgb(10_43_43/0.35)]"
>
    <div class="grid gap-3 px-[18px] pt-[18px]">
        <h2 id="temporary-password-title">Kata sandi sementara untuk <span x-text="name"></span></h2>
        <p class="text-muted">Berikan langsung kepada orangnya. Kata sandi ini hanya tampil sekali dan harus diganti saat pertama masuk.</p>
        <dl class="grid gap-x-4 gap-y-1 rounded-control bg-petrol-50 px-4 py-3.5">
            <dt class="text-sm text-muted">Email</dt>
            <dd class="mb-2 break-all" x-text="email"></dd>
            <dt class="text-sm text-muted">Kata sandi</dt>
            <dd class="text-[21px] select-all" style="font-weight: 660; letter-spacing: 0.03em" x-text="password"></dd>
        </dl>
    </div>
    <footer class="flex flex-wrap justify-end gap-2 px-[18px] py-4">
        <button type="button" class="btn" x-on:click="navigator.clipboard?.writeText(password).then(() => copied = true)"><x-icon name="copy" /> <span x-text="copied ? 'Tersalin' : 'Salin kata sandi'"></span></button>
        <button type="button" class="btn btn-main" x-on:click="$el.closest('dialog').close()">Selesai</button>
    </footer>
</dialog>
