<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Project managers were always meant to write requests, but installations from before this module
     * already received the permission without them. New installations get it from the module itself.
     */
    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'procurement.requests.manage')->value('id');
        $roleId = DB::table('roles')->where('name', 'project-manager')->value('id');

        if ($permissionId !== null && $roleId !== null) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The permission may have been chosen by an administrator, so it stays.
    }
};
