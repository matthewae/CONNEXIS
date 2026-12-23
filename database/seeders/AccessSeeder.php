<?php

namespace Database\Seeders;

use App\Core\Access\Actions\SynchronizeAccess;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    /**
     * Create the default roles and every permission.
     */
    public function run(SynchronizeAccess $synchronize): void
    {
        $synchronize->handle();
    }
}
