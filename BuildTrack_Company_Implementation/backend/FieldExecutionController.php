<?php
namespace App\Http\Controllers;

use App\Modules\FieldExecution\Services\FieldExecutionService;
use Illuminate\Http\Request;

class FieldExecutionController
{
    public function __construct(private FieldExecutionService $field) {}

    public function storeDpr(Request $request, int $project)
    {
        $validated=$request->validate([
            'work_date'=>['required','date'],'shift'=>['required','string','max:30'],'weather'=>['nullable','string','max:100'],'remarks'=>['nullable','string'],'site_id'=>['nullable','integer'],'idempotency_key'=>['nullable','string','max:100'],
            'labour'=>['nullable','array'],'equipment'=>['nullable','array'],'activities'=>['nullable','array'],
        ]);
        $id=$this->field->createDpr((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated);
        return response()->json(['dpr_id'=>$id],201);
    }

    public function submitDpr(Request $request, int $dpr)
    {
        $this->field->submitDpr((int)$request->header('X-Company-ID'),$dpr,(int)$request->user()->id);
        return response()->json(['state'=>'submitted']);
    }

    public function reviewDpr(Request $request, int $dpr)
    {
        $validated=$request->validate(['decision'=>['required','in:approved,returned'],'comments'=>['nullable','string','max:500']]);
        $this->field->reviewDpr((int)$request->header('X-Company-ID'),$dpr,(int)$request->user()->id,$validated['decision'],$validated['comments']??null);
        return response()->json(['state'=>$validated['decision']]);
    }

    public function storeMeasurement(Request $request, int $project)
    {
        $validated=$request->validate([
            'line_code'=>['required','string','max:40'],'description'=>['required','string','max:255'],'location'=>['nullable','string','max:255'],'measurement_date'=>['required','date'],
            'length'=>['nullable','numeric','min:0'],'width'=>['nullable','numeric','min:0'],'height'=>['nullable','numeric','min:0'],'count_value'=>['nullable','numeric','min:0'],
            'manual_quantity'=>['nullable','numeric','min:0'],'manual_reason'=>['nullable','string','max:255'],'idempotency_key'=>['nullable','string','max:100'],
            'work_package_id'=>['nullable','integer'],'task_id'=>['nullable','integer'],'boq_item_id'=>['nullable','integer'],'evidence'=>['nullable','array'],
        ]);
        $id=$this->field->submitMeasurement((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated);
        return response()->json(['measurement_id'=>$id,'state'=>'submitted'],201);
    }

    public function approveMeasurement(Request $request, int $measurement)
    {
        $this->field->approveMeasurement((int)$request->header('X-Company-ID'),$measurement,(int)$request->user()->id);
        return response()->json(['state'=>'approved']);
    }

    public function reviseMeasurement(Request $request, int $project, int $measurement)
    {
        $validated=$request->validate([
            'line_code'=>['required','string','max:40'],'description'=>['required','string','max:255'],'measurement_date'=>['required','date'],
            'length'=>['nullable','numeric','min:0'],'width'=>['nullable','numeric','min:0'],'height'=>['nullable','numeric','min:0'],'count_value'=>['nullable','numeric','min:0'],
            'manual_quantity'=>['nullable','numeric','min:0'],'manual_reason'=>['nullable','string','max:255'],'idempotency_key'=>['nullable','string','max:100'],
        ]);
        $id=$this->field->reviseMeasurement((int)$request->header('X-Company-ID'),$project,$measurement,(int)$request->user()->id,$validated);
        return response()->json(['revision_measurement_id'=>$id,'state'=>'submitted'],201);
    }

    public function issue(Request $request, int $project)
    {
        $validated=$request->validate(['type'=>['required','in:issue,rfi'],'subject'=>['required','string','max:255'],'category'=>['required','string','max:80'],'priority'=>['nullable','in:low,normal,high,critical'],'owner_user_id'=>['nullable','integer'],'due_date'=>['nullable','date']]);
        $id=$this->field->createIssue((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated);
        return response()->json(['issue_id'=>$id,'state'=>'open'],201);
    }

    public function resolveIssue(Request $request, int $issue)
    {
        $validated=$request->validate(['response'=>['required','string'],'closure_evidence'=>['required','string','max:500']]);
        $this->field->resolveIssue((int)$request->header('X-Company-ID'),$issue,(int)$request->user()->id,$validated);
        return response()->json(['state'=>'closed']);
    }
}
