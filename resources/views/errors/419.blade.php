<x-error-page title="Halaman sudah kedaluwarsa">
    Halaman terlalu lama dibuka. Kembali, muat ulang, lalu kirim lagi.
    <x-slot:actions><a href="{{ url()->previous() }}" class="btn btn-main">Kembali</a></x-slot:actions>
</x-error-page>
