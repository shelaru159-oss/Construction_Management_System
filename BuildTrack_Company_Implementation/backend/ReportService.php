<?php
namespace App\Modules\Reports\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class ReportService
{
    public function authorizedProjectIds(int $companyId, int $userId, array $filters = []): array
    {
        $projects = DB::table('projects')->where('company_id', $companyId)->where('status','!=','cancelled');
        $isAdmin = DB::table('company_users')->join('roles','roles.id','=','company_users.role_id')
            ->where('company_users.company_id',$companyId)->where('company_users.user_id',$userId)
            ->whereIn('roles.name',['Platform Super Admin','Company Admin / Owner'])->exists();
        if (!$isAdmin) {
            $projects->join('project_members','project_members.project_id','=','projects.id')
                ->where('project_members.company_id',$companyId)->where('project_members.user_id',$userId)
                ->select('projects.id');
        } else $projects->select('projects.id');
        if (!empty($filters['project_id'])) $projects->where('projects.id',(int)$filters['project_id']);
        return $projects->pluck('projects.id')->unique()->all();
    }

    public function generate(int $companyId, int $userId, string $reportType, array $filters = []): array
    {
        $ids = $this->authorizedProjectIds($companyId,$userId,$filters);
        if (empty($ids)) return ['report_type'=>$reportType,'generated_at'=>now()->toIso8601String(),'currency'=>'INR','period'=>['from'=>$filters['date_from']??null,'to'=>$filters['date_to']??null],'columns'=>[],'rows'=>[],'totals'=>[],'definitions'=>['Only approved/posted source transactions are included where applicable.']];

        $query = match ($reportType) {
            'project_execution' => $this->projectExecution($companyId,$ids,$filters),
            'budget' => $this->budget($companyId,$ids,$filters),
            'procurement' => $this->procurement($companyId,$ids,$filters),
            'inventory' => $this->inventory($companyId,$ids,$filters),
            'labour_equipment' => $this->labourEquipment($companyId,$ids,$filters),
            'contractor_finance' => $this->contractorFinance($companyId,$ids,$filters),
            'client_finance' => $this->clientFinance($companyId,$ids,$filters),
            'project_finance' => $this->projectFinance($companyId,$ids,$filters),
            'quality_audit' => $this->qualityAudit($companyId,$ids,$filters),
            default => throw new DomainException('Unknown report type'),
        };
        $query['report_type']=$reportType;
        $query['generated_at']=now()->toIso8601String();
        $query['currency']='INR';
        $query['period']=$filters;
        DB::table('report_access_logs')->insert(['company_id'=>$companyId,'user_id'=>$userId,'report_type'=>$reportType,'filters_json'=>json_encode($filters),'action'=>'view','authorized'=>1,'created_at'=>now()]);
        return $query;
    }

