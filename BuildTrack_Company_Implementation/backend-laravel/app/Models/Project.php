<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Project extends Model
{
    protected $fillable = ['company_id','name','code','client','address','budget','status','created_by'];
    protected $casts = ['budget'=>'decimal:2'];
}
