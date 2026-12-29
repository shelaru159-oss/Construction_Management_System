<?php
namespace App\Http\Middleware;

use App\Modules\AccessControl\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ForbiddenHttpException;

class RbacProjectMiddleware
{
    public function __construct(private PermissionService $permissions) {}

    public function handle(Request $request, Closure $next, string $module, string $action)
    {
        $user = $request->user();
        $companyId = (int)($request->attributes->get('company_id') ?? $request->header('X-Company-ID'));
        $projectId = (int)($request->route('project')?->id ?? $request->route('project') ?? $request->header('X-Project-ID'));

        if (!$user || !$companyId || !$projectId) throw new ForbiddenHttpException();
        if (!$this->permissions->canActOnProject($companyId, (int)$user->id, $projectId)) {
            throw new ForbiddenHttpException();
        }

        try {
            $this->permissions->assertPermission($companyId, (int)$user->id, $projectId, $module, $action);
        } catch (\DomainException) {
            throw new ForbiddenHttpException();
        }

        return $next($request);
    }
}
