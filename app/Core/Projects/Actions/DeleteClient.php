<?php

namespace App\Core\Projects\Actions;

use App\Core\Projects\Models\Client;
use App\Core\Support\BusinessRuleViolation;

final class DeleteClient
{
    public function handle(Client $client): void
    {
        if ($client->projects()->exists()) {
            throw new BusinessRuleViolation('Pemberi kerja ini masih dipakai oleh proyek, jadi tidak bisa dihapus.');
        }

        $client->delete();
    }
}
