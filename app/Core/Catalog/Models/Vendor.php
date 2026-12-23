<?php

namespace App\Core\Catalog\Models;

use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\VendorType;
use Database\Factories\VendorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A shop, rental company, or carrier. Vendors are records only and never receive an account.
 *
 * @property int $id
 * @property string $name
 * @property VendorType $type
 * @property ?string $contact_name
 * @property ?string $phone
 * @property ?string $email
 * @property ?string $address
 * @property ?string $tax_number
 * @property ?string $notes
 * @property bool $is_active
 */
#[Fillable(['name', 'type', 'contact_name', 'phone', 'email', 'address', 'tax_number', 'notes', 'is_active'])]
#[UseFactory(VendorFactory::class)]
class Vendor extends Model
{
    /** @use HasFactory<VendorFactory> */
    use HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => VendorType::class,
            'is_active' => 'boolean',
        ];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
