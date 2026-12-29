<?php
namespace App\Modules\QualityDocument\Services;

use Illuminate\Support\Facades\DB;
use DomainException;

class QualityDocumentService
{
    public function submitInspection(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $key=trim((string)($data['idempotency_key']??''));
        if($key!== ''){ $existing=DB::table('inspections')->where('company_id',$companyId)->where('idempotency_key',$key)->first(); if($existing)return (int)$existing->id; }
        $failed=false;
        $inspectionId=(int)DB::transaction(function() use($companyId,$projectId,$actorId,$data,$key,&$failed){
            $inspectionId=(int)DB::table('inspections')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'work_package_id'=>$data['work_package_id']??null,'template_id'=>$data['template_id']??null,'location'=>$data['location']??null,'inspection_date'=>$data['inspection_date'],'inspector_user_id'=>$actorId,'outcome'=>'draft','remarks'=>$data['remarks']??null,'idempotency_key'=>$key!==''?$key:null,'submitted_by'=>$actorId,'created_at'=>now()]);
            foreach($data['results']??[] as $result){
                $failed=$failed||$result['result']==='fail';
                DB::table('inspection_results')->insert(['inspection_id'=>$inspectionId,'template_item_id'=>$result['template_item_id']??null,'item_text'=>$result['item_text'],'result'=>$result['result'],'remarks'=>$result['remarks']??null]);
            }
            DB::table('inspections')->where('id',$inspectionId)->update(['outcome'=>$failed?'failed':'passed']);
            if($failed){
                $defectId=(int)DB::table('defects')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'inspection_id'=>$inspectionId,'title'=>'Inspection defect - '.$data['location'],'severity'=>'high','owner_user_id'=>$data['owner_user_id']??null,'deadline'=>$data['deadline']??null,'state'=>'open','rectification_notes'=>null]);
                $this->notify($companyId,$projectId,$data['owner_user_id']??null,'defect','Failed inspection defect','A failed inspection created an actionable defect.',"defects/$defectId",'defect',$defectId);
            }
            return $inspectionId;
        });
        return $inspectionId;
    }

    public function approveInspection(int $companyId,int $inspectionId,int $approverId): void
    {
        $inspection=DB::table('inspections')->where('company_id',$companyId)->where('id',$inspectionId)->first();
        if(!$inspection)throw new DomainException('Inspection not found');
        if((int)$inspection->submitted_by=== $approverId)throw new DomainException('Maker-checker: submitter cannot approve inspection');
        DB::table('inspections')->where('id',$inspectionId)->update(['outcome'=>'approved','approved_by'=>$approverId,'approved_at'=>now()]);
    }

    public function rectifyDefect(int $companyId,int $defectId,string $notes): void
    {
        if(trim($notes)==='')throw new DomainException('Rectification notes are required');
        DB::table('defects')->where('company_id',$companyId)->where('id',$defectId)->update(['state'=>'in_rectification','rectification_notes'=>$notes]);
    }

    public function reinspectAndClose(int $companyId,int $defectId,string $notes): void
    {
        if(trim($notes)==='')throw new DomainException('Reinspection notes are required');
        DB::table('defects')->where('company_id',$companyId)->where('id',$defectId)->update(['state'=>'closed','reinspection_notes'=>$notes,'closed_at'=>now()]);
    }

    public function createSafetyRecord(int $companyId,int $projectId,int $actorId,array $data): int
    {
        $id=(int)DB::table('safety_observations')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'type'=>$data['type'],'subject'=>$data['subject'],'details'=>$data['details']??null,'severity'=>$data['severity']??'medium','is_sensitive'=>$data['is_sensitive']??0,'owner_user_id'=>$data['owner_user_id']??null,'state'=>'open','created_by'=>$actorId,'created_at'=>now()]);
        if(!empty($data['is_sensitive'])){
            DB::table('notifications')->insert(['company_id'=>$companyId,'user_id'=>$data['owner_user_id']??null,'project_id'=>$projectId,'type'=>'sensitive_safety','title'=>'Sensitive safety record','message'=>'A sensitive safety record requires authorized review.','action_url'=>"safety/$id",'source_type'=>'safety','source_id'=>$id,'dedup_key'=>'safety-'.$id,'delivery_state'=>'pending','created_at'=>now()]);
        }
        return $id;
    }

    public function uploadDocument(int $companyId,int $projectId,?int $actorId,array $data): int
    {
        $allowed=['application/pdf','image/jpeg','image/png','image/webp','video/mp4','application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/vnd.ms-excel','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if(!in_array($data['mime_type']??'', $allowed,true))throw new DomainException('Unsupported document file type');
        if((int)($data['file_size']??0)>50*1024*1024)throw new DomainException('Document exceeds 50 MB limit');
        if(!empty($data['parent_document_id'])){
            DB::table('project_documents')->where('company_id',$companyId)->where('id',$data['parent_document_id'])->update(['current_version'=>0,'superseded'=>1]);
        }
        $revision=trim((string)($data['revision']??'1'));
        return (int)DB::table('project_documents')->insertGetId(['company_id'=>$companyId,'project_id'=>$projectId,'work_package_id'=>$data['work_package_id']??null,'category'=>$data['category'],'title'=>$data['title'],'revision'=>$revision,'parent_document_id'=>$data['parent_document_id']??null,'current_version'=>1,'superseded'=>0,'access_scope'=>$data['access_scope']??'project','file_name'=>$data['file_name'],'file_url'=>$data['file_url'],'mime_type'=>$data['mime_type']??null,'file_size'=>$data['file_size']??null,'uploaded_by'=>$actorId,'document_date'=>$data['document_date']??null,'created_at'=>now()]);
    }

    public function grantDocumentDownload(int $companyId,int $projectId,int $documentId,int $userId): void
    {
        $document=DB::table('project_documents')->where('company_id',$companyId)->where('id',$documentId)->first();
        $authorized=$document !== null && (int)$document->project_id === $projectId;
        if($document !== null){
            DB::table('document_download_logs')->insert([
                'company_id'=>$companyId,
                'document_id'=>$documentId,
                'user_id'=>$userId,
                'granted'=>$authorized?1:0,
                'reason'=>$authorized?'Authorized project/document access':'Document is outside the authorized project',
                'created_at'=>now(),
            ]);
        }
        if(!$authorized)throw new DomainException('Unauthorized document access');
    }

    public function notify(int $companyId,int $projectId,?int $userId,string $type,string $title,string $message,string $actionUrl,?string $sourceType=null,?int $sourceId=null): int
    {
        $dedupKey=$type.'-'.$projectId.'-'.$sourceType.'-'.$sourceId.'-'.$userId;
        $existing=DB::table('notifications')->where('company_id',$companyId)->where('dedup_key',$dedupKey)->first();
        if($existing)return (int)$existing->id;
        return (int)DB::table('notifications')->insertGetId(['company_id'=>$companyId,'user_id'=>$userId,'project_id'=>$projectId,'type'=>$type,'title'=>$title,'message'=>$message,'action_url'=>$actionUrl,'source_type'=>$sourceType,'source_id'=>$sourceId,'dedup_key'=>$dedupKey,'is_read'=>0,'email_requested'=>0,'delivery_state'=>'pending','retry_count'=>0,'created_at'=>now()]);
    }

    public function failNotification(int $companyId,int $notificationId,string $reason): void
    {
        DB::table('notifications')->where('company_id',$companyId)->where('id',$notificationId)->update(['delivery_state'=>'failed','retry_count'=>DB::raw('retry_count + 1'),'failure_reason'=>$reason]);
    }
}
