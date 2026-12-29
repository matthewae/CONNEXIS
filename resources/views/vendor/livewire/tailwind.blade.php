<div>
    @if ($paginator->hasPages())
        <nav aria-label="Halaman" class="flex flex-wrap items-center justify-between gap-3 border-t border-line-soft px-[18px] py-3">
            <p class="text-sm text-muted">
                {{ $paginator->firstItem() }} sampai {{ $paginator->lastItem() }} dari {{ $paginator->total() }}
            </p>
            <div class="flex gap-2">
                <button type="button" class="btn btn-small" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage())>{{ __('pagination.previous') }}</button>
                <button type="button" class="btn btn-small" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages())>{{ __('pagination.next') }}</button>
            </div>
        </nav>
    @endif
</div>
