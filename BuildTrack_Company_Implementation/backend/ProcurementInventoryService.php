<?php
namespace App\Modules\ProcurementInventory\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class ProcurementInventoryService
{
    public function approveGrn(int $companyId,int $grnId,int $actorId): void
    {
        DB::transaction(function () use ($companyId,$grnId,$actorId) {
            $grn=DB::table('grns')->where('company_id',$companyId)->where('id',$grnId)->lockForUpdate()->first();
            if (!$grn || $grn->state!== 'submitted') throw new DomainException('GRN is not submitted');
            DB::table('grns')->where('id',$grnId)->update(['state'=>'accepted','accepted_by'=>$actorId,'accepted_at'=>now()]);
            foreach (DB::table('grn_lines')->where('grn_id',$grnId)->get() as $line) {
                $poLine=DB::table('po_lines')->where('id',$line->po_line_id)->lockForUpdate()->first();
                if (!$poLine) throw new DomainException('PO line not found');
                $remaining=(float)$poLine->qty-(float)$poLine->received_qty;
                if ((float)$line->accepted_qty>$remaining) throw new DomainException('Accepted quantity exceeds open PO quantity');
                if ((float)$line->accepted_qty<0 || (float)$line->rejected_qty<0) throw new DomainException('Invalid GRN quantity');

                DB::table('po_lines')->where('id',$line->po_line_id)->update(['received_qty'=>(float)$poLine->received_qty+(float)$line->accepted_qty]);
                if ((float)$line->accepted_qty>0) {
                    $this->postStockMovement($companyId,$grn->project_id,$grn->store_id,$poLine->material_id,'receipt',(float)$line->accepted_qty,(float)$line->unit_cost,'grn',$grnId,$actorId,'grn-'.$grnId.'-'.$line->id);
                }
                if ((float)$line->rejected_qty>0) {
                    DB::table('rejected_stock')->insert(['company_id'=>$companyId,'project_id'=>$grn->project_id,'grn_id'=>$grnId,'material_id'=>$poLine->material_id,'qty'=>$line->rejected_qty,'disposition'=>'quarantine']);
                }
            }

            $poId=(int)$grn->po_id;
            $remainingQty=(float)DB::table('po_lines')->where('po_id',$poId)->sum(DB::raw('qty-received_qty'));
            DB::table('purchase_orders')->where('id',$poId)->update(['state'=>$remainingQty<=0?'received':'part_received']);
        });
    }

