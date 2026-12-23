const MAX_IMAGE_SIDE = 2200;
const JPEG_QUALITY = 0.82;
const SMALL_ENOUGH = 700 * 1024;

/**
 * Uploads a chosen file at once and shows the progress. Photos from a phone are made smaller first,
 * which saves mobile data on site and disk space on the hosting. When the browser cannot do that,
 * the original file is uploaded.
 */
export default (property, maxBytes) => ({
    state: 'idle',
    progress: 0,
    label: 'Belum ada berkas',
    problem: '',

    get isBusy() {
        return this.state === 'preparing' || this.state === 'uploading';
    },

    async choose(event) {
        const chosen = event.target.files[0];

        if (!chosen) {
            return;
        }

        this.problem = '';
        this.progress = 0;
        this.set('preparing');

        const file = await shrink(chosen);

        if (file.size > maxBytes) {
            this.fail(`Berkas ini ${megabytes(file.size)}. Paling besar ${megabytes(maxBytes)}.`);
            event.target.value = '';

            return;
        }

        this.label = `${file.name}, ${megabytes(file.size)}`;
        this.set('uploading');
        this.$wire.$upload(
            property,
            file,
            () => this.set('done'),
            () => this.fail('Berkas gagal diunggah. Periksa koneksi, lalu pilih berkasnya lagi.'),
            (progress) => (this.progress = progress.detail.progress),
        );
    },

    fail(message) {
        this.problem = message;
        this.set('idle');
    },

    set(state) {
        this.state = state;
        this.$dispatch('file-busy', this.isBusy);
    },
});

async function shrink(file) {
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size <= SMALL_ENOUGH) {
        return file;
    }

    try {
        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_IMAGE_SIDE / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(image.width * scale);
        canvas.height = Math.round(image.height * scale);

        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(image, 0, 0, canvas.width, canvas.height);
        image.close();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY));

        if (!blob || blob.size >= file.size) {
            return file;
        }

        return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return file;
    }
}

function megabytes(bytes) {
    const value = bytes / 1024 / 1024;

    return value < 0.1 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`;
}
