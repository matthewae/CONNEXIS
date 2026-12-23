<div>
    @if ($paginator->hasPages())
        <nav aria-label="Halaman" class="flex justify-end gap-2 border-t border-line-soft px-[18px] py-3">
            <button type="button" class="btn btn-small" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage())>{{ __('pagination.previous') }}</button>
            <button type="button" class="btn btn-small" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages())>{{ __('pagination.next') }}</button>
        </nav>
    @endif
</div>
