<?php

namespace Tests\Feature\Instructor;

use Tests\TestCase;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

class ResourcesFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_replacement_size_limits_and_storage_cleanup(): void
    {
        Storage::fake('course_materials');
        config(['filesystems.disks.course_materials.max_kb' => 1]);
        $owner = User::factory()->create(['role'=>'instructor','status'=>'active']);
        Sanctum::actingAs($owner);
        $course = Course::create(['instructor_id'=>$owner->id,'title'=>'Draft','status'=>'draft']);
        $base = "/api/instructor/courses/{$course->id}/resources";
        $payload = fn ($name,$body) => ['title'=>'Guide','kind'=>'file','file'=>UploadedFile::fake()->createWithContent($name,$body)];
        $id = $this->postJson($base,$payload('guide.txt','Original text'))->assertCreated()->json('id');
        $original = CourseResource::findOrFail($id)->storage_key;
        $this->patchJson("$base/$id",$payload('large.txt',str_repeat('a',2048)))->assertUnprocessable();
        Storage::disk('course_materials')->assertExists($original);
        $this->patchJson("$base/$id",$payload('revision.txt','Revised guide'))->assertOk();
        Storage::disk('course_materials')->assertMissing($original);
        $key = CourseResource::findOrFail($id)->storage_key;
        $this->assertTrue(\Illuminate\Support\Str::isUuid($key));
        $this->deleteJson("$base/$id")->assertNoContent();
        Storage::disk('course_materials')->assertMissing($key);
        $this->assertDatabaseMissing('course_resources',['id'=>$id]);
    }

    public function test_private_library_lifecycle_and_enrollment(): void
    {
        Storage::fake('course_materials');
        $owner = User::factory()->create(['role'=>'instructor','status'=>'active']);
        $student = User::factory()->create(['role'=>'student','status'=>'active']);
        $course = Course::create(['instructor_id'=>$owner->id,'title'=>'Draft','status'=>'draft']);
        $base = "/api/instructor/courses/{$course->id}/resources";
        $public = "/api/courses/{$course->id}/resources";
        $this->getJson($base)->assertUnauthorized();
        Sanctum::actingAs($owner);
        $file = ['title'=>'Notes','kind'=>'file','file'=>UploadedFile::fake()->createWithContent('notes.txt','Course notes')];
        $id = $this->postJson($base,$file)->assertCreated()->assertJsonMissingPath('storage_key')->json('id');
        $key = CourseResource::findOrFail($id)->storage_key;
        Storage::disk('course_materials')->assertExists($key);
        $this->getJson("$base/$id/download")->assertDownload('notes.txt');
        $this->patchJson("$base/$id",['title'=>'Revised notes'])->assertOk();
        $this->postJson($base,['kind'=>'link','title'=>'Docs','url'=>'javascript:alert(1)'])->assertUnprocessable();
        $this->postJson($base,['kind'=>'file','title'=>'Notes','file'=>UploadedFile::fake()->createWithContent('notes.php','example')])->assertUnprocessable();
        $link = $this->postJson($base,['kind'=>'link','title'=>'Docs','url'=>'https://laravel.com/docs'])->assertCreated()->json('id');
        $this->deleteJson("$base/$link")->assertNoContent();
        Sanctum::actingAs(User::factory()->create(['role'=>'instructor','status'=>'active']));
        $this->deleteJson("$base/$id")->assertNotFound();
        $course->update(['status'=>'published']);
        Sanctum::actingAs($student);
        $this->getJson("$public/$id/download")->assertNotFound();
        $this->deleteJson("$base/$id")->assertForbidden();
        $course->enrollments()->create(['user_id'=>$student->id]);
        foreach (['published','archived'] as $status) {
            $course->update(compact('status'));
            Sanctum::actingAs($student);
            $this->getJson($public)->assertOk()->assertJsonPath('resources.0.title','Revised notes');
            $this->getJson("$public/$id/download")->assertDownload('notes.txt');
            Sanctum::actingAs($owner);
            $this->deleteJson("$base/$id")->assertConflict();
        }
    }

    public function test_missing_file_can_be_replaced_and_is_reported_as_unavailable(): void
    {
        Storage::fake('course_materials');
        $owner = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        Sanctum::actingAs($owner);
        $course = Course::create(['instructor_id' => $owner->id, 'title' => 'Draft', 'status' => 'draft']);
        $base = "/api/instructor/courses/{$course->id}/resources";
        $id = $this->postJson($base, [
            'title' => 'Guide', 'kind' => 'file',
            'file' => UploadedFile::fake()->createWithContent('guide.txt', 'Original guide'),
        ])->assertCreated()->json('id');
        $originalKey = CourseResource::findOrFail($id)->storage_key;
        Storage::disk('course_materials')->delete($originalKey);

        $this->getJson($base)->assertOk()->assertJsonPath('resources.0.file_available', false);
        $this->patchJson("$base/$id", ['kind' => 'file', 'title' => 'Guide'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->patchJson("$base/$id", [
            'kind' => 'file', 'title' => 'Guide',
            'file' => UploadedFile::fake()->createWithContent('replacement.txt', 'Recovered guide'),
        ])->assertOk()->assertJsonPath('file_available', true);
        Storage::disk('course_materials')->assertExists(CourseResource::findOrFail($id)->storage_key);
    }
}
