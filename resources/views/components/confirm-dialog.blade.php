{{--
    One confirmation dialog for the whole application. Open it from any page with:
    $dispatch('confirm', { title: '...', message: '...', action: 'Hapus', run: () => $wire.remove(1) })
    Add tone: 'main' when the action is not destructive.
--}}
<dialog
    wire:ignore
    x-data="{ title: '', message: '', action: '', tone: 'danger', run: null }"
    x-on:confirm.window="({ title, message, action, run, tone = 'danger' } = $event.detail); $el.showModal()"
    x-on:click.self="$el.close()"
    aria-labelledby="confirm-title"
    class="w-[min(440px,calc(100vw-28px))] rounded-panel p-0 text-ink shadow-[0_18px_60px_rgb(10_43_43/0.35)]"
>
    <div class="px-[18px] pt-[18px] pb-1">
        <h2 id="confirm-title" x-text="title"></h2>
        <p class="mt-1.5 text-muted" x-text="message"></p>
    </div>
    <footer class="flex justify-end gap-2 px-[18px] pt-3 pb-4">
        <button type="button" class="btn" autofocus x-on:click="$el.closest('dialog').close()">Batal</button>
        <button type="button" class="btn" x-bind:class="`btn-${tone}`" x-text="action" x-on:click="$el.closest('dialog').close(); run()?.catch?.(() => {})"></button>
    </footer>
</dialog>
