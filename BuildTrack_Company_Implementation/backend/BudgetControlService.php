<?php
namespace App\Modules\BudgetControl\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class BudgetControlService
{
    public function createEstimate(int $companyId, int $projectId, int $actorId, string $type, string $name, int $roundingScale = 2): int
    {
        if (!in_array($type, ['internal','contract'], true)) throw new DomainException('Invalid estimate type');
        $version = (int)DB::table('estimate_versions')->where('company_id',$companyId)->where('project_id',$projectId)->where('type',$type)->max('version_no') + 1;
        DB::table('estimate_versions')->where('project_id',$projectId)->where('type',$type)->update(['is_current'=>0]);
        return (int)DB::table('estimate_versions')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'version_no'=>$version,'type'=>$type,'name'=>$name,
            'state'=>'draft','rounding_scale'=>$roundingScale,'is_current'=>0,'created_by'=>$actorId,'created_at'=>now(),
        ]);
    }

    public function addBoqLine(int $companyId, int $estimateVersionId, array $data): int
    {
        $version=DB::table('estimate_versions')->where('company_id',$companyId)->where('id',$estimateVersionId)->first();
        if (!$version || $version->state!=='draft') throw new DomainException('BOQ can only be changed while estimate is draft');
        $quantity=(float)($data['quantity']??0); $rate=(float)($data['unit_rate']??0);
        $scale=(int)$version->rounding_scale;
        $amount=round($quantity*$rate,$scale);
        return (int)DB::table('boq_lines')->insertGetId([
            'company_id'=>$companyId,'estimate_version_id'=>$estimateVersionId,'section'=>$data['section']??null,
            'item_code'=>$data['item_code'],'description'=>$data['description'],'unit'=>$data['unit'],
            'quantity'=>$quantity,'unit_rate'=>$rate,'amount'=>$amount,'cost_code_id'=>$data['cost_code_id']??null,
            'work_package_id'=>$data['work_package_id']??null,'tax_code_id'=>$data['tax_code_id']??null,
            'material_component'=>(float)($data['material_component']??0),'labour_component'=>(float)($data['labour_component']??0),
            'equipment_component'=>(float)($data['equipment_component']??0),'overhead_component'=>(float)($data['overhead_component']??0),
        ]);
    }

    public function approveEstimate(int $companyId,int $estimateVersionId,int $approverId): void
    {
        DB::transaction(function () use ($companyId,$estimateVersionId,$approverId) {
            $version=DB::table('estimate_versions')->where('company_id',$companyId)->where('id',$estimateVersionId)->lockForUpdate()->first();
            if (!$version || $version->state!=='draft') throw new DomainException('Estimate is not in draft state');
            if (!DB::table('boq_lines')->where('estimate_version_id',$estimateVersionId)->exists()) throw new DomainException('Estimate must contain at least one BOQ line');
            DB::table('estimate_versions')->where('company_id',$companyId)->where('project_id',$version->project_id)->where('type',$version->type)->update(['is_current'=>0]);
            DB::table('estimate_versions')->where('id',$estimateVersionId)->update(['state'=>'approved','approved_by'=>$approverId,'approved_at'=>now(),'is_current'=>1]);
        });
    }

    public function reviseEstimate(int $companyId,int $projectId,int $oldVersionId,int $actorId,string $name,string $reason): int
    {
        if (trim($reason)==='') throw new DomainException('Revision reason is required');
        $old=DB::table('estimate_versions')->where('company_id',$companyId)->where('id',$oldVersionId)->first();
        if (!$old) throw new DomainException('Original estimate not found');
        $newId=$this->createEstimate($companyId,$projectId,$actorId,$old->type,$name,(int)$old->rounding_scale);
        DB::table('estimate_versions')->where('id',$newId)->update(['state'=>'revised','change_reason'=>$reason??null]);
        $lines=DB::table('boq_lines')->where('estimate_version_id',$oldVersionId)->get();
        foreach ($lines as $line) {
            DB::table('boq_lines')->insert([
                'company_id'=>$companyId,'estimate_version_id'=>$newId,'section'=>$line->section,'item_code'=>$line->item_code,
                'description'=>$line->description,'unit'=>$line->unit,'quantity'=>$line->quantity,'unit_rate'=>$line->unit_rate,
                'amount'=>$line->amount,'cost_code_id'=>$line->cost_code_id,'work_package_id'=>$line->work_package_id,
                'tax_code_id'=>$line->tax_code_id,'material_component'=>$line->material_component,'labour_component'=>$line->labour_component,
                'equipment_component'=>$line->equipment_component,'overhead_component'=>$line->overhead_component,
            ]);
        }
        return $newId;
    }

    public function setBudgetAllocation(int $companyId,int $projectId,?int $costCodeId,?int $workPackageId,float $original,float $estimatedRemaining=0): int
    {
        if ($original<0 || $estimatedRemaining<0) throw new DomainException('Budget values cannot be negative');
        $existing=DB::table('budget_allocations')->where('company_id',$companyId)->where('project_id',$projectId)
            ->where(function($q) use($costCodeId){if($costCodeId===null)$q->whereNull('cost_code_id');else$q->where('cost_code_id',$costCodeId);})
            ->where(function($q) use($workPackageId){if($workPackageId===null)$q->whereNull('work_package_id');else$q->where('work_package_id',$workPackageId);})
            ->first();
        $values=['company_id'=>$companyId,'project_id'=>$projectId,'cost_code_id'=>$costCodeId,'work_package_id'=>$workPackageId,
                 'original_budget'=>$original,'current_budget'=>$original,'estimated_remaining'=>$estimatedRemaining,'is_active'=>1];
        if ($existing) { DB::table('budget_allocations')->where('id',$existing->id)->update($values); return (int)$existing->id; }
        return (int)DB::table('budget_allocations')->insertGetId($values);
    }

    public function createVariation(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if ($key!== '') { $existing=DB::table('budget_variations')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $variationNo=trim((string)$data['variation_no']); $reason=trim((string)$data['reason']);
        if ($variationNo==='' || $reason==='') throw new DomainException('Variation number and reason are required');
        return (int)DB::table('budget_variations')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'variation_no'=>$variationNo,'reason'=>$reason,
            'cost_impact'=>(float)$data['cost_impact'],'contract_value_impact'=>(float)($data['contract_value_impact']??0),
            'time_impact_days'=>(int)($data['time_impact_days']??0),'quantity_change'=>(float)($data['quantity_change']??0),
            'rate_change'=>(float)($data['rate_change']??0),'idempotency_key'=>$key!==''?$key:null,
            'state'=>'draft','created_by'=>$actorId,'created_at'=>now(),
        ]);
    }

    public function approveVariation(int $companyId,int $variationId,int $approverId): void
    {
        DB::transaction(function () use ($companyId,$variationId,$approverId) {
            $variation=DB::table('budget_variations')->where('company_id',$companyId)->where('id',$variationId)->lockForUpdate()->first();
            if (!$variation) throw new DomainException('Variation not found');
            if ($variation->state==='approved' || $variation->applied_at!==null) return;
            if ($variation->state!== 'submitted' && $variation->state!== 'draft') throw new DomainException('Variation cannot be applied');
            if ((int)$variation->created_by===$approverId) throw new DomainException('Maker-checker: variation creator cannot approve');
            DB::table('budget_variations')->where('id',$variationId)->update(['state'=>'approved','approved_by'=>$approverId,'approved_at'=>now(),'applied_at'=>now()]);
            DB::table('projects')->where('company_id',$companyId)->where('id',$variation->project_id)->update([
                'approved_budget'=>DB::raw('approved_budget + '.$variation->cost_impact),
                'contract_value'=>DB::raw('contract_value + '.$variation->contract_value_impact),
            ]);
            DB::table('budget_allocations')->where('company_id',$companyId)->where('project_id',$variation->project_id)->update([
                'current_budget'=>DB::raw('current_budget + '.$variation->cost_impact),
            ]);
        });
    }

    public function submitVariation(int $companyId,int $variationId,int $actorId): void
    {
        DB::table('budget_variations')->where('company_id',$companyId)->where('id',$variationId)->where('state','draft')->update(['state'=>'submitted','submitted_by'=>$actorId,'submitted_at'=>now()]);
    }

    public function purchaseRequestCheck(int $companyId,int $projectId,float $amount,string $poState='draft'): array
    {
        $metrics=$this->metrics($companyId,$projectId);
        $available=(float)$metrics['available_budget'];
        $allowed=$amount<=available;
        return ['allowed'=>$allowed,'available_budget'=>$available,'requested'=>$amount,'remaining_after'=>$available-$amount,'action'=>$allowed?'allow':'approval_block'];
    }

    public function createPurchaseOrder(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if ($key!== '') { $existing=DB::table('purchase_orders')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $amount=(float)$data['amount'];
        $check=$this->purchaseRequestCheck($companyId,$projectId,$amount);
        if (!$check['allowed']) throw new DomainException('Purchase exceeds available budget and requires an approved exception or variation');
        return (int)DB::table('purchase_orders')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'po_number'=>$data['po_number'],'vendor_id'=>$data['vendor_id']??null,
            'amount'=>$amount,'actual_recognized'=>(float)($data['actual_recognized']??0),'state'=>'draft','idempotency_key'=>$key!==''?$key:null,
            'created_by'=>$actorId,'created_at'=>now(),
        ]);
    }

    public function metrics(int $companyId,int $projectId): array
    {
        $allocations=DB::table('budget_allocations')->where('company_id',$companyId)->where('project_id',$projectId)->where('is_active',1)->get();
        $current=(float)$allocations->sum('current_budget');
        $estimatedRemaining=(float)$allocations->sum('estimated_remaining');
        if (!$allocations->count()) {
            $project=DB::table('projects')->where('company_id',$companyId)->where('id',$projectId)->first();
            $current=(float)($project->approved_budget??0);
        }

        $actual=(float)DB::table('cost_entries')->where('company_id',$companyId)->where('project_id',$projectId)
            ->whereExists(function($q){$q->selectRaw('1')->from('approvals')->whereColumn('approvals.document_id','cost_entries.source_id')->whereColumn('approvals.document_type','cost_entries.source_type')->whereIn('approvals.state',['approved','posted','closed']);})
            ->sum('amount');
        $commitment=(float)DB::table('purchase_orders')->where('company_id',$companyId)->where('project_id',$projectId)
            ->whereNotIn('state',['draft','cancelled','closed'])->sum(DB::raw('amount - actual_recognized'));
        $commitment=max(0,$commitment);
        $available=$current-$actual-$commitment;
        $forecast=$actual+$estimatedRemaining;
        return [
            'original_budget'=>(float)($allocations->count()?$allocations->sum('original_budget'):(float)($project->approved_budget??0)),
            'approved_variations'=>(float)DB::table('budget_variations')->where('company_id',$companyId)->where('project_id',$projectId)->where('state','approved')->sum('cost_impact'),
            'current_budget'=>$current,'actual_cost'=>$actual,'open_commitment'=>$commitment,'available_budget'=>$available,
            'forecast_final_cost'=>$forecast,'budget_variance'=>$current-$actual,'forecast_variance'=>$current-$forecast,
            'rounding_scale'=>2,'tax_handling'=>'Recoverable tax treatment must be confirmed by accounts before release','last_refresh'=>now()->toIso8601String(),
        ];
    }
}
