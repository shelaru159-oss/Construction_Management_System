<?php
namespace App\Modules\AccessControl\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class PermissionService
{
    public function hasPermission(int $companyId, int $userId, int $projectId, string $module, string $action): bool
    {
        $projectMembership = DB::table('project_members')
            ->where('company_id', $companyId)
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->exists();

        if (!$projectMembership) {
            $companyAdmin = DB::table('company_users')
                ->join('roles', 'roles.id', '=', 'company_users.role_id')
                ->where('company_users.company_id', $companyId)
                ->where('company_users.user_id', $userId)
                ->whereIn('roles.name', ['Platform Super Admin', 'Company Admin / Owner'])
                ->exists();
            if (!$companyAdmin) return false;
        }

        return DB::table('company_users')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'company_users.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('company_users.company_id', $companyId)
            ->where('company_users.user_id', $userId)
            ->where('permissions.module', $module)
            ->where('permissions.action', $action)
            ->exists();
    }

    public function assertPermission(int $companyId, int $userId, int $projectId, string $module, string $action): void
    {
        if (!$this->hasPermission($companyId, $userId, $projectId, $module, $action)) {
            throw new DomainException('Forbidden');
        }
    }

    public function canActOnProject(int $companyId, int $userId, int $projectId): bool
    {
        return DB::table('project_members')
            ->where('company_id', $companyId)
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->exists()
            || DB::table('company_users')
                ->join('roles', 'roles.id', '=', 'company_users.role_id')
                ->where('company_users.company_id', $companyId)
                ->where('company_users.user_id', $userId)
                ->whereIn('roles.name', ['Platform Super Admin', 'Company Admin / Owner'])
                ->exists();
    }
}
