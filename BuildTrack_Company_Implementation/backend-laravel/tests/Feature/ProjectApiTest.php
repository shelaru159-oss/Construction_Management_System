<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class ProjectApiTest extends TestCase
{
 use RefreshDatabase;
 public function test_user_can_create_and_list_company_project(): void {
  $user=User::create(['company_id'=>1,'name'=>'QA User','email'=>'qa@example.test','password'=>'StrongPassword123!','role'=>'Project Manager']);
  $this->actingAs($user,'sanctum')->postJson('/api/v1/projects',['name'=>'Test Bridge','code'=>'TB-001','budget'=>150000])->assertCreated()->assertJsonPath('company_id',1);
  $this->actingAs($user,'sanctum')->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.code','TB-001');
 }
 public function test_public_registration_cannot_assign_admin_role(): void {
  $this->postJson('/api/v1/auth/register',['name'=>'Test','email'=>'new@example.test','password'=>'StrongPassword123!','password_confirmation'=>'StrongPassword123!','role'=>'Company Admin / Owner'])->assertCreated()->assertJsonPath('user.role','Project Manager');
 }
}
