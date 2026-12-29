<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Project;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request) { return Project::where('company_id',$request->user()->company_id)->latest()->paginate(min(100,max(1,(int)$request->query('per_page',20)))); }
    public function store(Request $request) {
        $data=$request->validate(['name'=>'required|string|max:180','code'=>'required|string|max:60','client'=>'nullable|string|max:180','address'=>'nullable|string|max:500','budget'=>'nullable|numeric|min:0','status'=>'nullable|in:planning,active,on_hold,completed,cancelled']);
        $data['company_id']=$request->user()->company_id; $data['created_by']=$request->user()->id;
        $project=Project::create($data); return response()->json($project,201);
    }
    public function show(Request $request, int $project) { return Project::where('company_id',$request->user()->company_id)->findOrFail($project); }
    public function update(Request $request,int $project) { $row=Project::where('company_id',$request->user()->company_id)->findOrFail($project); $data=$request->validate(['name'=>'sometimes|required|string|max:180','code'=>'sometimes|required|string|max:60','client'=>'nullable|string|max:180','address'=>'nullable|string|max:500','budget'=>'nullable|numeric|min:0','status'=>'sometimes|in:planning,active,on_hold,completed,cancelled']); $row->update($data); return $row->refresh(); }
    public function destroy(Request $request,int $project) { Project::where('company_id',$request->user()->company_id)->findOrFail($project)->delete(); return response()->noContent(); }
}
