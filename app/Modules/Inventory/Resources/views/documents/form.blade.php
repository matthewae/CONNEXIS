@php
    use App\Modules\Inventory\StockDocumentType;

    $isIssue = $kind === StockDocumentType::Issue;
    $isTransfer = $kind === StockDocumentType::Transfer;
    $isCount = $kind === StockDocumentType::Adjustment;
    $isOpening = $kind === StockDocumentType::Opening;
    $cancel = route('inventory.stock.index', $project);
@endphp

<div class="max-w-[960px]">
    <x-page-head :title="$isIssue ? 'Catat barang keluar' : $kind->label()" :back="$cancel" back-label="Gudang dan stok">
        <x-slot:intro>
            {{ match (true) {
                $isIssue => 'Untuk barang yang dipakai di lapangan. Stok langsung berkurang dan biayanya masuk ke proyek ini.',
                $isTransfer => 'Untuk memindahkan barang ke gudang lain. Barangnya tetap stok, jadi belum menjadi biaya proyek.',
                $isCount => 'Hitung barangnya di gudang, lalu isi jumlah yang benar-benar ada. Stok berubah setelah selisihnya disetujui.',
                default => 'Untuk barang yang sudah ada di gudang sebelum memakai CONNEXIS. Setiap barang hanya bisa diisi sekali.',
            } }}
        </x-slot:intro>
    </x-page-head>

    @if ($options === [])
        <x-panel>
            <x-empty title="Belum ada barang di gudang">
                Barang bisa {{ $isTransfer ? 'dipindahkan' : 'keluar' }} setelah pembeliannya diterima atau stok awalnya dicatat.
                <x-slot:actions><a href="{{ route('inventory.documents.create', [$project, 'stok-awal']) }}" class="btn">Catat stok awal</a></x-slot:actions>
            </x-empty>
        </x-panel>
    @else
        <form novalidate wire:submit="save" class="grid gap-5">
            <x-panel :title="$isCount ? 'Gudang' : 'Gudang dan tanggal'">
                <div class="grid gap-4 p-[18px] desk:grid-cols-2">
                    @if ($sources === [])
                        <p class="text-muted desk:col-span-2">Proyek ini belum punya gudang. Gudang proyek dibuat dengan sendirinya saat transaksi ini disimpan.</p>
                    @else
                        <x-select :label="$isTransfer ? 'Dari gudang' : 'Gudang'" name="warehouse_id" wire:model="warehouse_id">
                            @foreach ($sources as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                    @endif
                    @if ($isTransfer)
                        <x-select label="Ke gudang" name="destination_warehouse_id" wire:model="destination_warehouse_id" :hint="count($destinations) < 2 ? 'Belum ada gudang lain. Tambahkan lewat Atur gudang di halaman stok.' : null">
                            <option value="">Pilih gudang tujuan</option>
                            @foreach ($destinations as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </x-select>
                    @endif
                    @unless ($isCount)
                        <x-date-input :label="$isOpening ? 'Dihitung per tanggal' : 'Tanggal'" name="occurred_on" wire:model="occurred_on" />
                    @endunless
                    @if ($isIssue)
                        <x-input label="Dipakai untuk" name="work_area" wire:model="work_area" maxlength="200" placeholder="Pengecoran kolom lantai 2" />
                        <x-input label="Diambil oleh" name="received_by" wire:model="received_by" maxlength="150" placeholder="Nama mandor atau pekerja" optional />
                    @endif
                    @if ($isCount)
                        <x-input label="Keterangan" name="reason" wire:model="reason" maxlength="200" placeholder="Hitung stok akhir bulan" />
                    @elseif ($isTransfer)
                        <x-input label="Keterangan" name="reason" wire:model="reason" maxlength="200" optional />
                    @endif
                </div>
            </x-panel>

            <x-panel title="Barang" class="overflow-visible!">
                @error('lines')
                    <p class="px-[18px] pt-3.5 text-bad" style="font-weight: 560">{{ $message }}</p>
                @enderror
                <x-line-items
                    source="stocked"
                    :$options
                    :blank="['quantity' => '', 'unit_price' => '', 'notes' => '']"
                    columns="{{ $canSetPrice ? 'desk:grid-cols-[130px_120px_170px_minmax(0,1fr)]' : 'desk:grid-cols-[150px_130px_minmax(0,1fr)]' }}"
                >
                    <x-line-field
                        :label="$isCount ? 'Jumlah di gudang' : 'Jumlah'"
                        field="quantity"
                        inputmode="decimal"
                        :note="$isOpening
                            ? 'inBaseUnit(line)'
                            : '[inBaseUnit(line), `'.($isCount ? 'Tercatat' : 'Stok').' ${fact(line).stock?.[$wire.warehouse_id] ?? 0}`].filter(Boolean).join(`. `)'"
                        is-first
                    />
                    <x-line-unit />
                    @if ($canSetPrice)
                        <x-line-field label="Harga satuan (Rp)" field="unit_price" inputmode="decimal" placeholder="Sesuai katalog" />
                    @endif
                    <x-line-field label="Catatan (boleh kosong)" field="notes" maxlength="300" field-class="{{ $canSetPrice ? '' : 'max-desk:col-span-2' }}" />
                </x-line-items>
            </x-panel>

            <div class="flex flex-wrap items-center justify-end gap-2 max-desk:*:flex-1">
                <a href="{{ $cancel }}" class="btn">Batal</a>
                <button type="submit" class="btn btn-main" wire:loading.attr="disabled" wire:target="save">{{ $isCount ? 'Simpan hasil hitung' : 'Simpan' }}</button>
            </div>
        </form>
    @endif
</div>
