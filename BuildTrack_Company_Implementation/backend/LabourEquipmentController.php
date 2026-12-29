<?php
namespace App\Http\Controllers;

use App\Modules\LabourEquipment\Services\LabourEquipmentService;
use Illuminate\Http\Request;

class LabourEquipmentController
{
    public function __construct(private LabourEquipmentService $service) {}

    public function attendance(Request $request,int $project)
    {
        $v=$request->validate(['work_date'=>['required','date'],'shift'=>['nullable','string','max:30'],'idempotency_key'=>['nullable','string','max:100'],'lines'=>['required','array','min:1'],'lines.*.worker_id'=>['required','integer'],'lines.*.status'=>['required','in:present,absent,half_day'],'lines.*.regular_hours'=>['nullable','numeric','min:0'],'lines.*.overtime_hours'=>['nullable','numeric','min:0'],'lines.*.approved_overtime_hours'=>['nullable','numeric','min:0'],'lines.*.piece_quantity'=>['nullable','numeric','min:0']]);
        $id=$this->service->createAttendance((int)$request->header('X-Company-ID'),$project,$v,(int)$request->user()->id);return response()->json(['attendance_sheet_id'=>$id,'state'=>'draft'],201);
    }

    public function submitAttendance(Request $request,int $sheet)
    {
        $this->service->submitAttendance((int)$request->header('X-Company-ID'),$sheet,(int)$request->user()->id);return response()->json(['state'=>'submitted']);
    }

    public function approveAttendance(Request $request,int $sheet)
    {
        $id=$this->service->approveAttendance((int)$request->header('X-Company-ID'),$sheet,(int)$request->user()->id);return response()->json(['wage_bill_id'=>$id,'state'=>'approved']);
    }

    public function allocateEquipment(Request $request,int $project)
    {
        $v=$request->validate(['equipment_id'=>['required','integer'],'site_id'=>['nullable','integer'],'start_date'=>['required','date'],'end_date'=>['required','date','after_or_equal:start_date'],'exception_reason'=>['nullable','string','max:255']]);
        $id=$this->service->allocateEquipment((int)$request->header('X-Company-ID'),(int)$v['equipment_id'],$project,$v['site_id']??null,$v['start_date'],$v['end_date'],$v['exception_reason']??null);return response()->json(['allocation_id'=>$id,'state'=>'planned'],201);
    }

    public function equipmentExpense(Request $request,int $project)
    {
        $v=$request->validate(['equipment_id'=>['required','integer'],'type'=>['required','in:rental,fuel,maintenance,usage'],'amount'=>['required','numeric','gt:0'],'expense_date'=>['required','date'],'idempotency_key'=>['required','string','max:100']]);
        $id=$this->service->postEquipmentExpense((int)$request->header('X-Company-ID'),$project,(int)$v['equipment_id'],$v['type'],(float)$v['amount'],$v['expense_date'],$v['idempotency_key']);return response()->json(['expense_id'=>$id,'cost_posted'=>true],201);
    }

    public function workOrder(Request $request,int $project)
    {
        $v=$request->validate(['contractor_id'=>['required','integer'],'work_order_no'=>['required','string','max:40'],'scope_text'=>['required','string'],'start_date'=>['nullable','date'],'end_date'=>['nullable','date'],'contract_amount'=>['nullable','numeric','min:0'],'retention_percent'=>['nullable','numeric','min:0','max:100'],'advance_amount'=>['nullable','numeric','min:0'],'commercial_terms'=>['nullable','string'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->service->createWorkOrder((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['work_order_id'=>$id,'state'=>'draft'],201);
    }

    public function approveWorkOrder(Request $request,int $workOrder)
    {
        $this->service->approveWorkOrder((int)$request->header('X-Company-ID'),$workOrder,(int)$request->user()->id);return response()->json(['state'=>'approved']);
    }
}
