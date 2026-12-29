<?php
namespace App\Http\Controllers;

use App\Modules\Dashboard\Services\DashboardService;
use Illuminate\Http\Request;

class DashboardController
{
    public function __construct(private DashboardService $dashboard) {}

    public function portfolio(Request $request)
    {
        $companyId = (int)$request->header('X-Company-ID');
        $userId = (int)$request->user()->id;
        return response()->json($this->dashboard->portfolio($companyId, $userId, $request->only(['project_id','status','date_from','date_to'])));
    }

    public function project(Request $request, int $project)
    {
        $companyId = (int)$request->header('X-Company-ID');
        $userId = (int)$request->user()->id;
        $filters = array_merge($request->only(['status','date_from','date_to']), ['project_id' => $project]);
        return response()->json([
            'portfolio' => $this->dashboard->portfolio($companyId, $userId, $filters),
            'budget' => $this->dashboard->budget($companyId, $userId, $filters),
            'procurement' => $this->dashboard->procurement($companyId, $userId, $filters),
            'site_operations' => $this->dashboard->siteOperations($companyId, $userId, $filters),
            'cash' => $this->dashboard->cash($companyId, $userId, $filters),
        ]);
    }

    public function company(Request $request)
    {
        $companyId = (int)$request->header('X-Company-ID');
        $userId = (int)$request->user()->id;
        $filters = $request->only(['project_id','status','date_from','date_to']);
        return response()->json([
            'portfolio' => $this->dashboard->portfolio($companyId, $userId, $filters),
            'budget' => $this->dashboard->budget($companyId, $userId, $filters),
            'procurement' => $this->dashboard->procurement($companyId, $userId, $filters),
            'site_operations' => $this->dashboard->siteOperations($companyId, $userId, $filters),
            'cash' => $this->dashboard->cash($companyId, $userId, $filters),
        ]);
    }
}
