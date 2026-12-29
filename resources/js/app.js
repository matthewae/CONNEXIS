import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import attendanceSheet from './attendance-sheet';
import dateField from './date-field';
import fileField from './file-field';
import itemPicker from './item-picker';
import lineItems from './line-items';
import usageSheet from './usage-sheet';
import workerPicker from './worker-picker';

Alpine.data('attendanceSheet', attendanceSheet);
Alpine.data('dateField', dateField);
Alpine.data('fileField', fileField);
Alpine.data('itemPicker', itemPicker);
Alpine.data('lineItems', lineItems);
Alpine.data('usageSheet', usageSheet);
Alpine.data('workerPicker', workerPicker);

/**
 * Livewire shows English browser dialogs when a request fails. These messages tell the user what to do.
 */
Livewire.interceptRequest(({ onError, onFailure }) => {
    const announce = () => window.dispatchEvent(new CustomEvent('request-failed'));

    onError(({ response, preventDefault }) => {
        announce();

        const messages = {
            403: 'Anda tidak memiliki izin untuk tindakan ini.',
            404: 'Data ini sudah tidak tersedia untuk Anda. Muat ulang halaman.',
            413: 'Berkasnya melebihi batas server. Perkecil dulu, lalu coba lagi.',
            419: 'Sesi Anda sudah berakhir. Muat ulang halaman, lalu ulangi.',
            429: 'Terlalu banyak permintaan. Tunggu sebentar, lalu ulangi.',
        };
        const isDebugPage = response.status >= 500 && document.documentElement.hasAttribute('data-debug');

        if (isDebugPage) {
            return;
        }

        preventDefault();
        toast(messages[response.status] ?? 'Perubahan belum tersimpan karena gangguan di server. Coba lagi sebentar.', 'error');
    });

    onFailure(() => {
        announce();
        toast('Tidak ada koneksi. Perubahan belum tersimpan.', 'error');
    });
});

function toast(message, type = 'success') {
    window.dispatchEvent(new CustomEvent('toast', { detail: { message, type } }));
}

Livewire.start();
