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

        foreach ([$this->coreTypes(), ...array_map(fn ($module): array => $module->approvalTypes(), array_values($this->modules->all()))] as $types) {
            foreach ($types as $type) {
                $this->types[$type->key] = $type;
            }
        }

        return $this->types;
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
