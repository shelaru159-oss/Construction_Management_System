<?php
namespace App\Modules\ProjectSchedule\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class ProjectScheduleService
{
    public function transitionProject(int $companyId, int $projectId, int $actorId, string $toStatus, ?string $reason = null): void
    {
        DB::transaction(function () use ($companyId, $projectId, $actorId, $toStatus, $reason) {
            $project = DB::table('projects')->where('company_id',$companyId)->where('id',$projectId)->lockForUpdate()->first();
            if (!$project) throw new DomainException('Project not found');
            $allowed = [
                'draft' => ['planned','cancelled'],
                'planned' => ['active','on_hold','cancelled'],
                'active' => ['on_hold','completed','cancelled'],
                'on_hold' => ['active','completed','cancelled'],
                'completed' => ['closed','cancelled'],
                'closed' => [], 'cancelled' => [],
            ];
            if (!isset($allowed[$project->status]) || !in_array($toStatus,$allowed[$project->status],true)) {
                throw new DomainException("Invalid project lifecycle transition: {$project->status} -> {$toStatus}");
            }
            if ($toStatus === 'cancelled' && trim((string)$reason)==='') throw new DomainException('Cancellation reason is required');
            if ($toStatus === 'closed') {
                $pending = DB::table('approvals')->where('company_id',$companyId)->where('project_id',$projectId)
                    ->whereNotIn('state',['closed','cancelled','rejected'])->exists();
                if ($pending) throw new DomainException('Pending bills, stock or work records must be resolved before closure');
            }
            DB::table('project_change_logs')->insert([
                'company_id'=>$companyId,'project_id'=>$projectId,'actor_id'=>$actorId,'action'=>'lifecycle_change',
                'before_json'=>json_encode(['status'=>$project->status]),
                'after_json'=>json_encode(['status'=>$toStatus]),'reason'=>$reason,'created_at'=>now(),
            ]);
            DB::table('projects')->where('id',$projectId)->update([
                'status'=>$toStatus,
                'cancel_reason'=>$toStatus==='cancelled'?$reason:null,
                'cancelled_at'=>$toStatus==='cancelled'?now():null,
                'closure_approved_at'=>$toStatus==='closed'?now():null,
                'closure_approved_by'=>$toStatus==='closed'?$actorId:null,
                'updated_at'=>now(),
            ]);
        });
    }

    public function createTask(int $companyId,int $projectId,array $data): int
    {
        if (!isset($data['planned_start'],$data['planned_end'])) throw new DomainException('Planned start and end are required');
        if ($data['planned_end'] < $data['planned_start']) throw new DomainException('Invalid planned dates');
        $progress=(float)($data['progress_percent'] ?? 0);
        if ($progress<0 || $progress>100) throw new DomainException('Progress must be between 0 and 100');
        if (!empty($data['owner_user_id'])) {
            $assigned=DB::table('project_members')->where('company_id',$companyId)->where('project_id',$projectId)
                ->where('user_id',(int)$data['owner_user_id'])->exists();
            if (!$assigned) throw new DomainException('Task owner must be assigned to the project');
        }
        return (int)DB::table('schedule_tasks')->insertGetId(array_merge($data,[
            'company_id'=>$companyId,'project_id'=>$projectId,'progress_percent'=>$progress,
        ]));
    }

