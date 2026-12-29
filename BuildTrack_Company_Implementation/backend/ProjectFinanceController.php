<?php
namespace App\Http\Controllers;

use App\Modules\ProjectFinance\Services\ProjectFinanceService;
use Illuminate\Http\Request;

class ProjectFinanceController
{
    public function __construct(private ProjectFinanceService $finance) {}

    public function raBill(Request $request,int $project)
    {
        $v=$request->validate(['bill_no'=>['required','string','max:40'],'work_order_id'=>['nullable','integer'],'bill_type'=>['nullable','in:running,final,credit'],'bill_period_start'=>['nullable','date'],'bill_period_end'=>['nullable','date'],'previous_certified'=>['nullable','numeric','min:0'],'current_period_amount'=>['required','numeric'],'tax_amount'=>['nullable','numeric','min:0'],'retention_amount'=>['nullable','numeric','min:0'],'advance_recovery'=>['nullable','numeric','min:0'],'deductions'=>['nullable','numeric','min:0'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->finance->createRaBill((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['ra_bill_id'=>$id,'state'=>'draft'],201);
    }

    public function approveRaBill(Request $request,int $bill)
    {
        $this->finance->approveRaBill((int)$request->header('X-Company-ID'),$bill,(int)$request->user()->id);return response()->json(['state'=>'approved']);
    }

    public function clientInvoice(Request $request,int $project)
    {
        $v=$request->validate(['client_id'=>['required','integer'],'invoice_no'=>['required','string','max:40'],'invoice_type'=>['nullable','in:regular,milestone,variation,credit'],'invoice_date'=>['required','date'],'due_date'=>['nullable','date'],'subtotal'=>['required','numeric'],'tax_amount'=>['nullable','numeric','min:0'],'discount'=>['nullable','numeric','min:0'],'deductions'=>['nullable','numeric','min:0'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->finance->createClientInvoice((int)$request->header('X-Company-ID'),$project,(int)$v['client_id'],$v);return response()->json(['invoice_id'=>$id,'state'=>'draft'],201);
    }

    public function receipt(Request $request,int $project,int $invoice)
    {
        $v=$request->validate(['amount'=>['required','numeric','gt:0'],'receipt_no'=>['required','string','max:40'],'received_date'=>['required','date'],'method'=>['nullable','string','max:30'],'reference'=>['nullable','string','max:100'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->finance->allocateReceipt((int)$request->header('X-Company-ID'),$project,$invoice,(float)$v['amount'],$v['receipt_no'],$v['received_date'],$v['method']??null,$v['reference']??null,$v['idempotency_key']??'');return response()->json(['receipt_id'=>$id,'state'=>'allocated'],201);
    }

    public function reverseReceipt(Request $request,int $receipt)
    {
        $v=$request->validate(['reason'=>['required','string','max:255']]);
        $this->finance->reverseReceipt((int)$request->header('X-Company-ID'),$receipt,(int)$request->user()->id,$v['reason']);return response()->json(['state'=>'reversed']);
    }

    public function expense(Request $request,int $project)
    {
        $v=$request->validate(['cost_code_id'=>['nullable','integer'],'expense_category'=>['required','string','max:100'],'counterparty'=>['nullable','string','max:200'],'reference'=>['nullable','string','max:100'],'expense_date'=>['required','date'],'payment_method'=>['nullable','string','max:30'],'amount'=>['required','numeric','gt:0'],'attachment_url'=>['nullable','url','max:500'],'idempotency_key'=>['nullable','string','max:100']]);
        $id=$this->finance->postExpense((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['expense_id'=>$id,'state'=>'posted'],201);
    }

    public function profitability(Request $request,int $project)
    {
        return response()->json($this->finance->projectProfitability((int)$request->header('X-Company-ID'),$project));
    }
}
