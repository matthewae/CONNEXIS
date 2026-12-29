<x-error-page title="Kiriman terlalu besar">
    Berkas yang dikirim melebihi batas server, jadi tidak ada yang tersimpan. Perkecil berkasnya, lalu kirim lagi.
    <x-slot:actions><a href="{{ url()->previous() }}" class="btn btn-main">Kembali</a></x-slot:actions>
</x-error-page>
