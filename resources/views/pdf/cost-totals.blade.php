{{-- Five cells of a cost recap: charged, carried, cost, price, and difference. --}}
@php
    use App\Core\Support\IndonesianNumber;
@endphp

<td class="number">{{ IndonesianNumber::rupiah($totals->charged) }}</td>
<td class="number">{{ IndonesianNumber::rupiah($totals->carried) }}</td>
<td class="number">{{ IndonesianNumber::rupiah($totals->cost()) }}</td>
<td class="number">{{ IndonesianNumber::rupiah($totals->price) }}</td>
@if ($totals->difference() === null)
    <td class="number wait">Belum lengkap</td>
@else
    <td class="number">{{ IndonesianNumber::rupiah($totals->difference()) }}</td>
@endif
