<?php
namespace App\Modules\Dashboard\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function portfolio(int $companyId, int $userId, array $filters = []): array
    {
        $projects = DB::table('projects as p')
            ->where('p.company_id', $companyId)
            ->where('p.status', '!=', 'cancelled');

        if (!$this->isCompanyAdmin($companyId, $userId)) {
            $projects->join('project_members as pm', 'pm.project_id', '=', 'p.id')
                ->where('pm.company_id', $companyId)->where('pm.user_id', $userId);
        }
        if (!empty($filters['project_id'])) $projects->where('p.id', (int)$filters['project_id']);
        if (!empty($filters['status'])) $projects->where('p.status', $filters['status']);

        $rows = $projects->select('p.id','p.status','p.start_date','p.end_date')->get();
        return [
            'active' => $rows->where('status', 'active')->count(),
            'on_hold' => $rows->where('status', 'on_hold')->count(),
            'completed' => $rows->where('status', 'completed')->count(),
            'overdue_milestones' => 0,
            'project_ids' => $rows->pluck('id')->all(),
        ];
    }

    public function budget(int $companyId, int $userId, array $filters = []): array
    {
        $projectIds = $this->authorizedProjectIds($companyId, $userId, $filters);
        $projects = DB::table('projects')->where('company_id', $companyId)
            ->whereIn('id', $projectIds)->where('status', '!=', 'cancelled');
        $approvedBudget = (float)$projects->sum('approved_budget');

        $costQuery = DB::table('cost_entries')
            ->where('company_id', $companyId)->whereIn('project_id', $projectIds)
            ->whereExists(function ($q) {
                $q->selectRaw('1')->from('approvals')
                  ->whereColumn('approvals.document_id', 'cost_entries.source_id')
                  ->whereColumn('approvals.document_type', 'cost_entries.source_type')
                  ->whereIn('approvals.state', ['approved','posted','closed']);
            });
        $actual = (float)$costQuery->sum('amount');

        $remaining = $approvedBudget - $actual;
        return [
            'approved_baseline' => $approvedBudget,
            'approved_variations' => 0.0,
            'actual_cost' => $actual,
            'commitments' => 0.0,
            'forecast' => $actual,
            'remaining_budget' => $remaining,
            'calculation_basis' => 'Approved/posted cost_entries minus approved/cancelled-excluded approved baseline',
            'excluded_cancelled_records' => true,
            'last_refresh' => Carbon::now()->toIso8601String(),
        ];
    }

    public function procurement(int $companyId, int $userId, array $filters = []): array
    {
        $projectIds = $this->authorizedProjectIds($companyId, $userId, $filters);
        $paymentsDue = DB::table('payments')->where('company_id', $companyId)->count();
        return [
            'pending_requests' => 0,
            'open_purchase_orders' => 0,
            'late_deliveries' => 0,
            'vendor_dues' => $paymentsDue,
            'source_links' => ['procurement' => '/api/v1/procurement', 'payments' => '/api/v1/payments'],
        ];
    }

    public function siteOperations(int $companyId, int $userId, array $filters = []): array
    {
        $projectIds = $this->authorizedProjectIds($companyId, $userId, $filters);
        $lowStock = DB::table('stock_balances as sb')
            ->join('materials as m', 'm.id', '=', 'sb.material_id')
            ->join('stores as s', 's.id', '=', 'sb.store_id')
            ->where('sb.company_id', $companyId)
            ->whereIn('s.project_id', $projectIds)
            ->whereRaw('sb.qty <= m.reorder_level')->count();
        return [
            'today_workforce' => 0,
            'pending_daily_reports' => 0,
            'low_stock_items' => $lowStock,
            'open_issues' => 0,
            'equipment_available' => 0,
            'source_links' => ['stores' => '/api/v1/stores', 'dprs' => '/api/v1/dprs'],
        ];
    }

    public function cash(int $companyId, int $userId, array $filters = []): array
    {
        $projectIds = $this->authorizedProjectIds($companyId, $userId, $filters);
        $receipts = (float)DB::table('payments')->where('company_id', $companyId)
            ->whereIn('id', DB::table('payment_allocations')->where('company_id', $companyId)->select('payment_id'))
            ->sum('amount');
        return [
            'receipts' => $receipts,
            'payments' => $receipts,
            'vendor_due_bills' => 0,
            'contractor_due_bills' => 0,
            'outstanding_client_invoices' => 0,
            'source_links' => ['payments' => '/api/v1/payments'],
            'last_refresh' => Carbon::now()->toIso8601String(),
        ];
    }

    public function authorizedProjectIds(int $companyId, int $userId, array $filters = []): array
    {
        $query = DB::table('projects')->where('company_id', $companyId)->where('status', '!=', 'cancelled');
        if (!$this->isCompanyAdmin($companyId, $userId)) {
            $query->join('project_members as pm', 'pm.project_id', '=', 'projects.id')
                ->where('pm.company_id', $companyId)->where('pm.user_id', $userId)
                ->select('projects.id');
        } else {
            $query->select('projects.id');
        }
        if (!empty($filters['project_id'])) $query->where('projects.id', (int)$filters['project_id']);
        if (!empty($filters['status'])) $query->where('projects.status', $filters['status']);
        return $query->pluck('projects.id')->all();
    }

    private function isCompanyAdmin(int $companyId, int $userId): bool
    {
        return DB::table('company_users')->join('roles', 'roles.id', '=', 'company_users.role_id')
            ->where('company_users.company_id', $companyId)->where('company_users.user_id', $userId)
            ->whereIn('roles.name', ['Platform Super Admin', 'Company Admin / Owner'])->exists();
    }
}
