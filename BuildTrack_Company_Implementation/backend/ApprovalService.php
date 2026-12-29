<?php
namespace App\Modules\AccessControl\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class ApprovalService
{
    public function submit(int $companyId, int $projectId, string $documentType, int $documentId, int $userId, float $amount = 0): void
    {
        DB::transaction(function () use ($companyId, $projectId, $documentType, $documentId, $userId, $amount) {
            $record = $this->lockRecord($companyId, $documentType, $documentId);
            if ($record && !in_array($record->state, ['draft', 'rejected'], true)) {
                throw new DomainException('Record cannot be submitted in its current state');
            }

            DB::table('approvals')->updateOrInsert(
                ['company_id' => $companyId, 'document_type' => $documentType, 'document_id' => $documentId],
                ['project_id' => $projectId, 'amount' => $amount, 'state' => 'submitted', 'submitted_by' => $userId,
                 'submitted_at' => now(), 'approved_by' => null, 'decided_at' => null]
            );
        });
    }

    public function approve(int $companyId, int $projectId, string $documentType, int $documentId, int $approverId, ?string $reason = null): void
    {
        DB::transaction(function () use ($companyId, $projectId, $documentType, $documentId, $approverId, $reason) {
            $record = $this->lockRecord($companyId, $documentType, $documentId);
            if (!$record || $record->state !== 'submitted') throw new DomainException('Record is not submitted');
            if ((int)$record->submitted_by === $approverId) {
                $allowed = DB::table('approval_exceptions')
                    ->where('company_id', $companyId)
                    ->where('document_type', $documentType)
                    ->where(fn($q) => $q->whereNull('project_id')->orWhere('project_id', $projectId))
                    ->where('maker_user_id', $approverId)
                    ->where(fn($q) => $q->whereNull('approver_user_id')->orWhere('approver_user_id', $approverId))
                    ->where('is_active', 1)->where('expires_at', '>', now())->exists();
                if (!$allowed) throw new DomainException('Maker-checker: self approval is forbidden');
            }

            $matrix = DB::table('approval_matrices')
                ->join('roles', 'roles.id', '=', 'approval_matrices.approver_role_id')
                ->join('company_users', 'company_users.role_id', '=', 'roles.id')
                ->where('approval_matrices.company_id', $companyId)
                ->where('approval_matrices.document_type', $documentType)
                ->where('approval_matrices.min_amount', '<=', $record->amount)
                ->where(fn($q) => $q->whereNull('approval_matrices.max_amount')->orWhere('approval_matrices.max_amount', '>=', $record->amount))
                ->where('approval_matrices.is_active', 1)
                ->where(fn($q) => $q->whereNull('approval_matrices.project_id')->orWhere('approval_matrices.project_id', $projectId))
                ->where('company_users.company_id', $companyId)
                ->where('company_users.user_id', $approverId)
                ->exists();

            $delegated = DB::table('approval_delegations')
                ->where('company_id', $companyId)
                ->where('delegate_user_id', $approverId)
                ->where(fn($q) => $q->whereNull('project_id')->orWhere('project_id', $projectId))
                ->where(fn($q) => $q->whereNull('document_type')->orWhere('document_type', $documentType))
                ->where('is_active', 1)
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>', now())
                ->exists();

            if (!$matrix && !$delegated) throw new DomainException('Approver is not authorized by the approval matrix');

            DB::table('approvals')->where('id', $record->id)->update([
                'state' => 'approved', 'approved_by' => $approverId,
                'decided_at' => now(), 'rejection_reason' => $reason,
            ]);
        });
    }

    public function reject(int $companyId, string $documentType, int $documentId, int $approverId, string $reason): void
    {
        DB::transaction(function () use ($companyId, $documentType, $documentId, $approverId, $reason) {
            $record = $this->lockRecord($companyId, $documentType, $documentId);
            if (!$record || $record->state !== 'submitted') throw new DomainException('Record is not submitted');
            DB::table('approvals')->where('id', $record->id)->update([
                'state' => 'rejected', 'approved_by' => $approverId,
                'decided_at' => now(), 'rejection_reason' => $reason,
            ]);
        });
    }

    public function post(int $companyId, string $documentType, int $documentId): void
    {
        DB::transaction(function () use ($companyId, $documentType, $documentId) {
            $record = $this->lockRecord($companyId, $documentType, $documentId);
            if (!$record || $record->state !== 'approved') throw new DomainException('Record must be approved before posting');
            DB::table('approvals')->where('id', $record->id)->update(['state' => 'posted', 'posted_at' => now()]);
        });
    }

    public function assertMutable(int $companyId, string $documentType, int $documentId): void
    {
        $record = $this->lockRecord($companyId, $documentType, $documentId);
        if ($record && in_array($record->state, ['approved', 'posted', 'closed', 'cancelled'], true)) {
            throw new DomainException('Approved or posted records cannot be edited or deleted');
        }
    }

    private function lockRecord(int $companyId, string $documentType, int $documentId)
    {
        return DB::table('approvals')->where('company_id', $companyId)
            ->where('document_type', $documentType)->where('document_id', $documentId)
            ->lockForUpdate()->first();
    }
}
