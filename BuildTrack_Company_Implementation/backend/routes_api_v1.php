<?php
// routes/api_v1.php (prefix /api/v1, auth:sanctum, tenant + project scoping in policies)
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('projects/{project}/dashboard', [DashboardController::class, 'project'])
        ->middleware('rbac-project:dashboard,view');
    Route::post('purchase-orders/{po}/submit', [PurchaseOrderController::class, 'submit'])
        ->middleware(['rbac-project:procurement,submit', 'throttle:posting']);

    Route::middleware(['throttle:posting', 'rbac-project:inventory,post'])->group(function () {
        Route::post('grns/{grn}/post', [GrnController::class, 'post']);
        Route::post('stock-issues/{issue}/post', [StockIssueController::class, 'post']);
    });

    Route::post('payments', [PaymentController::class, 'store'])
        ->middleware(['rbac-project:finance,create', 'throttle:posting']);
    Route::post('approvals/{documentType}/{documentId}/submit', [ApprovalController::class, 'submit'])
        ->middleware(['rbac-project:approvals,submit', 'throttle:posting']);
    Route::post('approvals/{documentType}/{documentId}/approve', [ApprovalController::class, 'approve'])
        ->middleware(['rbac-project:approvals,approve', 'throttle:posting']);
    Route::post('approvals/{documentType}/{documentId}/reject', [ApprovalController::class, 'reject'])
        ->middleware(['rbac-project:approvals,reject', 'throttle:posting']);
    Route::post('approvals/{documentType}/{documentId}/post', [ApprovalController::class, 'post'])
        ->middleware(['rbac-project:approvals,post', 'throttle:posting']);

    Route::get('projects', [ProjectController::class, 'index'])->middleware('rbac-project:projects,view');
    Route::post('projects', [ProjectController::class, 'store'])->middleware('rbac-project:projects,create');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->middleware('rbac-project:projects,view');
    Route::match(['put', 'patch'], 'projects/{project}', [ProjectController::class, 'update'])->middleware('rbac-project:projects,update');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->middleware('rbac-project:projects,cancel');
    Route::get('dashboard', [DashboardController::class, 'company'])
        ->middleware('rbac-project:dashboard,view');

    Route::post('projects/{project}/lifecycle', [ProjectScheduleController::class, 'transition'])->middleware('rbac-project:projects,update');
    Route::post('projects/{project}/tasks', [ProjectScheduleController::class, 'storeTask'])->middleware('rbac-project:dpr,create');
    Route::post('projects/{project}/dependencies', [ProjectScheduleController::class, 'dependency'])->middleware('rbac-project:dpr,update');
    Route::post('projects/{project}/baselines', [ProjectScheduleController::class, 'baseline'])->middleware('rbac-project:dpr,approve');
    Route::post('projects/{project}/tasks/{task}/progress', [ProjectScheduleController::class, 'progress'])->middleware('rbac-project:dpr,submit');
    Route::post('projects/{project}/progress/{entry}/approve', [ProjectScheduleController::class, 'approveProgress'])->middleware('rbac-project:dpr,approve');
    Route::get('projects/{project}/schedule-summary', [ProjectScheduleController::class, 'summary'])->middleware('rbac-project:dpr,view');
    Route::post('projects/{project}/schedule/revise', [ProjectScheduleController::class, 'revise'])->middleware('rbac-project:dpr,approve');
    Route::get('projects/{project}/schedule/overdue', [ProjectScheduleController::class, 'overdue'])->middleware('rbac-project:dpr,view');

    Route::post('projects/{project}/dprs', [FieldExecutionController::class, 'storeDpr'])->middleware('rbac-project:dpr,create');
    Route::post('dprs/{dpr}/submit', [FieldExecutionController::class, 'submitDpr'])->middleware('rbac-project:dpr,submit');
    Route::post('dprs/{dpr}/review', [FieldExecutionController::class, 'reviewDpr'])->middleware('rbac-project:dpr,approve');

    Route::post('projects/{project}/measurements', [FieldExecutionController::class, 'storeMeasurement'])->middleware('rbac-project:dpr,submit');
    Route::post('measurements/{measurement}/approve', [FieldExecutionController::class, 'approveMeasurement'])->middleware('rbac-project:dpr,approve');
    Route::post('projects/{project}/measurements/{measurement}/revise', [FieldExecutionController::class, 'reviseMeasurement'])->middleware('rbac-project:dpr,submit');

    Route::post('projects/{project}/issues', [FieldExecutionController::class, 'issue'])->middleware('rbac-project:dpr,create');
    Route::post('issues/{issue}/resolve', [FieldExecutionController::class, 'resolveIssue'])->middleware('rbac-project:dpr,approve');

    Route::post('projects/{project}/estimates', [BudgetControlController::class, 'estimate'])->middleware('rbac-project:projects,create');
    Route::post('estimates/{estimate}/boq-lines', [BudgetControlController::class, 'boqLine'])->middleware('rbac-project:projects,update');
    Route::post('estimates/{estimate}/approve', [BudgetControlController::class, 'approveEstimate'])->middleware('rbac-project:projects,approve');
    Route::post('projects/{project}/estimates/{estimate}/revise', [BudgetControlController::class, 'reviseEstimate'])->middleware('rbac-project:projects,update');
    Route::post('projects/{project}/budgets', [BudgetControlController::class, 'budget'])->middleware('rbac-project:projects,update');
    Route::post('projects/{project}/variations', [BudgetControlController::class, 'variation'])->middleware('rbac-project:projects,create');
    Route::post('variations/{variation}/submit', [BudgetControlController::class, 'submitVariation'])->middleware('rbac-project:projects,submit');
    Route::post('variations/{variation}/approve', [BudgetControlController::class, 'approveVariation'])->middleware('rbac-project:projects,approve');
    Route::post('projects/{project}/purchase-requests/check', [BudgetControlController::class, 'purchaseCheck'])->middleware('rbac-project:procurement,create');
    Route::post('projects/{project}/purchase-orders', [BudgetControlController::class, 'purchase'])->middleware('rbac-project:procurement,create');
    Route::get('projects/{project}/budget-metrics', [BudgetControlController::class, 'metrics'])->middleware('rbac-project:dashboard,view');

    Route::post('grns/{grn}/approve', [ProcurementInventoryController::class, 'approveGrn'])->middleware(['rbac-project:inventory,post', 'throttle:posting']);
    Route::post('projects/{project}/stock/issues', [ProcurementInventoryController::class, 'issue'])->middleware(['rbac-project:inventory,post', 'throttle:posting']);
    Route::post('projects/{project}/stock/transfers', [ProcurementInventoryController::class, 'dispatch'])->middleware(['rbac-project:inventory,update', 'throttle:posting']);
    Route::post('stock/transfers/{transfer}/receive', [ProcurementInventoryController::class, 'receive'])->middleware(['rbac-project:inventory,update', 'throttle:posting']);
    Route::post('stock/movements/{movement}/reverse', [ProcurementInventoryController::class, 'reverse'])->middleware(['rbac-project:inventory,post', 'throttle:posting']);
    Route::get('stock/low', [ProcurementInventoryController::class, 'lowStock'])->middleware('rbac-project:inventory,view');

    Route::post('projects/{project}/attendance', [LabourEquipmentController::class, 'attendance'])->middleware('rbac-project:dpr,create');
    Route::post('attendance/{sheet}/submit', [LabourEquipmentController::class, 'submitAttendance'])->middleware('rbac-project:dpr,submit');
    Route::post('attendance/{sheet}/approve', [LabourEquipmentController::class, 'approveAttendance'])->middleware('rbac-project:dpr,approve');
    Route::post('projects/{project}/equipment/allocate', [LabourEquipmentController::class, 'allocateEquipment'])->middleware('rbac-project:projects,update');
    Route::post('projects/{project}/equipment/expenses', [LabourEquipmentController::class, 'equipmentExpense'])->middleware('rbac-project:finance,create');
    Route::post('projects/{project}/work-orders', [LabourEquipmentController::class, 'workOrder'])->middleware('rbac-project:procurement,create');
    Route::post('work-orders/{workOrder}/approve', [LabourEquipmentController::class, 'approveWorkOrder'])->middleware('rbac-project:procurement,approve');

    Route::post('projects/{project}/ra-bills', [ProjectFinanceController::class, 'raBill'])->middleware(['rbac-project:billing,create', 'throttle:posting']);
    Route::post('ra-bills/{bill}/approve', [ProjectFinanceController::class, 'approveRaBill'])->middleware(['rbac-project:billing,approve', 'throttle:posting']);
    Route::post('projects/{project}/client-invoices', [ProjectFinanceController::class, 'clientInvoice'])->middleware(['rbac-project:finance,create', 'throttle:posting']);
    Route::post('projects/{project}/invoices/{invoice}/receipts', [ProjectFinanceController::class, 'receipt'])->middleware(['rbac-project:finance,create', 'throttle:posting']);
    Route::post('receipts/{receipt}/reverse', [ProjectFinanceController::class, 'reverseReceipt'])->middleware(['rbac-project:finance,post', 'throttle:posting']);
    Route::post('projects/{project}/expenses', [ProjectFinanceController::class, 'expense'])->middleware(['rbac-project:finance,create', 'throttle:posting']);
    Route::get('projects/{project}/profitability', [ProjectFinanceController::class, 'profitability'])->middleware('rbac-project:finance,view');

    Route::post('projects/{project}/inspections', [QualityDocumentController::class, 'inspection'])->middleware('rbac-project:quality,create');
    Route::post('inspections/{inspection}/approve', [QualityDocumentController::class, 'approveInspection'])->middleware('rbac-project:quality,approve');
    Route::post('defects/{defect}/rectify', [QualityDocumentController::class, 'rectify'])->middleware('rbac-project:quality,create');
    Route::post('defects/{defect}/close', [QualityDocumentController::class, 'closeDefect'])->middleware('rbac-project:quality,approve');
    Route::post('projects/{project}/safety', [QualityDocumentController::class, 'safety'])->middleware('rbac-project:quality,create');
    Route::post('projects/{project}/documents', [QualityDocumentController::class, 'document'])->middleware('rbac-project:documents,create');
    Route::post('documents/{document}/download', [QualityDocumentController::class, 'download'])->middleware('rbac-project:documents,view');
    Route::get('reports', [ReportController::class, 'view'])->middleware('rbac-project:reports,view');
    Route::post('reports/export', [ReportController::class, 'export'])->middleware('rbac-project:reports,export');
});
