<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InstructorPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_boundaries(): void
    {
        foreach (['dashboard', 'courses'] as $page) {
            $this->getJson("/api/instructor/$page")->assertUnauthorized();
        }
        foreach ([['student','active'], ['admin','active'], ['instructor','pending'], ['instructor','banned']] as [$role,$status]) {
            Sanctum::actingAs(User::factory()->create(compact('role','status')));
            foreach (['dashboard','courses'] as $page) {
                $this->getJson("/api/instructor/$page")->assertForbidden();
            }
        }
    }

    public function test_owned_catalog_and_paid_totals(): void
    {
        $owner = User::factory()->create(['role'=>'instructor','status'=>'active']);
        $other = User::factory()->create(['role'=>'instructor','status'=>'active']);
        $student = User::factory()->create();
        $category = DB::table('categories')->insertGetId(['name'=>'Programming','slug'=>'programming']);
        foreach ([[$owner,'Alpha','draft'],[$owner,'Beta','published'],[$other,'Hidden','published']] as [$teacher,$title,$status]) {
            $ids[] = DB::table('courses')->insertGetId(['instructor_id'=>$teacher->id,'category_id'=>$category,'title'=>$title,'status'=>$status]);
        }
        foreach ($ids as $course) {
            DB::table('enrollments')->insert(['user_id'=>$student->id,'course_id'=>$course]);
        }
        foreach ([[$ids[0],'usd','paid',11],[$ids[1],'eur','paid',20],[$ids[1],'usd','pending',99],[$ids[2],'usd','paid',80]] as $i=>[$course,$currency,$status,$amount]) {
            DB::table('payments')->insert(['user_id'=>$student->id,'course_id'=>$course,'stripe_session_id'=>"fixture-$i",'currency'=>$currency,'status'=>$status,'amount'=>$amount]);
        }
        Sanctum::actingAs($owner);
        $this->getJson('/api/me')->assertOk();
        $dashboard = $this->getJson('/api/instructor/dashboard?instructor_id='.$other->id)->assertOk();
        $dashboard
            ->assertJsonPath('students',1)->assertJsonPath('total',2)->assertJsonPath('draft',1)
            ->assertJsonPath('published',1)->assertJsonCount(2,'activity')->assertJsonMissing(['title'=>'Hidden'])
            ->assertJsonPath('sales.0.currency','EUR')
            ->assertJsonPath('sales.1.currency','USD');
        $this->assertEquals(20.0, (float) $dashboard->json('sales.0.gross'));
        $this->assertEquals(11.0, (float) $dashboard->json('sales.1.gross'));
        $this->getJson("/api/instructor/courses?category=$category&status=draft&search=Al&sort=title")
            ->assertOk()->assertJsonPath('courses.total',1)->assertJsonPath('courses.data.0.title','Alpha');
        Sanctum::actingAs($other);
        $this->getJson('/api/instructor/courses')->assertJsonPath('courses.total',1)->assertJsonPath('courses.data.0.title','Hidden');
    }
}
