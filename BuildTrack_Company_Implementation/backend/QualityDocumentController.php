<?php
namespace App\Http\Controllers;

use App\Modules\QualityDocument\Services\QualityDocumentService;
use Illuminate\Http\Request;

class QualityDocumentController
{
    public function __construct(private QualityDocumentService $quality) {}

    public function inspection(Request $request,int $project)
    {
        $v=$request->validate(['work_package_id'=>['nullable','integer'],'template_id'=>['nullable','integer'],'location'=>['nullable','string','max:255'],'inspection_date'=>['required','date'],'remarks'=>['nullable','string'],'owner_user_id'=>['nullable','integer'],'deadline'=>['nullable','date'],'idempotency_key'=>['nullable','string','max:100'],'results'=>['required','array','min:1'],'results.*.item_text'=>['required','string','max:255'],'results.*.result'=>['required','in:pass,fail,na'],'results.*.remarks'=>['nullable','string']]);
        $id=$this->quality->submitInspection((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['inspection_id'=>$id],201);
    }

    public function approveInspection(Request $request,int $inspection)
    {
        $this->quality->approveInspection((int)$request->header('X-Company-ID'),$inspection,(int)$request->user()->id);return response()->json(['state'=>'approved']);
    }

    public function rectify(Request $request,int $defect)
    {
        $v=$request->validate(['notes'=>['required','string']]);$this->quality->rectifyDefect((int)$request->header('X-Company-ID'),$defect,$v['notes']);return response()->json(['state'=>'in_rectification']);
    }

    public function closeDefect(Request $request,int $defect)
    {
        $v=$request->validate(['notes'=>['required','string']]);$this->quality->reinspectAndClose((int)$request->header('X-Company-ID'),$defect,$v['notes']);return response()->json(['state'=>'closed']);
    }

    public function safety(Request $request,int $project)
    {
        $v=$request->validate(['type'=>['required','in:observation,incident,checklist'],'subject'=>['required','string','max:255'],'details'=>['nullable','string'],'severity'=>['nullable','in:low,medium,high,critical'],'is_sensitive'=>['nullable','boolean'],'owner_user_id'=>['nullable','integer']]);
        $id=$this->quality->createSafetyRecord((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['safety_record_id'=>$id,'state'=>'open'],201);
    }

    public function document(Request $request,int $project)
    {
        $v=$request->validate(['category'=>['required','string','max:100'],'title'=>['required','string','max:255'],'revision'=>['nullable','string','max:40'],'parent_document_id'=>['nullable','integer'],'access_scope'=>['nullable','in:company,project,role,contractor'],'file_name'=>['required','string','max:255'],'file_url'=>['required','url','max:500'],'mime_type'=>['required','string','max:100'],'file_size'=>['required','integer','min:1'],'document_date'=>['nullable','date'],'work_package_id'=>['nullable','integer']]);
        $id=$this->quality->uploadDocument((int)$request->header('X-Company-ID'),$project,(int)$request->user()->id,$v);return response()->json(['document_id'=>$id,'state'=>'current'],201);
    }

    public function download(Request $request,int $document)
    {
        $this->quality->grantDocumentDownload(
            (int)$request->header('X-Company-ID'),
            (int)$request->header('X-Project-ID'),
            $document,
            (int)$request->user()->id
        );
        return response()->json(['download'=>'granted']);
    }
}
