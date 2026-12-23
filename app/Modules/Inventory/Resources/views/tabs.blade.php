@props(['project', 'current'])

<nav aria-label="Bagian gudang" class="mb-5 flex gap-5 overflow-x-auto border-b border-line">
    @foreach (['stock' => ['Stok', route('inventory.stock.index', $project)], 'documents' => ['Transaksi', route('inventory.documents.index', $project)]] as $key => [$label, $url])
        <a href="{{ $url }}" class="-mb-px border-b-2 px-0.5 py-2.5 whitespace-nowrap no-underline {{ $key === $current ? 'border-petrol-600 text-petrol-600' : 'border-transparent text-muted hover:text-ink' }}" style="font-weight: 600" @if ($key === $current) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
