<?php

namespace App\Core\Approval;

use App\Core\Access\AccessControl;
use App\Core\Access\DefaultRole;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\ModuleRegistry\ModuleActivation;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Decides who may approve.
 *
 * An approver holds the role of the step, for the company or in this project, and may read the
 * document. A super administrator may take any step. Nobody ever approves their own submission.
 *
 * While a module is switched off its pages are closed, so its requests wait until it returns.
 */
final class ApprovalAuthority
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ApprovalCatalog $catalog,
        private readonly ModuleActivation $modules,
    ) {}

    /**
     * Whether the project still uses the module of this request.
     */
    public function isOpen(ApprovalRequest $request): bool
    {
        $module = $this->catalog->moduleOf($this->catalog->get($request->document_type));

        return $module === null || $this->modules->isActive($module, $request->project);
    }

    public function canDecide(User $user, ApprovalRequest $request): bool
    {
        return $request->status === ApprovalStatus::Pending
            && $request->submitted_by !== $user->id
            && ($user->isSuperAdministrator() || $this->holdsRole($user, (int) $request->current_role_id, $request->project))
            && $this->mayReview($user, $request);
    }

    /**
     * People who can take a step. Super administrators are listed only when nobody else can.
     *
     * @return Collection<int, User>
     */
    public function approversFor(Model&Approvable $subject, int $roleId, User $submitter): Collection
    {
        $project = $subject->loadMissing('project')->project;
        $permission = $this->catalog->get($subject->approvalType())->permission;
        $eligible = fn (User $user): bool => $this->access->allows($user, $permission, $project) && $subject->canBeOpenedBy($user);

        $candidates = User::query()->where('is_active', true)->whereKeyNot($submitter->id);
        $holders = $this->whereHoldsRole($candidates->clone(), $roleId, $project)->get()->filter($eligible);

        return $holders->isNotEmpty() ? $holders->values() : $candidates
            ->whereHas('roles', fn (Builder $query) => $query->where('name', DefaultRole::SuperAdministrator->value))
            ->get();
    }

    /**
     * Requests that wait for a decision by this user, oldest first.
     *
     * @return Collection<int, ApprovalRequest>
     */
    public function waitingFor(User $user): Collection
    {
        return ApprovalRequest::query()
            ->where('status', ApprovalStatus::Pending)
            ->where('submitted_by', '!=', $user->id)
            ->when(! $user->isSuperAdministrator(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereIn('current_role_id', $user->roles->modelKeys())
                ->orWhereExists(fn ($query) => $query->from('project_members')
                    ->whereColumn('project_members.project_id', 'approval_requests.project_id')
                    ->whereColumn('project_members.role_id', 'approval_requests.current_role_id')
                    ->where('project_members.user_id', $user->id))))
            ->with('approvable.project', 'project', 'submitter')
            ->oldest('id')
            ->get()
            ->filter(fn (ApprovalRequest $request): bool => $this->mayReview($user, $request))
            ->values();
    }

    private function mayReview(User $user, ApprovalRequest $request): bool
    {
        return $this->isOpen($request)
            && $this->access->allows($user, $this->catalog->get($request->document_type)->permission, $request->project)
            && $request->approvable->canBeOpenedBy($user);
    }

    private function holdsRole(User $user, int $roleId, Project $project): bool
    {
        return $this->whereHoldsRole(User::query()->whereKey($user->id), $roleId, $project)->exists();
    }

    /**
     * @param  Builder<User>  $users
     * @return Builder<User>
     */
    private function whereHoldsRole(Builder $users, int $roleId, Project $project): Builder
    {
        return $users->where(fn (Builder $query) => $query
            ->whereHas('roles', fn (Builder $query) => $query->whereKey($roleId))
            ->orWhereHas('projectMemberships', fn (Builder $query) => $query->where('project_id', $project->id)->where('role_id', $roleId)));
    }
}
