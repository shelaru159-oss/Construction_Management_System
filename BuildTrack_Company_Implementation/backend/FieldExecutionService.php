<?php
namespace App\Modules\FieldExecution\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class FieldExecutionService
{
    public function createDpr(int $companyId, int $projectId, int $actorId, array $data): int
    {
        $key = trim((string)($data['idempotency_key'] ?? ''));
        if ($key !== '') {
            $existing = DB::table('dprs')->where('company_id', $companyId)->where('idempotency_key', $key)->first();
            if ($existing) return (int)$existing->id;
        }

        $siteId = $data['site_id'] ?? null;
        $duplicate = DB::table('dprs')->where('company_id', $companyId)->where('project_id', $projectId)
            ->where('work_date', $data['work_date'])->where('shift', $data['shift'])
            ->where(function ($q) use ($siteId) {
                if ($siteId === null) $q->whereNull('site_id'); else $q->where('site_id', $siteId);
            })->whereNotIn('state', ['cancelled'])->exists();
        if ($duplicate) throw new DomainException('Duplicate DPR for the same site, date and shift');

        $activities = $data['activities'] ?? [];
        foreach ($activities as $activity) {
            if (!empty($activity['work_package_id'])) {
                $approved = DB::table('work_packages')->where('company_id', $companyId)
                    ->where('project_id', $projectId)->where('id', (int)$activity['work_package_id'])
                    ->where('is_active', 1)->exists();
                if (!$approved) throw new DomainException('Activity references a missing or inactive work package');
            }
        }

        return DB::transaction(function () use ($companyId, $projectId, $actorId, $data, $activities, $key) {
            $dprId = (int)DB::table('dprs')->insertGetId([
                'company_id' => $companyId,
                'project_id' => $projectId,
                'site_id' => $data['site_id'] ?? null,
                'work_date' => $data['work_date'],
                'shift' => $data['shift'] ?? 'day',
                'weather' => $data['weather'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'state' => 'draft',
                'idempotency_key' => $key !== '' ? $key : null,
                'created_by' => $actorId,
                'created_at' => now(),
            ]);

            foreach ($data['labour'] ?? [] as $row) {
                DB::table('dpr_labour')->insert(['dpr_id'=>$dprId,'labour_trade_id'=>$row['labour_trade_id']??null,'trade_name'=>$row['trade_name']??null,'headcount'=>(int)($row['headcount']??0),'hours'=>(float)($row['hours']??0)]);
            }
            foreach ($data['equipment'] ?? [] as $row) {
                DB::table('dpr_equipment')->insert(['dpr_id'=>$dprId,'equipment_category_id'=>$row['equipment_category_id']??null,'equipment_name'=>$row['equipment_name']??null,'quantity'=>(float)($row['quantity']??0),'hours'=>(float)($row['hours']??0)]);
            }
            foreach ($activities as $activity) {
                DB::table('dpr_activities')->insert(['dpr_id'=>$dprId,'work_package_id'=>$activity['work_package_id']??null,'task_id'=>$activity['task_id']??null,'activity_name'=>$activity['activity_name'],'completed_quantity'=>(float)($activity['completed_quantity']??0),'unit'=>$activity['unit']??null,'delay_reason'=>$activity['delay_reason']??null,'safety_issue'=>$activity['safety_issue']??null]);
            }
            return $dprId;
        });
    }

    public function submitDpr(int $companyId, int $dprId, int $actorId): void
    {
        DB::transaction(function () use ($companyId,$dprId,$actorId) {
            $dpr=DB::table('dprs')->where('company_id',$companyId)->where('id',$dprId)->lockForUpdate()->first();
            if (!$dpr) throw new DomainException('DPR not found');
            if (!in_array($dpr->state,['draft','returned'],true)) throw new DomainException('DPR cannot be submitted');
            DB::table('dprs')->where('id',$dprId)->update(['state'=>'submitted','submitted_by'=>$actorId,'submitted_at'=>now(),'review_comments'=>null]);
        });
    }

    public function reviewDpr(int $companyId, int $dprId, int $reviewerId, string $decision, ?string $comments = null): void
    {
        DB::transaction(function () use ($companyId,$dprId,$reviewerId,$decision,$comments) {
            $dpr=DB::table('dprs')->where('company_id',$companyId)->where('id',$dprId)->lockForUpdate()->first();
            if (!$dpr || $dpr->state!== 'submitted') throw new DomainException('DPR is not submitted');
            if ($decision==='approved' && (int)$dpr->submitted_by===$reviewerId) throw new DomainException('Maker-checker: submitter cannot approve DPR');
            if (!in_array($decision,['approved','returned'],true)) throw new DomainException('Invalid review decision');
            if ($decision==='returned' && trim((string)$comments)==='') throw new DomainException('Return comments are required');
            DB::table('dprs')->where('id',$dprId)->update(['state'=>$decision,'reviewed_by'=>$reviewerId,'reviewed_at'=>now(),'review_comments'=>$comments]);
        });
    }

    public function submitMeasurement(int $companyId, int $projectId, int $actorId, array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if ($key!== '') {
            $existing=DB::table('measurement_books')->where('company_id',$companyId)->where('idempotency_key',$key)->first();
            if ($existing) return (int)$existing->id;
        }
        $length=(float)($data['length']??0); $width=(float)($data['width']??0); $height=(float)($data['height']??0); $count=(float)($data['count_value']??0);
        $manual=$data['manual_quantity']!==null ? (float)$data['manual_quantity'] : null;
        $derived=$manual!==null ? $manual : $length*$width*$height*$count;
        if ($manual!==null && trim((string)($data['manual_reason']??''))==='') throw new DomainException('Manual quantity reason is required');

        $lineCode=trim((string)($data['line_code']??''));
        if ($lineCode==='') throw new DomainException('Measurement line code is required');

        return (int)DB::transaction(function () use ($companyId,$projectId,$actorId,$data,$derived,$key) {
            $id=(int)DB::table('measurement_books')->insertGetId([
                'company_id'=>$companyId,'project_id'=>$projectId,'work_package_id'=>$data['work_package_id']??null,'task_id'=>$data['task_id']??null,'boq_item_id'=>$data['boq_item_id']??null,
                'line_code'=>$data['line_code'],'description'=>$data['description'],'location'=>$data['location']??null,'measurement_date'=>$data['measurement_date'],
                'length'=>$data['length']??null,'width'=>$data['width']??null,'height'=>$data['height']??null,'count_value'=>$data['count_value']??null,
                'manual_quantity'=>$data['manual_quantity']??null,'manual_reason'=>$data['manual_reason']??null,'derived_quantity'=>$derived,
                'executed_quantity'=>$derived,'state'=>'submitted','submitted_by'=>$actorId,
                'idempotency_key'=>$key!==''?$key:null,'created_by'=>$actorId,'created_at'=>now(),
            ]);
            foreach ($data['evidence']??[] as $file) {
                DB::table('field_evidence')->insert(['company_id'=>$companyId,'project_id'=>$projectId,'entity_type'=>'measurement','entity_id'=>$id,'file_name'=>$file['file_name'],'file_url'=>$file['file_url'],'mime_type'=>$file['mime_type']??null,'file_size'=>$file['file_size']??null,'captured_at'=>$file['captured_at']??null,'uploaded_by'=>$actorId,'created_at'=>now()]);
            }
            return $id;
        });
    }

    public function approveMeasurement(int $companyId,int $measurementId,int $approverId): void
    {
        DB::transaction(function () use ($companyId,$measurementId,$approverId) {
            $measurement=DB::table('measurement_books')->where('company_id',$companyId)->where('id',$measurementId)->lockForUpdate()->first();
            if (!$measurement || $measurement->state!== 'submitted') throw new DomainException('Measurement is not submitted');
            if ((int)$measurement->submitted_by=== $approverId) throw new DomainException('Maker-checker: submitter cannot certify measurement');
            DB::table('measurement_books')->where('id',$measurementId)->update(['state'=>'approved','certified_quantity'=>$measurement->derived_quantity,'approved_by'=>$approverId,'approved_at'=>now()]);
            if ($measurement->task_id) {
                $task=DB::table('schedule_tasks')->where('id',$measurement->task_id)->first();
                if ($task && (float)$task->planned_quantity>0) {
                    $progress=min(100,(float)$measurement->certified_quantity/(float)$task->planned_quantity*100);
                    DB::table('schedule_tasks')->where('id',$measurement->task_id)->update(['completed_quantity'=>$measurement->certified_quantity,'progress_percent'=>$progress,'status'=>$progress>=100?'completed':'in_progress']);
                }
            }
        });
    }

    public function reviseMeasurement(int $companyId,int $projectId,int $parentId,int $actorId,array $data): int
    {
        $parent=DB::table('measurement_books')->where('company_id',$companyId)->where('project_id',$projectId)->where('id',$parentId)->first();
        if (!$parent) throw new DomainException('Original measurement not found');
        $data['parent_measurement_id']=$parentId;
        $data['manual_quantity']=$data['manual_quantity']??null;
        $revision=$this->submitMeasurement($companyId,$projectId,$actorId,$data);
        DB::table('measurement_books')->where('id',$parentId)->update(['state'=>'revised']);
        return $revision;
    }

    public function createIssue(int $companyId,int $projectId,int $actorId,array $data): int
    {
        return (int)DB::table('field_issues')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'type'=>$data['type']??'issue','subject'=>$data['subject'],'category'=>$data['category'],'priority'=>$data['priority']??'normal','owner_user_id'=>$data['owner_user_id']??null,'due_date'=>$data['due_date']??null,'state'=>'open','created_by'=>$actorId,'created_at'=>now()]);
    }

    public function resolveIssue(int $companyId,int $issueId,int $actorId,array $data): void
    {
        $issue=DB::table('field_issues')->where('company_id',$companyId)->where('id',$issueId)->first();
        if (!$issue) throw new DomainException('Issue/RFI not found');
        if (trim((string)($data['response']??''))==='' || trim((string)($data['closure_evidence']??''))==='') throw new DomainException('Response and closure evidence are required');
        DB::table('field_issues')->where('id',$issueId)->update(['response'=>$data['response'],'closure_evidence'=>$data['closure_evidence'],'state'=>'closed']);
    }
}
