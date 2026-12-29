<?php
namespace App\Http\Controllers;

use App\Modules\Reports\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportController
{
    public function __construct(private ReportService $reports) {}

    public function view(Request $request)
    {
        $v=$request->validate(['report_type'=>['required','string'],'project_id'=>['nullable','integer'],'date_from'=>['nullable','date'],'date_to'=>['nullable','date'],'status'=>['nullable','string']]);
        $filters=$v;unset($filters['report_type']);
        return response()->json($this->reports->generate((int)$request->header('X-Company-ID'),(int)$request->user()->id,$v['report_type'],$filters));
    }

    public function export(Request $request)
    {
        $v=$request->validate(['report_type'=>['required','string'],'format'=>['required','in:csv,xlsx,pdf'],'project_id'=>['nullable','integer'],'date_from'=>['nullable','date'],'date_to'=>['nullable','date'],'status'=>['nullable','string']]);
        $companyId=(int)$request->header('X-Company-ID');$userId=(int)$request->user()->id;$filters=$v;unset($filters['report_type'],$filters['format']);
        $report=$this->reports->generate($companyId,$userId,$v['report_type'],$filters);

        $jobId=(int)DB::table('report_export_jobs')->insertGetId(['company_id'=>$companyId,'requested_by'=>$userId,'report_type'=>$v['report_type'],'format'=>$v['format'],'filters_json'=>json_encode($filters),'state'=>'completed','file_name'=>Str::slug($v['report_type']).'-'.now()->format('YmdHis').($v['format']==='xlsx'?'.csv':'.'.$v['format']),'expires_at'=>now()->addHours(24),'completed_at'=>now(),'created_at'=>now()]);
        DB::table('report_access_logs')->insert(['company_id'=>$companyId,'user_id'=>$userId,'report_type'=>$v['report_type'],'filters_json'=>json_encode($filters),'action'=>$v['format']==='pdf'?'pdf':'excel','authorized'=>1,'created_at'=>now()]);

        $format=$v['format'];
        if($format==='pdf'){
            $html='<html><head><title>'.e($v['report_type']).'</title><style>table{width:100%;border-collapse:collapse}th,td{border:1px solid #ccc;padding:6px;text-align:left}</style></head><body><h1>'.e($v['report_type']).'</h1><p>Generated: '.e($report['generated_at']).'</p><table><thead><tr>';
            foreach($report['columns'] as $column)$html.='<th>'.e($column).'</th>';
            $html.='</tr></thead><tbody>';foreach($report['rows'] as $row){$html.='<tr>';foreach($report['columns'] as $column)$html.='<td>'.e((string)($row[$column]??'')).'</td>';$html.='</tr>';}$html.='</tbody></table></body></html>';
            return response($html,200,['Content-Type'=>'text/html','Content-Disposition'=>'inline; filename="report-'.$jobId.'.html"']);
        }

        $lines=[];$lines[]=implode(',',array_map(fn($v)=>'"'.str_replace('"','""',(string)$v).'"',$report['columns']));
        foreach($report['rows'] as $row){
            $lines[]=implode(',',array_map(function($c)use($row){
                $value=(string)($row[$c]??'');
                return '"'.str_replace('"','""',$value).'"';
            },$report['columns']));}
        return response(implode("\n",$lines),200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="report-'.$jobId.'.csv"']);
    }
}
