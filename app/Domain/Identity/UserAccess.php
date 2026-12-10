<?php

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserAccess
{
    public function snapshot(User $user): array
    {
        $user->unsetRelation('roles')->unsetRelation('permissions')->unsetRelation('organizations');

        return [
            'name' => $user->name, 'email' => $user->email,
            'entra_tenant_id' => $user->entra_tenant_id, 'entra_object_id' => $user->entra_object_id,
            'mfa_required' => $user->requiresMfa(),
            'status' => $user->status, 'require_mfa' => (bool) $user->require_mfa,
            'roles' => $user->roles()->orderBy('id')->pluck('name')->all(),
            'permissions' => $user->permissions()->orderBy('id')->pluck('name')->all(),
            'effective_permissions' => $user->getAllPermissions()->pluck('name')->sort()->values()->all(),
            'memberships' => DB::table('user_organization_memberships')->where('user_id', $user->id)->orderBy('organization_id')->get(['organization_id', 'department_id', 'team_id', 'scope', 'branch_id', 'position_id', 'manager_id', 'approval_manager_id'])->map(fn ($row) => (array) $row)->all(),
        ];
    }

    /**
     * Compare a stored snapshot with the user's current access. A JSON column
     * returns object keys in the database's own order, so the comparison has to
     * be canonical rather than positional.
     */
    public function unchanged(User $user, array $snapshot): bool
    {
        return $this->canonical($this->snapshot($user)) === $this->canonical($snapshot);
    }

    private function canonical(array $snapshot): string
    {
        $sort = function (array $value) use (&$sort): array {
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = array_is_list($item)
                        ? array_map(fn ($entry) => is_array($entry) ? $sort($entry) : $entry, $item)
                        : $sort($item);
                }
            }
            ksort($value);

            return $value;
        };

        return json_encode($sort($snapshot));
    }

    public function guardAdministrator(User $user, string $status, array $roles): void
    {
        if ($user->hasRole('Administrator') && ($status !== 'active' || ! in_array('Administrator', $roles, true))) {
            // Lock all current administrators in ID order to serialize removals.
            $admins = User::role('Administrator')->where('status', 'active')->orderBy('id')->lockForUpdate()->get();
            if ($admins->where('id', '!=', $user->id)->isEmpty()) {
                throw ValidationException::withMessages(['roles' => 'The last active administrator cannot lose access.']);
            }
        }
        if ($user->id === auth()->id() && ($status !== 'active' || ! in_array('Administrator', $roles, true))) {
            throw ValidationException::withMessages(['roles' => 'Use another administrator to change your own administrator access.']);
        }
    }
}
