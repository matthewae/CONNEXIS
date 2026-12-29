<?php

namespace App\Modules\Workforce\Actions;

use App\Core\Audit\AuditTrail;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Workforce\Models\Worker;
use App\Modules\Workforce\Models\WorkerIdentity;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes identity numbers. The history tells who did so, but never the number itself.
 */
final class WorkerIdentities
{
    public function __construct(
        private readonly WorkerAccess $access,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * Whoever registers workers may fill in what is still empty. Replacing it takes the permission to read it.
     */
    public function save(User $actor, Worker $worker, ?string $number, ?string $address): void
    {
        $this->access->ensure($actor, WorkerAccess::MANAGE, $worker);

        DB::transaction(function () use ($actor, $worker, $number, $address): void {
            Worker::query()->whereKey($worker->id)->lockForUpdate()->firstOrFail();
            $identity = WorkerIdentity::query()->whereBelongsTo($worker)->first() ?? new WorkerIdentity(['worker_id' => $worker->id]);

            if ($identity->exists && ! $this->access->allows($actor, WorkerAccess::SEE_PERSONAL_DATA, $worker)) {
                throw new AuthorizationException;
            }

            if ($number !== null) {
                $this->ensureUnused($worker, $number);
            }

            $identity->fill([
                'identity_number' => $number,
                'identity_hash' => $number === null ? null : WorkerIdentity::hashOf($number),
                'address' => $address,
            ]);

            try {
                $identity->save();
            } catch (UniqueConstraintViolationException) {
                throw new BusinessRuleViolation('NIK ini baru saja didaftarkan untuk pekerja lain.');
            }

            $this->record($identity->wasRecentlyCreated ? 'created' : 'updated', $worker);
        });
    }

    /**
     * @return array{number: ?string, address: ?string}
     */
    public function reveal(User $actor, Worker $worker): array
    {
        $this->access->ensure($actor, WorkerAccess::SEE_PERSONAL_DATA, $worker);
        $identity = WorkerIdentity::query()->whereBelongsTo($worker)->first();

        try {
            $values = $identity?->decrypted() ?? ['number' => null, 'address' => null];
        } catch (DecryptException $exception) {
            report($exception);

            throw new BusinessRuleViolation('NIK tidak bisa dibuka karena APP_KEY di server berbeda dari saat NIK disimpan. Hubungi administrator server.');
        }

        $this->record('opened', $worker);

        return $values;
    }

    private function ensureUnused(Worker $worker, string $number): void
    {
        $owner = WorkerIdentity::query()
            ->where('identity_hash', WorkerIdentity::hashOf($number))
            ->whereNot('worker_id', $worker->id)
            ->with('worker')
            ->first();

        if ($owner !== null) {
            throw new BusinessRuleViolation("NIK ini sudah terdaftar atas nama {$owner->worker->auditLabel()}. Pakai data pekerja itu, jangan daftarkan dua kali.");
        }
    }

    private function record(string $action, Worker $worker): void
    {
        $this->audit->record($action, 'worker_identity', $worker->id, $worker->auditLabel(), visibleWith: WorkerAccess::SEE_PERSONAL_DATA);
    }
}
