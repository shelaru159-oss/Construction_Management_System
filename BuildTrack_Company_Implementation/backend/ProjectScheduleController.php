<?php
namespace App\Http\Controllers;

use App\Modules\ProjectSchedule\Services\ProjectScheduleService;
use Illuminate\Http\Request;

class ProjectScheduleController
{
    public function __construct(private ProjectScheduleService $schedule) {}

    public function transition(Request $request, int $project)
    {
        $validated=$request->validate(['status'=>['required','string'],'reason'=>['nullable','string','max:255']]);
        $this->schedule->transitionProject((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated['status'],$validated['reason']??null);
        return response()->json(['status'=>$validated['status']]);
    }

    public function storeTask(Request $request, int $project)
    {
        $validated=$request->validate([
            'code'=>['required','string','max:40'],'name'=>['required','string','max:180'],
            'work_package_id'=>['nullable','integer'],'owner_user_id'=>['nullable','integer'],
            'priority'=>['nullable','in:low,normal,high,critical'],'task_type'=>['required','in:measurable,non_measurable,milestone'],
            'planned_start'=>['required','date'],'planned_end'=>['required','date','after_or_equal:planned_start'],
            'planned_quantity'=>['nullable','numeric','min:0'],'completed_quantity'=>['nullable','numeric','min:0'],
            'progress_percent'=>['nullable','numeric','between:0,100'],'weight'=>['nullable','numeric','min:0'],
        ]);
        $id=$this->schedule->createTask((int)$request->header('X-Company-ID'),$project,$validated);
        return response()->json(['id'=>$id,'state'=>'draft'],201);
    }

    public function dependency(Request $request, int $project)
    {
        $validated=$request->validate([
            'predecessor_task_id'=>['required','integer'],'successor_task_id'=>['required','integer'],
            'dependency_type'=>['nullable','in:finish_to_start,start_to_start,finish_to_finish,start_to_finish'],
            'lag_days'=>['nullable','integer'],
        ]);
        $id=$this->schedule->addDependency((int)$request->header('X-Company-ID'),$project,
            (int)$validated['predecessor_task_id'],(int)$validated['successor_task_id'],
            $validated['dependency_type']??'finish_to_start',(int)($validated['lag_days']??0));
        return response()->json(['id'=>$id],201);
    }

    public function baseline(Request $request, int $project)
    {
        $validated=$request->validate(['name'=>['required','string','max:150'],'reason'=>['nullable','string','max:255']]);
        $id=$this->schedule->freezeBaseline((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$validated['name'],$validated['reason']??null);
        return response()->json(['baseline_id'=>$id,'is_current'=>true],201);
    }

    public function progress(Request $request, int $project, int $task)
    {
        $validated=$request->validate([
            'completed_quantity'=>['nullable','numeric','min:0'],'progress_percent'=>['nullable','numeric','between:0,100'],
            'evidence_url'=>['nullable','url','max:500'],'entry_date'=>['required','date'],
        ]);
        $id=$this->schedule->submitProgress((int)$request->header('X-Company-ID'),$project,$task,(int)$request->user()->id,$validated);
        return response()->json(['progress_entry_id'=>$id,'state'=>'submitted'],201);
    }

    public function approveProgress(Request $request, int $project, int $entry)
    {
        $this->schedule->approveProgress((int)$request->header('X-Company-ID'),$entry,(int)$request->user()->id);
        return response()->json(['state'=>'approved']);
    }

    public function summary(Request $request, int $project)
    {
        $companyId=(int)$request->header('X-Company-ID');
        return response()->json([
            'weighted_progress'=>$this->schedule->weightedProgress($companyId,$project),
            'blocked_dependencies'=>$this->schedule->blockedDependencies($companyId,$project),
            'overdue_tasks'=>$this->schedule->overdueTasks($companyId,$project),
        ]);
    }

    public function revise(Request $request, int $project)
    {
        $validated = $request->validate([
            'name' => ['required','string','max:150'],
            'reason' => ['required','string','max:255'],
        ]);
        $id = $this->schedule->reviseSchedule((int)$request->header('X-Company-ID'), $project,
            (int)$request->user()->id, $validated['name'], $validated['reason']);
        return response()->json(['baseline_id' => $id, 'revision' => true], 201);
    }

    public function overdue(Request $request, int $project)
    {
        return response()->json([
            'tasks' => $this->schedule->overdueTasks((int)$request->header('X-Company-ID'), $project),
        ]);
    }
}
