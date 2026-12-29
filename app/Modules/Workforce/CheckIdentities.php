<?php

namespace App\Modules\Workforce;

use App\Core\Notifications\UserNotice;
use App\Core\System\NightlyCheck;
use App\Modules\Workforce\Models\WorkerIdentity;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Warns when identity numbers cannot be opened any more, while the old key may still be at hand. This
 * happens when the application moves to another server with a new APP_KEY.
 */
final class CheckIdentities implements NightlyCheck
{
    public function run(): ?UserNotice
    {
        try {
            WorkerIdentity::query()->whereNotNull('identity_number')->orderBy('id')->first()?->decrypted();

            return null;
        } catch (DecryptException) {
            return new UserNotice(
                'NIK dan KTP pekerja tidak bisa dibuka',
                'APP_KEY di server berbeda dari saat data itu disimpan. Kembalikan APP_KEY yang lama di berkas .env. Jangan mengisi ulang NIK sebelum itu dicoba.',
                '/',
            );
        }
    }
}
