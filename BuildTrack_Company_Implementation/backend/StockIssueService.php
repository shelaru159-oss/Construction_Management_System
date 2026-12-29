<?php
// Laravel service: post a material issue atomically, once, with no negative stock.
namespace App\Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class StockIssueService
{
    public function post(int $companyId, int $projectId, int $storeId, int $materialId,
                         string $qty, string $idempotencyKey, int $sourceId, int $userId): array
    {
        return DB::transaction(function () use ($companyId, $projectId, $storeId, $materialId, $qty, $idempotencyKey, $sourceId, $userId) {
            // Repeated request: return the original result, post nothing.
            $existing = DB::table('stock_movements')
                ->where('company_id', $companyId)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return ['movement_id' => $existing->id, 'duplicate' => true];
            }

            // Row lock protects concurrent issues.
            $balance = DB::table('stock_balances')
                ->where('company_id', $companyId)->where('store_id', $storeId)->where('material_id', $materialId)
                ->lockForUpdate()->first();

            if (!$balance || bccomp($balance->qty, $qty, 3) < 0) {
                throw new DomainException('Insufficient stock');
            }

            $unitCost = $balance->avg_cost; // weighted average, stored on the issue
            DB::table('stock_balances')->where('id', $balance->id)
                ->update(['qty' => bcsub($balance->qty, $qty, 3)]);

            $movementId = DB::table('stock_movements')->insertGetId([
                'company_id' => $companyId, 'project_id' => $projectId, 'store_id' => $storeId,
                'material_id' => $materialId, 'type' => 'issue', 'qty' => $qty, 'unit_cost' => $unitCost,
                'source_type' => 'stock_issue', 'source_id' => $sourceId,
                'idempotency_key' => $idempotencyKey, 'created_by' => $userId, 'created_at' => now(),
            ]);

            // One cost entry per source, so cost is recorded once.
            DB::table('cost_entries')->insert([
                'company_id' => $companyId, 'project_id' => $projectId,
                'amount' => bcmul($qty, $unitCost, 2),
                'source_type' => 'stock_issue', 'source_id' => $sourceId, 'posted_at' => now(),
            ]);

            return ['movement_id' => $movementId, 'duplicate' => false];
        });
    }
}
