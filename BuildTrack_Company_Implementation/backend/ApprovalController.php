<?php
namespace App\Http\Controllers;

use App\Modules\AccessControl\Services\ApprovalService;
use Illuminate\Http\Request;

class ApprovalController
{
    public function __construct(private ApprovalService $approvals) {}

    public function submit(Request $request, string $documentType, int $documentId)
    {
        $companyId = (int)$request->header('X-Company-ID');
        $projectId = (int)$request->header('X-Project-ID');
        $this->approvals->submit($companyId, $projectId, $documentType, $documentId, (int)$request->user()->id,
            (float)$request->input('amount', 0));
        return response()->json(['state' => 'submitted']);
    }

    public function approve(Request $request, string $documentType, int $documentId)
    {
        $companyId = (int)$request->header('X-Company-ID');
        $projectId = (int)$request->header('X-Project-ID');
        $this->approvals->approve($companyId, $projectId, $documentType, $documentId, (int)$request->user()->id,
            $request->string('reason')->toString());
        return response()->json(['state' => 'approved']);
    }

    public function reject(Request $request, string $documentType, int $documentId)
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->approvals->reject((int)$request->header('X-Company-ID'), $documentType, $documentId,
            (int)$request->user()->id, $validated['reason']);
        return response()->json(['state' => 'rejected']);
    }

    public function post(Request $request, string $documentType, int $documentId)
    {
        $this->approvals->post((int)$request->header('X-Company-ID'), $documentType, $documentId);
        return response()->json(['state' => 'posted']);
    }
}
