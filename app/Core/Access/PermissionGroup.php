<?php

namespace App\Core\Access;

/**
 * Permissions for one area of the application, with the roles that receive them on first installation.
 *
 * An ability left as null does not exist for the area. The super administrator always receives everything.
 */
final readonly class PermissionGroup
{
    /** @var array<string, list<DefaultRole>> */
    private array $grants;

    /**
     * @param  list<DefaultRole>|null  $view
     * @param  list<DefaultRole>|null  $manage
     * @param  list<DefaultRole>|null  $approve
     * @param  list<DefaultRole>|null  $export
     */
    public function __construct(
        public string $key,
        public string $label,
        ?array $view = null,
        ?array $manage = null,
        ?array $approve = null,
        ?array $export = null,
    ) {
        $this->grants = array_filter([
            Ability::View->value => $view,
            Ability::Manage->value => $manage,
            Ability::Approve->value => $approve,
            Ability::Export->value => $export,
        ], fn (?array $roles): bool => $roles !== null);
    }

    public function has(Ability $ability): bool
    {
        return isset($this->grants[$ability->value]);
    }

    public function permission(Ability $ability): string
    {
        return "{$this->key}.{$ability->value}";
    }

    /**
     * @return array<string, list<DefaultRole>>
     */
    public function defaultGrants(): array
    {
        $grants = [];

        foreach ($this->grants as $ability => $roles) {
            $grants["{$this->key}.{$ability}"] = $roles;
        }

        return $grants;
    }
}
