{{-- Days of every unit. At most 60 rows per table, because Dompdf is slow with one long table. --}}
@php
    use App\Core\Support\IndonesianNumber;
    use App\Modules\Equipment\Ownership;

    $days = fn (float|int $count): string => (float) $count === 0.0 ? '' : IndonesianNumber::format((string) $count);
@endphp

@foreach ($units->chunk(60) as $part)
    <table class="dense fixed">
        <thead>
            <tr>
                <th style="width: 4%">No.</th>
                <th>Alat</th>
                <th style="width: 11%">Kode unit</th>
                <th style="width: 23%">Kepemilikan</th>
                <th style="width: 8%" class="number">Hari di proyek</th>
                <th style="width: 7%" class="number">Dipakai</th>
                <th style="width: 7%" class="number">Jam</th>
                <th style="width: 9%" class="number">Menganggur</th>
                <th style="width: 6%" class="number">Rusak</th>
                <th style="width: 7%" class="number">Tanpa catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($part as $index => $row)
                @php($rental = $row['unit']->rentalItem?->rental)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row['unit']->item->name }}</td>
                    <td class="nowrap">{{ $row['unit']->code }}</td>
                    <td>{{ $row['unit']->ownership === Ownership::Owned ? 'Milik sendiri' : "Sewa, {$rental?->vendor->name}" }}</td>
                    <td class="number">{{ $days($row['onSite']) }}</td>
                    <td class="number">{{ $days($row['days']) }}</td>
                    <td class="number">{{ $days($row['hours']) }}</td>
                    <td class="number">{{ $days($row['idle']) }}</td>
                    <td class="number">{{ $days($row['broken']) }}</td>
                    <td class="number">{{ $days($row['missing']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endforeach
<p class="advice" style="margin-top: 6pt">Setengah hari dihitung 0,5. Hari tanpa catatan termasuk hari libur yang tidak diisi.</p>
