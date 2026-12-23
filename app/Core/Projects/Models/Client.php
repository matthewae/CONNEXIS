<?php

namespace App\Core\Projects\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Projects\ClientType;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The project owner. Clients are records only and never receive an account.
 *
 * @property int $id
 * @property string $name
 * @property ClientType $type
 * @property ?string $contact_name
 * @property ?string $phone
 * @property ?string $email
 * @property ?string $address
 */
#[Fillable(['name', 'type', 'contact_name', 'phone', 'email', 'address'])]
#[UseFactory(ClientFactory::class)]
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ClientType::class,
        ];
    }

    /**
     * @return HasMany<Project, $this>
     */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    public function auditVisibleWith(): string
    {
        return 'clients.view';
    }
}