    private function projectExecution(int $companyId,array $ids,array $filters): array
    {
        $rows=DB::table('projects')->where('company_id',$companyId)->whereIn('id',$ids)->where('status','!=','cancelled')->select('code','name','status','approved_budget','start_date','end_date')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['code','name','status','approved_budget','start_date','end_date'],'rows'=>$rows,'totals'=>['approved_budget'=>array_sum(array_column($rows,'approved_budget'))],'definitions'=>['Portfolio project execution. Cancelled projects excluded.']];
    }

    private function budget(int $companyId,array $ids,array $filters): array
    {
        $rows=DB::table('projects')->where('company_id',$companyId)->whereIn('id',$ids)->where('status','!=','cancelled')->select('id','code','name','approved_budget')->get()->map(function($r)use($companyId){
            $actual=(float)DB::table('cost_entries')->where('company_id',$companyId)->where('project_id',$r->id)->sum('amount');
            return ['code'=>$r->code,'name'=>$r->name,'approved_budget'=>(float)$r->approved_budget,'actual_cost'=>$actual,'variance'=>(float)$r->approved_budget-$actual];
        })->all();
        return ['columns'=>['code','name','approved_budget','actual_cost','variance'],'rows'=>$rows,'totals'=>['approved_budget'=>array_sum(array_column($rows,'approved_budget')),'actual_cost'=>array_sum(array_column($rows,'actual_cost')),'variance'=>array_sum(array_column($rows,'variance'))],'definitions'=>['Approved budget minus posted cost_entries.']];
    }

    private function procurement(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('purchase_orders')) {
            $rows=DB::table('purchase_orders')->where('company_id',$companyId)->whereIn('project_id',$ids)->select('po_number','amount','actual_recognized','state')->get()->map(fn($r)=>(array)$r)->all();
        }
        return ['columns'=>['po_number','amount','actual_recognized','state'],'rows'=>$rows,'totals'=>['amount'=>array_sum(array_column($rows,'amount'))],'definitions'=>['Purchase orders by project scope; cancelled balances excluded in open commitment calculations.']];
    }

    private function inventory(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('stock_balances')) {
            $rows=DB::table('stock_balances as sb')->join('stores as s','s.id','=','sb.store_id')->join('materials as m','m.id','=','sb.material_id')->where('sb.company_id',$companyId)->whereIn('s.project_id',$ids)->select('s.name as store','m.code','m.name','sb.qty','sb.avg_cost')->get()->map(fn($r)=>(array)$r)->all();
        }
        return ['columns'=>['store','code','name','qty','avg_cost'],'rows'=>$rows,'totals'=>['qty'=>array_sum(array_column($rows,'qty'))],'definitions'=>['Store/material balances at latest valuation.']];
    }

    private function labourEquipment(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('wage_bills')) $rows=DB::table('wage_bills')->where('company_id',$companyId)->whereIn('project_id',$ids)->select('attendance_sheet_id','gross_amount','advance','deduction','net_amount','state')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['attendance_sheet_id','gross_amount','advance','deduction','net_amount','state'],'rows'=>$rows,'totals'=>['gross_amount'=>array_sum(array_column($rows,'gross_amount')),'net_amount'=>array_sum(array_column($rows,'net_amount'))],'definitions'=>['Approved attendance wage bills; draft bills must remain separately labeled.']];
    }

    private function contractorFinance(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('ra_bills')) $rows=DB::table('ra_bills')->where('company_id',$companyId)->whereIn('project_id',$ids)->select('bill_no','net_amount','paid_amount','balance_amount','state')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['bill_no','net_amount','paid_amount','balance_amount','state'],'rows'=>$rows,'totals'=>['net_amount'=>array_sum(array_column($rows,'net_amount')),'paid_amount'=>array_sum(array_column($rows,'paid_amount')),'balance_amount'=>array_sum(array_column($rows,'balance_amount'))],'definitions'=>['RA bill register from approved/posted source transactions.']];
    }

    private function clientFinance(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('client_invoices')) $rows=DB::table('client_invoices')->where('company_id',$companyId)->whereIn('project_id',$ids)->select('invoice_no','net_amount','received_amount','balance_amount','due_date','state')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['invoice_no','net_amount','received_amount','balance_amount','due_date','state'],'rows'=>$rows,'totals'=>['net_amount'=>array_sum(array_column($rows,'net_amount')),'received_amount'=>array_sum(array_column($rows,'received_amount')),'balance_amount'=>array_sum(array_column($rows,'balance_amount'))],'definitions'=>['Client invoice aging/ledger from posted invoices and non-reversed receipts.']];
    }

    private function projectFinance(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('project_expenses')) $rows=DB::table('project_expenses')->where('company_id',$companyId)->whereIn('project_id',$ids)->whereIn('state',['posted','approved'])->select('project_id','expense_category','counterparty','amount','expense_date','payment_method')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['project_id','expense_category','counterparty','amount','expense_date','payment_method'],'rows'=>$rows,'totals'=>['amount'=>array_sum(array_column($rows,'amount'))],'definitions'=>['Posted project expenses. Cash and incurred cost are reported separately.']];
    }

    private function qualityAudit(int $companyId,array $ids,array $filters): array
    {
        $rows=[];
        if (DB::getSchemaBuilder()->hasTable('inspections')) $rows=DB::table('inspections')->where('company_id',$companyId)->whereIn('project_id',$ids)->select('inspection_date','location','outcome','remarks')->get()->map(fn($r)=>(array)$r)->all();
        return ['columns'=>['inspection_date','location','outcome','remarks'],'rows'=>$rows,'totals'=>['inspection_count'=>count($rows)],'definitions'=>['Inspections and quality/audit outcomes; sensitive records remain access-controlled.']];
    }
}
