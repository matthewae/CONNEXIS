@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Inventory\Contracts\MovementType;
    use App\Modules\Material\Reports\StockBookReport;
    use Illuminate\Support\Carbon;

    $quantity = fn ($value, string $unit): string => (float) $value == 0 ? '' : IndonesianNumber::format(round((float) $value, 4)).' '.$unit;
@endphp

<div>
    <x-page-head title="Buku Material" :back="route('projects.show', $project)" :back-label="$project->name">
        <x-slot:intro>Semua barang yang masuk dan keluar. Sisa stok dihitung dari catatannya, jadi tidak bisa diketik.</x-slot:intro>
        @if ($canPrint)
            <x-slot:actions>
                <a href="{{ route('projects.reports.index', [$project, ...array_filter(['laporan' => StockBookReport::KEY, 'dari' => $from, 'sampai' => $until, 'kategori' => $category, 'barang' => trim($search)])]) }}" class="btn"><x-icon name="print" /> Cetak atau Excel</a>
            </x-slot:actions>
        @endif
    </x-page-head>

    <x-panel>
        <form novalidate wire:submit="filter" class="grid gap-3 border-b border-line-soft px-[18px] py-3.5 grid-cols-2 items-start desk:grid-cols-3 wide:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.25fr)_162px_162px_auto]" role="search">
            <x-input label="Cari nama atau kode barang" name="search" type="search" wire:model="search" field-class="max-desk:col-span-2" />
            <x-select label="Kategori" name="category" wire:model="category">
                <option value="">Semua</option>
                @foreach ($categories as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </x-select>
            <x-select label="Gudang" name="warehouse" wire:model="warehouse">
                <option value="">Semua di proyek</option>
                @foreach ($warehouses as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </x-select>
            <x-date-input label="Dari tanggal" name="from" wire:model="from" />
            <x-date-input label="Sampai tanggal" name="until" wire:model="until" />
            <button type="submit" class="btn max-desk:col-span-2 desk:mt-[23px]"><x-icon name="search" /> Tampilkan</button>
        </form>

        @if ($rows->isEmpty())
            <x-empty :title="$isFiltered ? 'Tidak ada catatan yang cocok' : 'Buku Material masih kosong'">
                @if ($isFiltered)
                    Ubah pencarian atau rentang tanggalnya.
                    <x-slot:actions><button type="button" class="btn" wire:click="clearFilters">Tampilkan semua</button></x-slot:actions>
                @else
                    Isinya bertambah saat barang diterima, keluar, kembali, dipindahkan, atau dicocokkan.
                @endif
            </x-empty>
        @else
            <div class="overflow-x-auto" tabindex="0" role="region" aria-label="Isi Buku Material">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nama dan kode barang</th>
                            <th>Tanggal masuk</th>
                            <th class="text-right!">Jumlah masuk</th>
                            <th>Tanggal keluar</th>
                            <th class="text-right!">Jumlah keluar</th>
                            <th class="text-right!">Sisa stok</th>
                            <th>Bukti</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $isIncoming = (float) $row->quantity_in > 0;
                                $date = Carbon::parse($row->occurred_on)->translatedFormat('j M Y');
                                $note = collect([$row->reverses_id === null ? MovementType::from($row->type)->label() : null, $row->vendor_name, $row->description, count($warehouses) > 1 ? $warehouses[$row->warehouse_id] : null])->filter()->join(', ');
                                $url = $links["{$row->source_type}-{$row->source_id}"] ?? null;
                            @endphp
                            <tr wire:key="movement-{{ $row->id }}">
                                <td>
                                    <span style="font-weight: 600">{{ $row->item_name }}</span>
                                    <span class="block text-sm text-muted">{{ $row->item_code }}</span>
                                </td>
                                <td data-label="Tanggal masuk" class="whitespace-nowrap">{{ $isIncoming ? $date : '' }}</td>
                                <td data-label="Jumlah masuk" class="whitespace-nowrap desk:text-right">{{ $quantity($row->quantity_in, $row->unit_symbol) }}</td>
                                <td data-label="Tanggal keluar" class="whitespace-nowrap">{{ $isIncoming ? '' : $date }}</td>
                                <td data-label="Jumlah keluar" class="whitespace-nowrap desk:text-right">{{ $quantity($row->quantity_out, $row->unit_symbol) }}</td>
                                <td data-label="Sisa stok" class="whitespace-nowrap desk:text-right" style="font-weight: 640">{{ IndonesianNumber::format(round((float) $row->remaining, 4)) }} {{ $row->unit_symbol }}</td>
                                <td data-label="Bukti">
                                    <span>
                                        @if ($url)
                                            <a href="{{ $url }}" class="link">{{ $row->reference_number }}</a>
                                        @else
                                            {{ $row->reference_number }}
                                        @endif
                                        <span class="block text-sm break-words text-muted">{{ $note }}</span>
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        @endif
    </x-panel>
</div>
