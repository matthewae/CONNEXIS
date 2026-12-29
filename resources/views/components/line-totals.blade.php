@props(['taxModes', 'taxRate', 'taxPortion', 'label' => 'Potongan untuk seluruh belanja (Rp)', 'field' => 'discount_amount', 'isExtra' => false, 'gross' => 'Harga barang'])

{{--
    One amount that is taken off or comes on top, tax, and a live preview of the totals. Goes in the footer slot of
    x-line-items. The tax mode lives in the Livewire property "tax_mode".
--}}
<div class="grid gap-x-10 gap-y-5 rounded-b-panel border-t border-line-soft bg-petrol-50 p-[18px] desk:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" x-data="{
    get sum() {
        return totals({ {{ $isExtra ? 'extra' : 'discount' }}: $wire.{{ $field }}, mode: $wire.tax_mode, rate: @js($taxRate), portion: @js($taxPortion) });
    },
}">
    <div class="grid content-start gap-4">
        <div class="grid gap-1">
            <label for="{{ $field }}" class="text-sm text-muted" style="font-weight: 560">{{ $label }}</label>
            <input id="{{ $field }}" type="text" inputmode="decimal" autocomplete="off" class="control" x-model="$wire.{{ $field }}" x-on:input="$wire.$errors.clear('{{ $field }}')" :aria-invalid="$wire.$errors.has('{{ $field }}') ? 'true' : null" aria-describedby="{{ $field }}-note">
            <p id="{{ $field }}-note" class="text-sm text-bad" style="font-weight: 560" x-text="$wire.$errors.first('{{ $field }}')"></p>
        </div>
        <div class="grid gap-1">
            <label for="tax_mode" class="text-sm text-muted" style="font-weight: 560">PPN</label>
            <select id="tax_mode" class="control" x-model="$wire.tax_mode">
                @foreach ($taxModes as $mode)
                    <option value="{{ $mode->value }}">{{ $mode->label() }}</option>
                @endforeach
            </select>
            <p x-show="$wire.tax_mode !== 'none'" class="text-sm text-muted">Tarif {{ $taxRate }}%{{ $taxPortion[0] === $taxPortion[1] ? '' : " dari {$taxPortion[0]}/{$taxPortion[1]} harga" }}.</p>
        </div>
    </div>
    <dl class="grid content-start gap-2" aria-live="polite">
        <div class="flex justify-between gap-4"><dt class="text-muted">{{ $gross }}</dt><dd x-text="rupiah(sum.gross)"></dd></div>
        <div class="flex justify-between gap-4" x-show="sum.discount !== 0n"><dt class="text-muted">Potongan</dt><dd x-text="rupiah(-sum.discount)"></dd></div>
        <div class="flex justify-between gap-4" x-show="$wire.tax_mode !== 'none'"><dt class="text-muted" x-text="$wire.tax_mode === 'inclusive' ? 'Sudah termasuk PPN' : 'PPN'"></dt><dd x-text="rupiah(sum.tax)"></dd></div>
        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-2.5"><dt style="font-weight: 640">Jumlah akhir</dt><dd class="text-lg" style="font-weight: 680" x-text="rupiah(sum.grand)"></dd></div>
    </dl>
</div>
