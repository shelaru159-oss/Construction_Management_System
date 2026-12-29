<?php
namespace App\Http\Controllers;

use App\Modules\ProcurementInventory\Services\ProcurementInventoryService;
use Illuminate\Http\Request;

class ProcurementInventoryController
{
    public function __construct(private ProcurementInventoryService $service) {}

    public function approveGrn(Request $request, int $grn)
    {
        $this->service->approveGrn((int)$request->header('X-Company-ID'),$grn,(int)$request->user()->id);
        return response()->json(['state'=>'accepted']);
    }

    public function issue(Request $request, int $project)
    {
        $v=$request->validate(['store_id'=>['required','integer'],'material_id'=>['required','integer'],'qty'=>['required','numeric','gt:0'],'work_package_id'=>['required','integer'],'idempotency_key'=>['required','string','max:100']]);
        $id=$this->service->issueStock((int)$request->header('X-Company-ID'),$project,(int)$v['store_id'],(int)$v['material_id'],(float)$v['qty'],(int)$v['work_package_id'],(int)$request->user()->id,$v['idempotency_key']);
        return response()->json(['movement_id'=>$id,'state'=>'posted'],201);
    }

    public function dispatch(Request $request, int $project)
    {
        $v=$request->validate(['from_store_id'=>['required','integer'],'to_store_id'=>['required','integer'],'material_id'=>['required','integer'],'qty'=>['required','numeric','gt:0'],'idempotency_key'=>['required','string','max:100']]);
        $id=$this->service->dispatchTransfer((int)$request->header('X-Company-ID'),$project,(int)$v['from_store_id'],(int)$v['to_store_id'],(int)$v['material_id'],(float)$v['qty'],(int)$request->user()->id,$v['idempotency_key']);
        return response()->json(['transfer_id'=>$id,'state'=>'in_transit'],201);
    }

    public function receive(Request $request, int $transfer)
    {
        $v=$request->validate(['received_qty'=>['required','numeric','min:0']]);
        $this->service->receiveTransfer((int)$request->header('X-Company-ID'),$transfer,(float)$v['received_qty'],(int)$request->user()->id);
        return response()->json(['state'=>'received']);
    }

    public function reverse(Request $request, int $movement)
    {
        $v=$request->validate(['project_id'=>['required','integer'],'reason'=>['required','string','max:255'],'idempotency_key'=>['required','string','max:100']]);
        $id=$this->service->reverseMovement((int)$request->header('X-Company-ID'),(int)$v['project_id'],$movement,(int)$request->user()->id,$v['reason'],$v['idempotency_key']);
        return response()->json(['reversal_id'=>$id,'state'=>'posted'],201);
    }

    public function lowStock(Request $request)
    {
        return response()->json(['items'=>$this->service->lowStock((int)$request->header('X-Company-ID'))]);
    }
}
