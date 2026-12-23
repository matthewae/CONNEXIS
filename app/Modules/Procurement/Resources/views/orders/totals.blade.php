{{-- Discount, tax, and a live preview of the amounts. Goes in the footer slot of x-line-items. --}}
<div class="grid gap-x-10 gap-y-5 rounded-b-panel border-t border-line-soft bg-petrol-50 p-[18px] desk:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" x-data="{
    get sum() {
        return totals({ discount: $wire.discount_amount, mode: $wire.tax_mode, rate: @js($taxRate), portion: @js($taxPortion) });
    },
}">
    <div class="grid content-start gap-4">
        <div class="grid gap-1">
            <label for="discount_amount" class="text-sm text-muted" style="font-weight: 560">Potongan untuk seluruh belanja (Rp)</label>
            <input id="discount_amount" type="text" inputmode="decimal" autocomplete="off" class="control" x-model="$wire.discount_amount" x-on:input="$wire.$errors.clear('discount_amount')" :aria-invalid="$wire.$errors.has('discount_amount') ? 'true' : null" aria-describedby="discount_amount-note">
            <p id="discount_amount-note" class="text-sm text-bad" style="font-weight: 560" x-text="$wire.$errors.first('discount_amount')"></p>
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
        <div class="flex justify-between gap-4"><dt class="text-muted">Harga barang</dt><dd x-text="rupiah(sum.gross)"></dd></div>
        <div class="flex justify-between gap-4" x-show="sum.discount !== 0n"><dt class="text-muted">Potongan</dt><dd x-text="rupiah(-sum.discount)"></dd></div>
        <div class="flex justify-between gap-4" x-show="$wire.tax_mode !== 'none'"><dt class="text-muted" x-text="$wire.tax_mode === 'inclusive' ? 'Sudah termasuk PPN' : 'PPN'"></dt><dd x-text="rupiah(sum.tax)"></dd></div>
        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-2.5"><dt style="font-weight: 640">Jumlah akhir</dt><dd class="text-lg" style="font-weight: 680" x-text="rupiah(sum.grand)"></dd></div>
    </dl>
</div>
