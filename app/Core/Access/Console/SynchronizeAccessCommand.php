<?php

namespace App\Core\Access\Console;

use App\Core\Access\Actions\SynchronizeAccess;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('connexis:sync')]
#[Description('Tambahkan peran dan izin baru setelah pembaruan aplikasi')]
class SynchronizeAccessCommand extends Command
{
    public function handle(SynchronizeAccess $synchronize): int
    {
        $synchronize->handle();

        $this->components->info('Peran dan izin sudah sesuai dengan versi ini.');

        return self::SUCCESS;
    }
}
