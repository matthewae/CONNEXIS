{{-- Buttons to record a transaction. They go in the actions of a page head. --}}
<button type="button" class="btn" x-data x-on:click="$dispatch('open-dialog', { name: 'record' })">Transaksi lain</button>
@if ($project->status->isOpen())
    <a href="{{ route('inventory.documents.create', [$project, 'keluar']) }}" class="btn btn-main"><x-icon name="plus" /> Barang keluar</a>
@endif
