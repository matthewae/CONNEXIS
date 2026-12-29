<?php

namespace App\Core\Approval;

use App\Core\Access\DefaultRole;

/**
 * A kind of document that needs approval. The company chooses the roles; the defaults apply until then.
 */
final readonly class ApprovalType
{
    /**
     * @param  string  $permission  every approver must hold it, for example "documents.approve"
     * @param  non-empty-list<DefaultRole>  $defaultSteps
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $permission,
        public array $defaultSteps,
    ) {}
}
