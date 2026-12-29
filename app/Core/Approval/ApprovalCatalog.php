<?php

namespace App\Core\Approval;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Core\Approval\Models\ApprovalStep;
use App\Core\ModuleRegistry\ModuleRegistry;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Every kind of document that needs approval, with the roles that approve it in order.
 */
final class ApprovalCatalog
{
    /** @var array<string, ApprovalType>|null */
    private ?array $types = null;

    /** @var array<string, string> module by approval type */
    private array $owners = [];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return array<string, ApprovalType>
     */
    public function all(): array
    {
        if ($this->types !== null) {
            return $this->types;
        }

        $this->types = [];

        foreach ($this->coreTypes() as $type) {
            $this->types[$type->key] = $type;
        }

        foreach ($this->modules->all() as $key => $module) {
            foreach ($module->approvalTypes() as $type) {
                $this->types[$type->key] = $type;
                $this->owners[$type->key] = $key;
            }
        }

        return $this->types;
    }

    /**
     * The module that this type belongs to, or null when it belongs to Core.
     */
    public function moduleOf(ApprovalType $type): ?string
    {
        return $this->owners[$type->key] ?? null;
    }

    public function get(string $key): ApprovalType
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Approval type [{$key}] is not defined.");
    }

    /**
     * The roles that approve this type, in order.
     *
     * @return Collection<int, Role>
     */
    public function steps(ApprovalType $type): Collection
    {
        $chosen = ApprovalStep::query()->where('document_type', $type->key)->with('role')->orderBy('position')->get();

        return $chosen->isNotEmpty()
            ? $chosen->toBase()->map(fn (ApprovalStep $step): Role => $step->role)
            : collect($type->defaultSteps)->map(fn (DefaultRole $role): Role => Role::fromDefault($role));
    }

    /**
     * @return list<ApprovalType>
     */
    private function coreTypes(): array
    {
        return [
            new ApprovalType('project-document', 'Dokumen proyek', 'documents.approve', [DefaultRole::ProjectManager]),
        ];
    }
}
