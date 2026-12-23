@props(['label', 'cancel' => null])

<footer class="flex flex-wrap justify-end gap-2 border-t border-line-soft px-[18px] py-3.5 max-desk:*:flex-1">
    @if ($cancel)
        <a href="{{ $cancel }}" class="btn">Batal</a>
    @endif
    <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">{{ $label }}</button>
</footer>
