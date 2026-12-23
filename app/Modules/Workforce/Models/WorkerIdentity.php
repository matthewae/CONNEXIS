<?php

namespace App\Modules\Workforce\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The national identity number and home address of a worker. Both are encrypted, and the hash finds a
 * number that is registered twice without revealing it.
 *
 * @property int $id
 * @property int $worker_id
 * @property ?string $identity_number
 * @property ?string $identity_hash
 * @property ?string $address
 * @property-read Worker $worker
 */
#[Fillable(['worker_id', 'identity_number', 'identity_hash', 'address'])]
#[Hidden(['identity_number', 'identity_hash', 'address'])]
class WorkerIdentity extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'identity_number' => 'encrypted',
            'address' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    /**
     * Record who asks before showing these, see WorkerIdentities::reveal().
     *
     * @return array{number: ?string, address: ?string}
     *
     * @throws DecryptException when APP_KEY differs from the key with which they were stored
     */
    public function decrypted(): array
    {
        return ['number' => $this->identity_number, 'address' => $this->address];
    }

    /**
     * The hash depends on the key of the application, because an identity number alone can be guessed.
     */
    public static function hashOf(string $number): string
    {
        return hash_hmac('sha256', "nik:{$number}", (string) config('app.key'));
    }
}
