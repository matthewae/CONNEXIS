<?php

namespace App\Modules\Procurement\Contracts;

use App\Core\Projects\Models\Project;

/**
 * Lets other modules deliver what a project requested. What they plan and deliver counts together
 * with purchases, so that nothing is bought and rented at the same time.
 *
 * Call the changing methods inside the transaction of the document and after its permission check.
 */
interface RequestFulfilment
{
    /**
     * Requested items that are counted one by one, as far as they are still open.
     *
     * @param  ?FulfilsRequests  $except  a document that is being edited, whose own plans stay available
     * @return list<RequestedUnits>
     */
    public function open(Project $project, ?FulfilsRequests $except = null): array;

    /**
     * Reserve requested items for a document that will deliver them. It replaces the earlier plans of
     * the document, and an empty list withdraws them.
     *
     * @param  array<int, int>  $counts  per requested item
     */
    public function plan(FulfilsRequests $document, Project $project, array $counts): void;

    /**
     * The document has delivered this much more. A negative count takes a delivery back.
     *
     * @param  array<int, int>  $counts  per requested item
     */
    public function deliver(FulfilsRequests $document, Project $project, array $counts): void;

    /**
     * Nothing more will come, so the rest may be ordered elsewhere.
     */
    public function settle(FulfilsRequests $document): void;
}
