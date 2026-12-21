<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\User;
use App\Services\ImageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class BackfillLegacyImages extends Command
{
    protected $signature = 'images:backfill-legacy {--dry-run : Inspect legacy image references without writing image records}';

    protected $description = 'Idempotently backfill existing public course thumbnails and user avatars into the images table.';

    public function handle(ImageService $images): int
    {
        if (! Schema::hasTable('images')) {
            $this->error('The images table is unavailable. Apply its reviewed migration before running this command.');

            return self::FAILURE;
        }

        $counts = ['created' => 0, 'existing' => 0, 'missing' => 0, 'external' => 0, 'empty' => 0];
        $missing = [];
        $dryRun = (bool) $this->option('dry-run');

        Course::query()->whereNotNull('thumbnail')->orderBy('id')->chunkById(200, function ($courses) use ($images, $dryRun, &$counts, &$missing): void {
            foreach ($courses as $course) {
                $status = $dryRun ? $this->inspect($course, 'thumbnail') : $images->backfillLegacy($course, 'thumbnail');
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                if ($status === 'missing') {
                    $missing[] = ['Course', $course->id, $course->thumbnail];
                }
            }
        });

        User::query()->whereNotNull('avatar')->orderBy('id')->chunkById(200, function ($users) use ($images, $dryRun, &$counts, &$missing): void {
            foreach ($users as $user) {
                $status = $dryRun ? $this->inspect($user, 'avatar') : $images->backfillLegacy($user, 'avatar');
                $counts[$status] = ($counts[$status] ?? 0) + 1;
                if ($status === 'missing') {
                    $missing[] = ['User', $user->id, $user->avatar];
                }
            }
        });

        $this->table(['Result', 'Count'], collect($counts)->map(fn ($count, $key) => [$key, $count])->values()->all());
        if ($missing) {
            $this->newLine();
            $this->warn('Legacy image paths with no file in public storage:');
            $this->table(['Owner type', 'Owner ID', 'Legacy path'], $missing);
        }
        if ($dryRun) {
            $this->comment('Dry run only; no image records or files were changed.');
        }

        return self::SUCCESS;
    }

    private function inspect(Course|User $owner, string $role): string
    {
        $column = $role === 'thumbnail' ? 'thumbnail' : 'avatar';
        $path = trim((string) $owner->{$column});
        if ($path === '') {
            return 'empty';
        }
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return 'external';
        }
        if ($owner->images()->where('role', $role)->exists()) {
            return 'existing';
        }

        return Storage::disk('public')->exists($path) ? 'created' : 'missing';
    }
}
