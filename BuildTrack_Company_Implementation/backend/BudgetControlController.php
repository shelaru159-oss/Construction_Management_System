<?php
namespace App\Http\Controllers;

use App\Modules\BudgetControl\Services\BudgetControlService;
use Illuminate\Http\Request;

class BudgetControlController
{
    public function __construct(private BudgetControlService $budget) {}

    public function estimate(Request $request, int $project)
    {
        $validated=$request->validate(['type'=>['required','in:internal,contract'],'name'=>['required','string','max:150'],'rounding_scale'=>['nullable','integer','between:0,6']]);
        $id=$this->budget->createEstimate((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated['type'],$validated['name'],(int)($validated['rounding_scale']??2));
        return response()->json(['estimate_version_id'=>$id],201);
    }

    public function boqLine(Request $request, int $estimate)
    {
        $validated=$request->validate(['section'=>['nullable','string','max:150'],'item_code'=>['required','string','max:40'],'description'=>['required','string','max:255'],'unit'=>['required','string','max:30'],'quantity'=>['required','numeric','min:0'],'unit_rate'=>['required','numeric','min:0'],'cost_code_id'=>['nullable','integer'],'work_package_id'=>['nullable','integer'],'tax_code_id'=>['nullable','integer'],'material_component'=>['nullable','numeric','min:0'],'labour_component'=>['nullable','numeric','min:0'],'equipment_component'=>['nullable','numeric','min:0'],'overhead_component'=>['nullable','numeric','min:0']]);
        $id=$this->budget->addBoqLine((int)$request->header('X-Company-ID'),$estimate,$validated);
        return response()->json(['boq_line_id'=>$id],201);
    }

    public function approveEstimate(Request $request, int $estimate)
    {
        $this->budget->approveEstimate((int)$request->header('X-Company-ID'),$estimate,(int)$request->user()->id);
        return response()->json(['state'=>'approved']);
    }

    public function reviseEstimate(Request $request, int $project, int $estimate)
    {
        $validated=$request->validate(['name'=>['required','string','max:150'],'reason'=>['required','string','max:255']]);
        $id=$this->budget->reviseEstimate((int)$request->header('X-Company-ID'),$project,$estimate,(int)$request->user()->id,$validated['name'],$validated['reason']);
        return response()->json(['revision_estimate_id'=>$id,'state'=>'revised'],201);
    }

    public function budget(Request $request, int $project)
    {
        $validated=$request->validate(['cost_code_id'=>['nullable','integer'],'work_package_id'=>['nullable','integer'],'original_budget'=>['required','numeric','min:0'],'estimated_remaining'=>['nullable','numeric','min:0']]);
        $id=$this->budget->setBudgetAllocation((int)$request->header('X-Company-ID'),$project,$validated['cost_code_id']??null,$validated['work_package_id']??null,(float)$validated['original_budget'],(float)($validated['estimated_remaining']??0));
        return response()->json(['budget_allocation_id'=>$id],201);
    }

    public function variation(Request $request, int $project)
    {
        $validated=$request->validate(['variation_no'=>['required','string','max:40'],'reason'=>['required','string','max:255'],'cost_impact'=>['required','numeric'],'contract_value_impact'=>['nullable','numeric'],'time_impact_days'=>['nullable','integer'],'quantity_change'=>['nullable','numeric'],'rate_change'=>['nullable','numeric'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->budget->createVariation((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated);
        return response()->json(['variation_id'=>$id,'state'=>'draft'],201);
    }

    public function submitVariation(Request $request, int $variation)
    {
        $this->budget->submitVariation((int)$request->header('X-Company-ID'),$variation,(int)$request->user()->id);
        return response()->json(['state'=>'submitted']);
    }

    public function approveVariation(Request $request, int $variation)
    {
        $this->budget->approveVariation((int)$request->header('X-Company-ID'),$variation,(int)$request->user()->id);
        return response()->json(['state'=>'approved']);
    }

    public function purchase(Request $request, int $project)
    {
        $validated=$request->validate(['po_number'=>['required','string','max:40'],'vendor_id'=>['nullable','integer'],'amount'=>['required','numeric','min:0'],'actual_recognized'=>['nullable','numeric','min:0'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->budget->createPurchaseOrder((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated);
        return response()->json(['purchase_order_id'=>$id,'state'=>'draft'],201);
    }

    public function purchaseCheck(Request $request, int $project)
    {
        $validated=$request->validate(['amount'=>['required','numeric','min:0']]);
        return response()->json($this->budget->purchaseRequestCheck((int)$request->header('X-Company-ID'),$project,(float)$validated['amount']));
    }

    public function metrics(Request $request, int $project)
    {
        return response()->json($this->budget->metrics((int)$request->header('X-Company-ID'),$project));
    }
}