    public function issueStock(int $companyId,int $projectId,int $storeId,int $materialId,float $qty,int $workPackageId,int $actorId,string $idempotencyKey): int
    {
        if ($qty<=0) throw new DomainException('Issue quantity must be positive');
        return (int)DB::transaction(function () use ($companyId,$projectId,$storeId,$materialId,$qty,$workPackageId,$actorId,$idempotencyKey) {
            $existing=DB::table('stock_movements')->where('company_id',$companyId)->where('idempotency_key',$idempotencyKey)->first();
            if ($existing) return (int)$existing->id;
            $balance=DB::table('stock_balances')->where('company_id',$companyId)->where('store_id',$storeId)->where('material_id',$materialId)->lockForUpdate()->first();
            if (!$balance || (float)$balance->qty<$qty) throw new DomainException('Insufficient stock');
            DB::table('stock_balances')->where('id',$balance->id)->update(['qty'=>(float)$balance->qty-$qty]);
            $movementId=$this->insertMovement($companyId,$projectId,$storeId,$materialId,'issue',$qty,(float)$balance->avg_cost,'stock_issue',0,$actorId,$idempotencyKey);
            DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$projectId,'amount'=>round($qty*(float)$balance->avg_cost,2),'source_type'=>'stock_issue','source_id'=>$movementId,'posted_at'=>now()]);
            return $movementId;
        });
    }

    public function dispatchTransfer(int $companyId,int $projectId,int $fromStore,int $toStore,int $materialId,float $qty,int $actorId,string $idempotencyKey): int
    {
        if ($qty<=0) throw new DomainException('Transfer quantity must be positive');
        return (int)DB::transaction(function () use ($companyId,$projectId,$fromStore,$toStore,$materialId,$qty,$actorId,$idempotencyKey) {
            $existing=DB::table('stock_transfers')->where('company_id',$companyId)->where('idempotency_key',$idempotencyKey)->first();
            if ($existing) return (int)$existing->id;
            $balance=DB::table('stock_balances')->where('company_id',$companyId)->where('store_id',$fromStore)->where('material_id',$materialId)->lockForUpdate()->first();
            if (!$balance || (float)$balance->qty<$qty) throw new DomainException('Insufficient stock at source store');
            DB::table('stock_balances')->where('id',$balance->id)->update(['qty'=>(float)$balance->qty-$qty]);
            $transferId=(int)DB::table('stock_transfers')->insertGetId([
                'company_id'=>$companyId,'project_id'=>$projectId,'transfer_number'=>'TR-'.now()->format('YmdHis'),
                'from_store_id'=>$fromStore,'to_store_id'=>$toStore,'material_id'=>$materialId,'dispatched_qty'=>$qty,
                'received_qty'=>0,'state'=>'in_transit','idempotency_key'=>$idempotencyKey,'dispatched_at'=>now(),
            ]);
            $this->insertMovement($companyId,$projectId,$fromStore,$materialId,'transfer_out',$qty,(float)$balance->avg_cost,'stock_transfer',$transferId,$actorId,$idempotencyKey.'-out');
            return $transferId;
        });
    }

    public function receiveTransfer(int $companyId,int $transferId,float $receivedQty,int $actorId): void
    {
        DB::transaction(function () use ($companyId,$transferId,$receivedQty,$actorId) {
            $transfer=DB::table('stock_transfers')->where('company_id',$companyId)->where('id',$transferId)->lockForUpdate()->first();
            if (!$transfer || !in_array($transfer->state,['in_transit','dispatched'],true)) throw new DomainException('Transfer is not in transit');
            if ($receivedQty<0 || $receivedQty>(float)$transfer->dispatched_qty-(float)$transfer->received_qty) throw new DomainException('Invalid received quantity');
            $balance=DB::table('stock_balances')->where('company_id',$companyId)->where('store_id',$transfer->to_store_id)->where('material_id',$transfer->material_id)->lockForUpdate()->first();
            if ($balance) DB::table('stock_balances')->where('id',$balance->id)->update(['qty'=>(float)$balance->qty+$receivedQty]);
            else DB::table('stock_balances')->insert(['company_id'=>$companyId,'store_id'=>$transfer->to_store_id,'material_id'=>$transfer->material_id,'qty'=>$receivedQty,'avg_cost'=>0]);
            $total=(float)$transfer->received_qty+$receivedQty;
            DB::table('stock_transfers')->where('id',$transferId)->update(['received_qty'=>$total,'state'=>$total<(float)$transfer->dispatched_qty?'difference':'received','received_at'=>now()]);
            $this->insertMovement($companyId,$transfer->project_id,$transfer->to_store_id,$transfer->material_id,'transfer_in',$receivedQty,0,'stock_transfer',$transferId,$actorId,'transfer-'.$transferId.'-in-'.$receivedQty.'-'.$total);
        });
    }

    public function reverseMovement(int $companyId,int $projectId,int $movementId,int $actorId,string $reason,string $idempotencyKey): int
    {
        if (trim($reason)==='') throw new DomainException('Reversal reason is required');
        return (int)DB::transaction(function () use ($companyId,$projectId,$movementId,$actorId,$reason,$idempotencyKey) {
            $existing=DB::table('stock_reversals')->where('company_id',$companyId)->where('idempotency_key',$idempotencyKey)->first();
            if ($existing) return (int)$existing->id;
            $movement=DB::table('stock_movements')->where('company_id',$companyId)->where('id',$movementId)->lockForUpdate()->first();
            if (!$movement) throw new DomainException('Original movement not found');
            if ((int)$movement->project_id !== $projectId) throw new DomainException('Original movement is outside the authorized project');
            $alreadyReversed=DB::table('stock_reversals')->where('company_id',$companyId)->where('original_movement_id',$movementId)->exists();
            if ($alreadyReversed) throw new DomainException('Stock movement has already been reversed');
            $reverseType=in_array($movement->type,['issue','transfer_out','waste','adjustment'])?'receipt':'issue';
            $balance=DB::table('stock_balances')->where('company_id',$companyId)
                ->where('store_id',$movement->store_id)->where('material_id',$movement->material_id)
                ->lockForUpdate()->first();
            if (!$balance) throw new DomainException('Stock balance not found');
            $newQty=$reverseType==='receipt'
                ? (float)$balance->qty+(float)$movement->qty
                : (float)$balance->qty-(float)$movement->qty;
            if ($newQty<0) throw new DomainException('Insufficient stock to reverse this movement');
            $newAverageCost=$reverseType==='receipt' && $newQty>0
                ? (($balance->qty*$balance->avg_cost)+((float)$movement->qty*(float)$movement->unit_cost))/$newQty
                : (float)$balance->avg_cost;
            DB::table('stock_balances')->where('id',$balance->id)->update(['qty'=>$newQty,'avg_cost'=>$newAverageCost]);
            $reversalId=$this->insertMovement($companyId,$movement->project_id,$movement->store_id,$movement->material_id,$reverseType,(float)$movement->qty,(float)$movement->unit_cost,'reversal',$movementId,$actorId,$idempotencyKey);
            $reversalRecord=(int)DB::table('stock_reversals')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'original_movement_id'=>$movementId,'reversal_movement_id'=>$reversalId,'reason'=>$reason,'idempotency_key'=>$idempotencyKey,'created_by'=>$actorId,'created_at'=>now()]);
            DB::table('cost_entries')->insert([
                'company_id'=>$companyId,
                'project_id'=>$projectId,
                'amount'=>-round((float)$movement->qty*(float)$movement->unit_cost,2),
                'source_type'=>'stock_reversal',
                'source_id'=>$reversalRecord,
                'posted_at'=>now(),
            ]);
            DB::table('audit_logs')->insert([
                'company_id'=>$companyId,
                'actor_id'=>$actorId,
                'action'=>'reverse',
                'entity'=>'stock_movement',
                'entity_id'=>$movementId,
                'before_json'=>json_encode(['qty'=>(float)$balance->qty,'avg_cost'=>(float)$balance->avg_cost]),
                'after_json'=>json_encode(['qty'=>$newQty,'avg_cost'=>$newAverageCost,'reversal_id'=>$reversalRecord]),
                'reason'=>$reason,
                'created_at'=>now(),
            ]);
            return $reversalRecord;
        });
    }

    public function lowStock(int $companyId): array
    {
        return DB::table('stock_balances as sb')->join('materials as m','m.id','=','sb.material_id')->join('stores as s','s.id','=','sb.store_id')->where('sb.company_id',$companyId)->whereRaw('sb.qty <= m.reorder_level')->select('s.name as store','m.code','m.name','sb.qty','m.reorder_level')->get()->all();
    }

    private function postStockMovement(int $companyId,int $projectId,int $storeId,int $materialId,string $type,float $qty,float $unitCost,string $sourceType,int $sourceId,int $actorId,string $key): int
    {
        $existing=DB::table('stock_movements')->where('company_id',$companyId)->where('idempotency_key',$key)->first();
        if ($existing) return (int)$existing->id;
        $balance=DB::table('stock_balances')->where('company_id',$companyId)->where('store_id',$storeId)->where('material_id',$materialId)->lockForUpdate()->first();
        if (!$balance) DB::table('stock_balances')->insert(['company_id'=>$companyId,'store_id'=>$storeId,'material_id'=>$materialId,'qty'=>0,'avg_cost'=>$unitCost]);
        $balance=DB::table('stock_balances')->where('company_id',$companyId)->where('store_id',$storeId)->where('material_id',$materialId)->lockForUpdate()->first();
        $oldQty=(float)$balance->qty; $oldCost=(float)$balance->avg_cost;
        $newQty=$oldQty+$qty; $newCost=$newQty>0?($oldQty*$oldCost+$qty*$unitCost)/$newQty:$unitCost;
        DB::table('stock_balances')->where('id',$balance->id)->update(['qty'=>$newQty,'avg_cost'=>$newCost]);
        $movementId=$this->insertMovement($companyId,$projectId,$storeId,$materialId,$type,$qty,$newCost,$sourceType,$sourceId,$actorId,$key);
        DB::table('cost_entries')->insert(['company_id'=>$companyId,'project_id'=>$projectId,'amount'=>round($qty*$newCost,2),'source_type'=>$sourceType,'source_id'=>$sourceId,'posted_at'=>now()]);
        return $movementId;
    }

    private function insertMovement(int $companyId,int $projectId,int $storeId,int $materialId,string $type,float $qty,float $unitCost,string $sourceType,int $sourceId,int $actorId,string $key): int
    {
        return (int)DB::table('stock_movements')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'store_id'=>$storeId,'material_id'=>$materialId,'type'=>$type,'qty'=>$qty,'unit_cost'=>$unitCost,'source_type'=>$sourceType,'source_id'=>$sourceId,'idempotency_key'=>$key,'created_by'=>$actorId,'created_at'=>now()]);
    }
}
