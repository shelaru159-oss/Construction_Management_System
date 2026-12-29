<?php
namespace App\Modules\LabourEquipment\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class LabourEquipmentService
{
    public function approveAttendance(int $companyId,int $sheetId,int $actorId): int
    {
        return (int)DB::transaction(function () use ($companyId,$sheetId,$actorId) {
            $sheet=DB::table('attendance_sheets')->where('company_id',$companyId)->where('id',$sheetId)->lockForUpdate()->first();
            if (!$sheet) throw new DomainException('Attendance sheet not found');
            if ($sheet->state==='approved' || $sheet->state==='paid') return (int)DB::table('wage_bills')->where('attendance_sheet_id',$sheetId)->value('id');
            if ($sheet->state!== 'submitted') throw new DomainException('Attendance sheet is not submitted');

            $gross=0.0;
            $lines=DB::table('attendance_lines')->join('workers','workers.id','=','attendance_lines.worker_id')->where('attendance_lines.sheet_id',$sheetId)->get();
            foreach ($lines as $line) {
                $factor = $line->status === 'absent' ? 0 : (($line->status === 'half_day') ? 0.5 : 1);
                if ($line->rate_type==='hourly') {
                    $gross+=((float)$line->regular_hours+(float)$line->approved_overtime_hours)* (float)$line->rate*$factor;
                } elseif ($line->rate_type==='piece') {
                    $gross+=(float)$line->piece_quantity*(float)$line->rate*$factor;
                } else {
                    $gross+=(float)$line->rate*$factor;
                }
            }

            DB::table('attendance_sheets')->where('id',$sheetId)->update(['state'=>'approved','approved_by'=>$actorId,'approved_at'=>now()]);
            $existing=DB::table('wage_bills')->where('attendance_sheet_id',$sheetId)->first();
            if ($existing) return (int)$existing->id;
            $billId=(int)DB::table('wage_bills')->insertGetId([
                'company_id'=>$companyId,'project_id'=>$sheet->project_id,'attendance_sheet_id'=>$sheetId,
                'gross_amount'=>round($gross,2),'advance'=>0,'deduction'=>0,'net_amount'=>round($gross,2),
                'state'=>'draft','idempotency_key'=>'wage-'.$sheetId,'approved_by'=>null,'approved_at'=>null,
            ]);
            DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$sheet->project_id,'amount'=>round($gross,2),'source_type'=>'wage_bill','source_id'=>$billId,'posted_at'=>now()]);
            return $billId;
        });
    }

    public function allocateEquipment(int $companyId,int $equipmentId,int $projectId,?int $siteId,string $start,string $end,?string $exceptionReason=null): int
    {
        if ($end<$start) throw new DomainException('Invalid allocation dates');
        $equipment=DB::table('equipment')->where('company_id',$companyId)->where('id',$equipmentId)->where('is_active',1)->first();
        if (!$equipment) throw new DomainException('Equipment not found');
        if ($equipment->service_due && $equipment->service_due<now()->toDateString()) throw new DomainException('Equipment service is overdue');

        $overlap=DB::table('equipment_allocations')->where('company_id',$companyId)->where('equipment_id',$equipmentId)->whereNotIn('state',['cancelled','completed'])
            ->where(function($q) use($start,$end){$q->whereBetween('start_date',[$start,$end])->orWhereBetween('end_date',[$start,$end])->orWhere(function($q2) use($start,$end){$q2->where('start_date','<=',$start)->where('end_date','>=',$end);});})->exists();
        if ($overlap && trim((string)$exceptionReason)==='') throw new DomainException('Equipment allocation overlaps another site and requires an authorized exception');
        return (int)DB::table('equipment_allocations')->insertGetId(['company_id'=>$companyId,'equipment_id'=>$equipmentId,'project_id'=>$projectId,'site_id'=>$siteId,'start_date'=>$start,'end_date'=>$end,'exception_reason'=>$exceptionReason,'state'=>'planned']);
    }

    public function postEquipmentExpense(int $companyId,int $projectId,int $equipmentId,string $type,float $amount,string $date,string $idempotencyKey): int
    {
        if ($amount<=0) throw new DomainException('Equipment expense must be positive');
        if (!in_array($type,['rental','fuel','maintenance','usage'],true)) throw new DomainException('Invalid equipment expense type');
        return (int)DB::transaction(function () use ($companyId,$projectId,$equipmentId,$type,$amount,$date,$idempotencyKey) {
            $existing=DB::table('equipment_expenses')->where('company_id',$companyId)->where('idempotency_key',$idempotencyKey)->first();
            if ($existing) return (int)$existing->id;
            $expenseId=(int)DB::table('equipment_expenses')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'equipment_id'=>$equipmentId,'type'=>$type,'amount'=>$amount,'expense_date'=>$date,'idempotency_key'=>$idempotencyKey,'cost_posted'=>1]);
            DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$projectId,'amount'=>$amount,'source_type'=>'equipment_expense','source_id'=>$expenseId,'posted_at'=>now()]);
            return $expenseId;
        });
    }

    public function createWorkOrder(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if ($key!== '') { $existing=DB::table('work_orders')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        if (trim((string)$data['scope_text'])==='') throw new DomainException('Work order scope is required');
        if ((float)($data['contract_amount']??0)<0) throw new DomainException('Contract amount cannot be negative');
        return (int)DB::table('work_orders')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'contractor_id'=>$data['contractor_id'],'work_order_no'=>$data['work_order_no'],'scope_text'=>$data['scope_text'],'start_date'=>$data['start_date']??null,'end_date'=>$data['end_date']??null,'contract_amount'=>$data['contract_amount']??0,'retention_percent'=>$data['retention_percent']??0,'advance_amount'=>$data['advance_amount']??0,'commercial_terms'=>$data['commercial_terms']??null,'state'=>'draft','idempotency_key'=>$key!==''?$key:null,
        ]);
    }

    public function approveWorkOrder(int $companyId,int $workOrderId,int $actorId): void
    {
        DB::transaction(function () use ($companyId,$workOrderId,$actorId) {
            $order=DB::table('work_orders')->where('company_id',$companyId)->where('id',$workOrderId)->lockForUpdate()->first();
            if (!$order || $order->state!== 'draft') throw new DomainException('Work order is not in draft state');
            DB::table('work_orders')->where('id',$workOrderId)->update(['state'=>'approved','approved_by'=>$actorId,'approved_at'=>now()]);
        });
    }
    public function createAttendance(int $companyId,int $projectId,array $data,int $actorId): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if($key!== '') { $existing=DB::table('attendance_sheets')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $duplicate=DB::table('attendance_sheets')->where('company_id',$companyId)->where('project_id',$projectId)->where('work_date',$data['work_date'])->where('shift',$data['shift']??'day')->whereNotIn('state',['cancelled'])->exists();
        if($duplicate) throw new DomainException('Duplicate attendance sheet for project, date and shift');
        return (int)DB::transaction(function() use($companyId,$projectId,$data,$actorId,$key){
            $sheetId=(int)DB::table('attendance_sheets')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'work_date'=>$data['work_date'],'shift'=>$data['shift']??'day','state'=>'draft','idempotency_key'=>$key!==''?$key:null,'created_at'=>now()]);
            foreach($data['lines']??[] as $line){
                DB::table('attendance_lines')->insert(['sheet_id'=>$sheetId,'worker_id'=>$line['worker_id'],'work_package_id'=>$line['work_package_id']??null,'status'=>$line['status']??'present','regular_hours'=>$line['regular_hours']??0,'overtime_hours'=>$line['overtime_hours']??0,'approved_overtime_hours'=>$line['approved_overtime_hours']??0,'piece_quantity'=>$line['piece_quantity']??0]);
            }
            return $sheetId;
        });
    }

    public function submitAttendance(int $companyId,int $sheetId,int $actorId): void
    {
        DB::table('attendance_sheets')->where('company_id',$companyId)->where('id',$sheetId)->where('state','draft')->update(['state'=>'submitted','submitted_by'=>$actorId]);
    }
}
