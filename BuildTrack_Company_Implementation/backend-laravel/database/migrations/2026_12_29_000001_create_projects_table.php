<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('projects',function(Blueprint $table){$table->id();$table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();$table->string('name',180);$table->string('code',60);$table->string('client',180)->nullable();$table->string('address',500)->nullable();$table->decimal('budget',15,2)->default(0);$table->string('status',30)->default('planning');$table->unsignedBigInteger('created_by');$table->timestamps();$table->softDeletes();$table->unique(['company_id','code']);$table->index(['company_id','status']);});}
 public function down(): void {Schema::dropIfExists('projects');}
};