    public function addDependency(int $companyId,int $projectId,int $predecessorId,int $successorId,string $type='finish_to_start',int $lag=0): int
    {
        if ($predecessorId===$successorId) throw new DomainException('Self dependency is not allowed');
        if ($this->createsCycle($companyId,$projectId,$successorId,$predecessorId)) throw new DomainException('Circular dependency is not allowed');
        return (int)DB::table('schedule_dependencies')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'predecessor_task_id'=>$predecessorId,
            'successor_task_id'=>$successorId,'dependency_type'=>$type,'lag_days'=>$lag,
        ]);
    }

    private function createsCycle(int $companyId,int $projectId,int $startTaskId,int $targetTaskId): bool
    {
        $visited=[]; $stack=[$startTaskId];
        while ($stack) {
            $current=array_pop($stack);
            if ($current==$targetTaskId) return true;
            if (isset($visited[$current])) continue;
            $visited[$current]=true;
            $next=DB::table('schedule_dependencies')->where('company_id',$companyId)->where('project_id',$projectId)
                ->where('predecessor_task_id',$current)->pluck('successor_task_id')->all();
            foreach ($next as $taskId) $stack[]=$taskId;
        }
        return false;
    }

    public function freezeBaseline(int $companyId,int $projectId,int $actorId,string $name,?string $reason=null): int
    {
        return (int)DB::transaction(function () use ($companyId,$projectId,$actorId,$name,$reason) {
            $version=(int)DB::table('schedule_baselines')->where('company_id',$companyId)->where('project_id',$projectId)->max('version_no')+1;
            DB::table('schedule_baselines')->where('project_id',$projectId)->update(['is_current'=>0]);
            $baselineId=(int)DB::table('schedule_baselines')->insertGetId([
                'company_id'=>$companyId,'project_id'=>$projectId,'version_no'=>$version,'name'=>$name,
                'change_reason'=>$reason,'approved_by'=>$actorId,'approved_at'=>now(),
                'is_current'=>1,'created_by'=>$actorId,'created_at'=>now(),
            ]);
            $tasks=DB::table('schedule_tasks')->where('company_id',$companyId)->where('project_id',$projectId)->get();
            foreach ($tasks as $task) {
                DB::table('schedule_baseline_tasks')->insert([
                    'baseline_id'=>$baselineId,'task_id'=>$task->id,'planned_start'=>$task->planned_start,
                    'planned_end'=>$task->planned_end,'planned_quantity'=>$task->planned_quantity,'weight'=>$task->weight,
                ]);
            }
            return $baselineId;
        });
    }

    public function submitProgress(int $companyId,int $projectId,int $taskId,int $userId,array $data): int
    {
        $task=DB::table('schedule_tasks')->where('company_id',$companyId)->where('project_id',$projectId)->where('id',$taskId)->first();
        if (!$task) throw new DomainException('Task not found');
        $completed=(float)($data['completed_quantity'] ?? 0);
        $manual=(float)($data['progress_percent'] ?? 0);
        if ($task->task_type==='measurable') {
            if ($task->planned_quantity===null || (float)$task->planned_quantity<=0) throw new DomainException('Approved planned quantity is required');
            $manual=$completed/(float)$task->planned_quantity*100;
        }
        if ($manual<0 || $manual>100) throw new DomainException('Progress must be between 0 and 100');
        if ($task->task_type==='non_measurable' && empty($data['evidence_url'])) throw new DomainException('Evidence is required for non-measurable progress');
        return (int)DB::table('progress_entries')->insertGetId([
            'company_id'=>$companyId,'project_id'=>$projectId,'task_id'=>$taskId,
            'entry_type'=>$task->task_type==='measurable'?'measurable':'non_measurable',
            'completed_quantity'=>$task->task_type==='measurable'?$completed:null,
            'progress_percent'=>$manual,'evidence_url'=>$data['evidence_url']??null,
            'entry_date'=>$data['entry_date']??now()->toDateString(),
            'state'=>'submitted','submitted_by'=>$userId,'submitted_at'=>now(),
        ]);
    }

    public function approveProgress(int $companyId,int $entryId,int $approverId): void
    {
        DB::transaction(function () use ($companyId,$entryId,$approverId) {
            $entry=DB::table('progress_entries')->where('company_id',$companyId)->where('id',$entryId)->lockForUpdate()->first();
            if (!$entry || $entry->state!== 'submitted') throw new DomainException('Progress entry is not submitted');
            if ((int)$entry->submitted_by===$approverId) throw new DomainException('Maker-checker: self approval is forbidden');
            DB::table('progress_entries')->where('id',$entryId)->update(['state'=>'approved','approved_by'=>$approverId,'approved_at'=>now()]);
            $taskUpdate = ['progress_percent' => $entry->progress_percent];
            if ($entry->completed_quantity !== null) {
                $taskUpdate['completed_quantity'] = $entry->completed_quantity;
            }
            if ((float)$entry->progress_percent >= 100) {
                $taskUpdate['status'] = 'completed';
            }
            DB::table('schedule_tasks')->where('id',$entry->task_id)->update($taskUpdate);
        });
    }

    public function weightedProgress(int $companyId,int $projectId): float
    {
        $tasks=DB::table('schedule_tasks')->where('company_id',$companyId)->where('project_id',$projectId)->where('status','!=','cancelled')->get();
        $weightTotal=(float)$tasks->sum('weight');
        if ($weightTotal<=0) return 0.0;
        $weighted=(float)$tasks->sum(fn($task)=>(float)$task->weight*(float)$task->progress_percent/100);
        return round($weighted/$weightTotal*100,2);
    }

    public function blockedDependencies(int $companyId,int $projectId): array
    {
        return DB::table('schedule_dependencies as d')
            ->join('schedule_tasks as predecessor','predecessor.id','=','d.predecessor_task_id')
            ->join('schedule_tasks as successor','successor.id','=','d.successor_task_id')
            ->where('d.company_id',$companyId)->where('d.project_id',$projectId)
            ->where('predecessor.status','!=','completed')->where('successor.status','!=','cancelled')
            ->select('d.*','predecessor.name as predecessor_name','successor.name as successor_name')->get()->all();
    }

    public function overdueTasks(int $companyId, int $projectId): array
    {
        return DB::table('schedule_tasks')
            ->where('company_id', $companyId)
            ->where('project_id', $projectId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereDate('planned_end', '<', now()->toDateString())
            ->orderBy('planned_end')
            ->get()->all();
    }

    public function reviseSchedule(int $companyId, int $projectId, int $actorId, string $name, string $reason): int
    {
        if (trim($reason) === '') throw new DomainException('Schedule revision reason is required');
        $baselineId = $this->freezeBaseline($companyId, $projectId, $actorId, $name, $reason);
        DB::table('project_change_logs')->insert([
            'company_id' => $companyId,
            'project_id' => $projectId,
            'actor_id' => $actorId,
            'action' => 'schedule_revision',
            'reason' => $reason,
            'after_json' => json_encode(['baseline_id' => $baselineId]),
            'created_at' => now(),
        ]);
        return $baselineId;
    }
}
