<?php
namespace App\Modules\ProjectFinance\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class ProjectFinanceService
{
    public function createRaBill(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if($key!== '') { $existing=DB::table('ra_bills')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $previous=(float)($data['previous_certified']??0); $current=(float)$data['current_period_amount'];
        $cumulative=$previous+$current;
        $tax=(float)($data['tax_amount']??0); $retention=(float)($data['retention_amount']??0); $advance=(float)($data['advance_recovery']??0); $deduction=(float)($data['deductions']??0);
        $net=$current+$tax-$retention-$advance-$deduction;
        if($net<0) throw new DomainException('Net bill amount cannot be negative');
        return (int)DB::table('ra_bills')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'work_order_id'=>$data['work_order_id']??null,'bill_no'=>$data['bill_no'],'bill_type'=>$data['bill_type']??'running','bill_period_start'=>$data['bill_period_start']??null,'bill_period_end'=>$data['bill_period_end']??null,
            'cumulative_certified'=>$cumulative,'previous_certified'=>$previous,'current_period_amount'=>$current,'tax_amount'=>$tax,'retention_amount'=>$retention,'advance_recovery'=>$advance,'deductions'=>$deduction,'net_amount'=>$net,'paid_amount'=>0,'balance_amount'=>$net,'state'=>'draft','idempotency_key'=>$key!==''?$key:null,'submitted_by'=>$actorId,'created_at'=>now(),
        ]);
    }

    public function approveRaBill(int $companyId,int $billId,int $actorId): void
    {
        DB::transaction(function() use($companyId,$billId,$actorId){
            $bill=DB::table('ra_bills')->where('company_id',$companyId)->where('id',$billId)->lockForUpdate()->first();
            if(!$bill) throw new DomainException('RA bill not found');
            if($bill->state==='posted'||$bill->state==='paid')throw new DomainException('Posted bill cannot be edited');
            if((int)$bill->submitted_by===$actorId) throw new DomainException('Maker-checker: submitter cannot approve RA bill');
            DB::table('ra_bills')->where('id',$billId)->update(['state'=>'approved','approved_by'=>$actorId,'posted_at'=>now(),'balance_amount'=>$bill->net_amount-$bill->paid_amount]);
            DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$bill->project_id,'amount'=>$bill->net_amount,'source_type'=>'ra_bill','source_id'=>$billId,'posted_at'=>now()]);
        });
    }

    public function createClientInvoice(int $companyId,int $projectId,int $clientId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if($key!== '') { $existing=DB::table('client_invoices')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $subtotal=(float)$data['subtotal']; $tax=(float)($data['tax_amount']??0); $discount=(float)($data['discount']??0); $deductions=(float)($data['deductions']??0);
        $net=$subtotal+$tax-$discount-$deductions;if($net<0)throw new DomainException('Invoice net amount cannot be negative');
        return (int)DB::table('client_invoices')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'client_id'=>$clientId,'invoice_no'=>$data['invoice_no'],'invoice_type'=>$data['invoice_type']??'regular','invoice_date'=>$data['invoice_date'],'due_date'=>$data['due_date']??null,'billing_period_start'=>$data['billing_period_start']??null,'billing_period_end'=>$data['billing_period_end']??null,'subtotal'=>$subtotal,'tax_amount'=>$tax,'discount'=>$discount,'deductions'=>$deductions,'net_amount'=>$net,'received_amount'=>0,'balance_amount'=>$net,'state'=>'draft','idempotency_key'=>$key!==''?$key:null]);
    }

    public function allocateReceipt(int $companyId,int $projectId,int $invoiceId,float $amount,string $receiptNo,string $receivedDate,?string $method=null,?string $reference=null,string $idempotencyKey=''): int
    {
        if($amount<=0)throw new DomainException('Receipt amount must be positive');
        if($idempotencyKey!== '') { $existing=DB::table('invoice_receipts')->where('company_id',$companyId)->where('idempotency_key',$idempotencyKey)->first(); if($existing)return (int)$existing->id; }
        return (int)DB::transaction(function() use($companyId,$projectId,$invoiceId,$amount,$receiptNo,$receivedDate,$method,$reference,$idempotencyKey){
            $invoice=DB::table('client_invoices')->where('company_id',$companyId)->where('id',$invoiceId)->lockForUpdate()->first();
            if(!$invoice)throw new DomainException('Invoice not found');
            if($amount>(float)$invoice->balance_amount)throw new DomainException('Receipt exceeds invoice balance');
            $receiptId=(int)DB::table('invoice_receipts')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'invoice_id'=>$invoiceId,'receipt_no'=>$receiptNo,'received_amount'=>$amount,'received_date'=>$receivedDate,'method'=>$method,'reference'=>$reference,'idempotency_key'=>$idempotencyKey!==''?$idempotencyKey:null]);
            $received=(float)$invoice->received_amount+$amount;$balance=(float)$invoice->net_amount-$received;
            DB::table('client_invoices')->where('id',$invoiceId)->update(['received_amount'=>$received,'balance_amount'=>max(0,$balance),'state'=>$balance<=0?'paid':'partial_paid']);
            DB::table('payments')->insert(['company_id'=>$companyId,'method'=>$method??'receipt','amount'=>$amount,'paid_on'=>$receivedDate,'idempotency_key'=>'receipt-'.$receiptId]);
            return $receiptId;
        });
    }

    public function reverseReceipt(int $companyId,int $receiptId,int $actorId,string $reason): void
    {
        if(trim($reason)==='')throw new DomainException('Reversal reason is required');
        DB::transaction(function() use($companyId,$receiptId,$actorId,$reason){
            $receipt=DB::table('invoice_receipts')->where('company_id',$companyId)->where('id',$receiptId)->lockForUpdate()->first();
            if(!$receipt)throw new DomainException('Receipt not found');
            if($receipt->reversed_at)throw new DomainException('Receipt already reversed');
            $invoice=DB::table('client_invoices')->where('company_id',$companyId)->where('id',$receipt->invoice_id)->lockForUpdate()->first();
            $received=max(0,(float)$invoice->received_amount-(float)$receipt->received_amount);$balance=(float)$invoice->net_amount-$received;
            DB::table('invoice_receipts')->where('id',$receiptId)->update(['reversed_at'=>now()]);
            DB::table('client_invoices')->where('id',$invoice->id)->update(['received_amount'=>$received,'balance_amount'=>max(0,$balance),'state'=>$received<=0?'posted':'partial_paid']);
            DB::table('financial_adjustments')->insert(['company_id'=>$companyId,'project_id'=>$invoice->project_id,'source_type'=>'receipt','source_id'=>$receiptId,'adjustment_type'=>'reversal','amount'=>(float)$receipt->received_amount,'reason'=>$reason,'state'=>'posted','idempotency_key'=>'receipt-reversal-'.$receiptId,'created_by'=>$actorId,'created_at'=>now()]);
        });
    }

    public function postExpense(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if($key!== '') { $existing=DB::table('project_expenses')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        return (int)DB::transaction(function() use($companyId,$projectId,$actorId,$data,$key){
            $expenseId=(int)DB::table('project_expenses')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'cost_code_id'=>$data['cost_code_id']??null,'expense_category'=>$data['expense_category'],'counterparty'=>$data['counterparty']??null,'reference'=>$data['reference']??null,'expense_date'=>$data['expense_date'],'payment_method'=>$data['payment_method']??null,'amount'=>$data['amount'],'attachment_url'=>$data['attachment_url']??null,'state'=>'posted','idempotency_key'=>$key!==''?$key:null,'created_by'=>$actorId,'posted_at'=>now()]);
            DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$projectId,'amount'=>$data['amount'],'source_type'=>'project_expense','source_id'=>$expenseId,'posted_at'=>now()]);
            return $expenseId;
        });
    }

    public function projectProfitability(int $companyId,int $projectId): array
    {
        $revenue=(float)DB::table('client_invoices')->where('company_id',$companyId)->where('project_id',$projectId)->whereIn('state',['approved','posted','partial_paid','paid'])->where('invoice_type','!=','credit')->sum('net_amount');
        $cost=(float)DB::table('cost_entries')->where('company_id',$companyId)->where('project_id',$projectId)->sum('amount');
        $cashReceived=(float)DB::table('invoice_receipts')->where('company_id',$companyId)->where('project_id',$projectId)->whereNull('reversed_at')->sum('received_amount');
        return ['recognized_revenue'=>$revenue,'incurred_project_cost'=>$cost,'project_profitability'=>$revenue-$cost,'cash_received'=>$cashReceived,'cash_surplus_deficit'=>$cashReceived-$cost,'policy'=>'Recognized revenue less approved/incurred project cost; cash shown separately'];
    }
}
