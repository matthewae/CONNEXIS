@php
    use App\Modules\Inventory\StockDocumentType;
@endphp

<x-dialog name="record" title="Catat transaksi stok">
    <div class="rows">
        @foreach (array_filter([
            'pindah' => ['Pindah gudang', 'Barang dipindahkan ke gudang lain. Belum menjadi biaya proyek.'],
            'cocokkan' => ['Cocokkan stok', 'Hasil hitung di gudang dibandingkan dengan catatan. Selisihnya perlu disetujui.'],
            'stok-awal' => ['Stok awal', 'Barang yang sudah ada di gudang sebelum memakai CONNEXIS.'],
        ], fn (string $slug): bool => $project->status->isOpen() || StockDocumentType::fromSlug($slug)?->isAllowedAfterProject(), ARRAY_FILTER_USE_KEY) as $slug => [$label, $explanation])
            <a href="{{ route('inventory.documents.create', [$project, $slug]) }}" class="group flex items-center justify-between gap-4 text-ink no-underline hover:bg-petrol-50">
                <span><span class="block group-hover:text-petrol-600" style="font-weight: 640">{{ $label }}</span><span class="block text-sm text-muted">{{ $explanation }}</span></span>
                <x-icon name="right" class="shrink-0 text-muted" />
            </a>
        @endforeach
        <p class="text-sm text-muted">Barang yang dibeli masuk lewat menu Pembelian. Barang yang kembali dari lapangan dicatat di halaman barang keluarnya.</p>
    </div>
</x-dialog>
