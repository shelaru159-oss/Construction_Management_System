<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up(): void {Schema::create('companies',function(Blueprint $table){$table->id();$table->string('name',180);$table->string('code',60)->unique();$table->string('status',30)->default('active');$table->timestamps();});DB::table('companies')->insert(['id'=>1,'name'=>'BuildTrack Demo Company','code'=>'BUILDTRACK-DEMO','status'=>'active','created_at'=>now(),'updated_at'=>now()]);}
 public function down(): void {Schema::dropIfExists('companies');}
};
