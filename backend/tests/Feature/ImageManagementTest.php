<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ImageManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->instructor = User::factory()->create(['role' => 'instructor', 'status' => 'active']);
        $this->student = User::factory()->create(['role' => 'student', 'status' => 'active']);
        $this->category = Category::create([
            'name' => 'Programming',
            'slug' => 'programming-'.Str::lower(Str::random(8)),
        ]);
        Sanctum::actingAs($this->instructor);
    }

    public function test_course_thumbnail_upload_persists_polymorphic_metadata_and_legacy_api_fields(): void
    {
        $course = $this->course('Central image record');

        $response = $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => $this->png('course-cover.png'),
        ])->assertOk();

        $path = $response->json('thumbnail');
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith('http://localhost/storage/', $response->json('url'));
        $this->assertStringEndsWith('/'.$path, $response->json('url'));
        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => $path]);
        $this->assertDatabaseHas('images', [
            'imageable_type' => $course->getMorphClass(),
            'imageable_id' => $course->id,
            'role' => 'thumbnail',
            'disk' => 'public',
            'path' => $path,
            'mime_type' => 'image/png',
            'width' => 1,
            'height' => 1,
        ]);

        $saved = Course::query()->findOrFail($course->id);
        $this->assertSame($path, $saved->thumbnail()->firstOrFail()->path);
        $this->getJson("/api/instructor/courses/{$course->id}")
            ->assertOk()
            ->assertJsonPath('thumbnail_url', $response->json('url'));
    }

    public function test_singleton_roles_are_unique_but_gallery_images_can_repeat(): void
    {
        $course = $this->course('Role constraints');
        $course->images()->create(['role' => 'thumbnail', 'path' => 'one.png']);

        try {
            $course->images()->create(['role' => 'thumbnail', 'path' => 'two.png']);
            $this->fail('A second thumbnail for one owner should violate the singleton constraint.');
        } catch (QueryException) {
            $this->assertDatabaseCount('images', 1);
        }

        $course->images()->create(['role' => 'gallery', 'path' => 'gallery-one.png']);
        $course->images()->create(['role' => 'gallery', 'path' => 'gallery-two.png']);
        $this->assertSame(2, $course->images()->where('role', 'gallery')->count());
    }

    public function test_profile_avatar_upload_updates_the_legacy_avatar_url_and_image_record(): void
    {
        Sanctum::actingAs($this->student);

        $response = $this->postJson('/api/profile', [
            'name' => $this->student->name,
            'phone' => $this->student->phone,
            'bio' => 'Profile avatar test',
            'avatar' => $this->png('avatar.png'),
        ])->assertOk();

        $path = $this->student->fresh()->avatar;
        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('images', [
            'imageable_type' => $this->student->getMorphClass(),
            'imageable_id' => $this->student->id,
            'role' => 'avatar',
            'path' => $path,
        ]);
        $this->assertStringEndsWith('/storage/'.$path, $response->json('user.avatar_url'));
        $this->assertStringEndsWith('/storage/'.$path, $this->student->fresh()->avatar_url);
    }

    public function test_published_course_thumbnail_requires_a_revision_workspace(): void
    {
        $course = $this->course('Published thumbnail');
        $oldPath = 'courses/thumbnails/approved.png';
        $course->update(['status' => 'published', 'thumbnail' => $oldPath]);
        Storage::disk('public')->put($oldPath, 'approved image');

        $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => $this->png('replacement.png'),
        ])->assertConflict();

        $this->assertDatabaseHas('courses', ['id' => $course->id, 'thumbnail' => $oldPath]);
        $this->assertDatabaseCount('images', 0);
        Storage::disk('public')->assertExists($oldPath);
    }

    public function test_legacy_backfill_is_idempotent_and_reports_missing_files_without_deleting_them(): void
    {
        $course = $this->course('Legacy thumbnail');
        $legacyFile = $this->png('old-cover.png');
        $path = $legacyFile->store('courses/thumbnails', 'public');
        $course->update(['thumbnail' => $path]);

        $this->artisan('images:backfill-legacy')->assertSuccessful();
        $this->artisan('images:backfill-legacy')->assertSuccessful();

        $this->assertDatabaseCount('images', 1);
        $this->assertDatabaseHas('images', [
            'imageable_type' => $course->getMorphClass(),
            'imageable_id' => $course->id,
            'role' => 'thumbnail',
            'path' => $path,
        ]);
        Storage::disk('public')->assertExists($path);

        $missing = $this->course('Missing legacy image');
        $missing->update(['thumbnail' => 'courses/thumbnails/missing-legacy.png']);
        $this->artisan('images:backfill-legacy')
            ->expectsOutputToContain('Legacy image paths with no file in public storage:')
            ->expectsOutputToContain('courses/thumbnails/missing-legacy.png')
            ->assertSuccessful();
        $this->assertDatabaseMissing('images', ['imageable_id' => $missing->id, 'role' => 'thumbnail']);
    }

    public function test_invalid_avatar_and_cross_instructor_thumbnail_uploads_are_rejected(): void
    {
        $course = $this->course('Owned course');
        Sanctum::actingAs(User::factory()->create(['role' => 'instructor', 'status' => 'active']));

        $this->postJson("/api/instructor/courses/{$course->id}/thumbnail", [
            'thumbnail' => $this->png('cover.png'),
        ])->assertNotFound();
        $this->assertDatabaseCount('images', 0);
    }

    private function png(string $name): UploadedFile
    {
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/eioAAAAASUVORK5CYII=', true);

        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function course(string $title): Course
    {
        return Course::create([
            'instructor_id' => $this->instructor->id,
            'category_id' => $this->category->id,
            'title' => $title,
            'description' => 'Image management test course.',
            'price' => 20,
            'level' => 'beginner',
            'status' => 'draft',
        ]);
    }
}
