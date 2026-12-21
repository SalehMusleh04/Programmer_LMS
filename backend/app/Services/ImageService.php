<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Image;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImageService
{
    /**
     * Store one supported owner image while mirroring its path into the legacy
     * column so existing APIs and React components continue to work.
     *
     * @return array{path:string,url:string,image:?Image}
     */
    public function replace(Model $owner, UploadedFile $file, string $role, ?string $altText = null): array
    {
        $column = $this->legacyColumn($owner, $role);
        if (! $column) {
            throw ValidationException::withMessages(['image' => 'This image type is not supported for the selected owner.']);
        }

        $maxKilobytes = $role === 'avatar' ? 2048 : 3072;
        $validator = Validator::make(['image' => $file], [
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKilobytes],
        ]);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $mime = strtolower((string) $file->getMimeType());
        $extension = match ($mime) {
            'image/jpeg', 'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if (! $extension) {
            throw ValidationException::withMessages(['image' => 'Choose a JPG, PNG, or WebP image.']);
        }

        $folder = $role === 'avatar' ? 'avatars' : 'courses/thumbnails';
        $path = $folder.'/'.Str::uuid().'.'.$extension;
        $disk = 'public';
        $stored = false;
        $previous = [];
        $image = null;

        try {
            $stored = (bool) $file->storeAs($folder, basename($path), $disk);
            abort_unless($stored && Storage::disk($disk)->exists($path), 500, 'The image could not be stored.');

            $originalName = $this->safeOriginalName($file->getClientOriginalName());

            DB::transaction(function () use ($owner, $column, $path, $disk, $role, $file, $mime, $originalName, $altText, &$previous, &$image): void {
                $lockedOwner = $owner->newQuery()->lockForUpdate()->findOrFail($owner->getKey());
                $previous[] = ['disk' => 'public', 'path' => (string) $lockedOwner->getAttribute($column)];

                if (Schema::hasTable('images')) {
                    $oldImages = $lockedOwner->images()->where('role', $role)->lockForUpdate()->get();
                    foreach ($oldImages as $oldImage) {
                        $previous[] = ['disk' => $oldImage->disk, 'path' => $oldImage->path];
                        $oldImage->delete();
                    }

                    $metadata = @getimagesize($file->getRealPath());
                    $image = $lockedOwner->images()->create([
                        'role' => $role,
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => $originalName,
                        'mime_type' => $mime,
                        'size_bytes' => $file->getSize(),
                        'width' => is_array($metadata) ? ($metadata[0] ?? null) : null,
                        'height' => is_array($metadata) ? ($metadata[1] ?? null) : null,
                        'alt_text' => filled($altText) ? Str::limit(trim($altText), 255, '') : null,
                        'sort_order' => 0,
                    ]);
                }

                $lockedOwner->forceFill([$column => $path])->save();
            });
        } catch (Throwable $error) {
            if ($stored) {
                Storage::disk($disk)->delete($path);
            }
            throw $error;
        }

        $this->cleanupAfterCommit($previous);

        return ['path' => $path, 'url' => self::urlForPath($path, $disk), 'image' => $image];
    }

    /** Remove an avatar or thumbnail and clear its legacy reference. */
    public function remove(Model $owner, string $role): void
    {
        $column = $this->legacyColumn($owner, $role);
        if (! $column) {
            throw ValidationException::withMessages(['image' => 'This image type is not supported for the selected owner.']);
        }

        $references = [];
        DB::transaction(function () use ($owner, $column, $role, &$references): void {
            $lockedOwner = $owner->newQuery()->lockForUpdate()->findOrFail($owner->getKey());
            $references[] = ['disk' => 'public', 'path' => (string) $lockedOwner->getAttribute($column)];
            if (Schema::hasTable('images')) {
                $images = $lockedOwner->images()->where('role', $role)->lockForUpdate()->get();
                foreach ($images as $image) {
                    $references[] = ['disk' => $image->disk, 'path' => $image->path];
                    $image->delete();
                }
            }
            $lockedOwner->forceFill([$column => null])->save();
        });

        $this->cleanupAfterCommit($references);
    }

    /** Delete polymorphic records when an owner is being deleted. */
    public function forgetOwner(Model $owner): void
    {
        $references = [];
        DB::transaction(function () use ($owner, &$references): void {
            $column = $owner instanceof Course ? 'thumbnail' : ($owner instanceof User ? 'avatar' : null);
            if ($column) {
                $references[] = ['disk' => 'public', 'path' => (string) $owner->getAttribute($column)];
            }

            if (Schema::hasTable('images')) {
                $images = $owner->images()->lockForUpdate()->get();
                foreach ($images as $image) {
                    $references[] = ['disk' => $image->disk, 'path' => $image->path];
                    $image->delete();
                }
            }
        });

        $this->cleanupAfterCommit($references);
    }

    /** Copy image metadata to a course revision while reusing the same file. */
    public function copyForOwner(Model $source, Model $target): void
    {
        if (! Schema::hasTable('images') || ! ($source instanceof Course) || ! ($target instanceof Course)) {
            return;
        }

        DB::transaction(function () use ($source, $target): void {
            foreach ($source->images()->get() as $image) {
                $exists = $target->images()->where('role', $image->role)->exists();
                if ($exists) {
                    continue;
                }

                $target->images()->create([
                    'role' => $image->role,
                    'disk' => $image->disk,
                    'path' => $image->path,
                    'original_name' => $image->original_name,
                    'mime_type' => $image->mime_type,
                    'size_bytes' => $image->size_bytes,
                    'width' => $image->width,
                    'height' => $image->height,
                    'alt_text' => $image->alt_text,
                    'sort_order' => $image->sort_order,
                ]);
            }
        });
    }

    /**
     * Import a legacy column reference without moving or deleting its file.
     * Returns one of: created, existing, missing, external, unsupported.
     */
    public function backfillLegacy(Model $owner, string $role): string
    {
        $column = $this->legacyColumn($owner, $role);
        if (! $column || ! Schema::hasTable('images')) {
            return 'unsupported';
        }

        $path = trim((string) $owner->getAttribute($column));
        if ($path === '') {
            return 'unsupported';
        }
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return 'external';
        }
        if ($owner->images()->where('role', $role)->exists()) {
            return 'existing';
        }
        if (! Storage::disk('public')->exists($path)) {
            return 'missing';
        }

        $filePath = Storage::disk('public')->path($path);
        $dimensions = @getimagesize($filePath);
        $owner->images()->firstOrCreate(['role' => $role], [
            'disk' => 'public',
            'path' => $path,
            'original_name' => $this->safeOriginalName(basename($path)),
            'mime_type' => Storage::disk('public')->mimeType($path),
            'size_bytes' => Storage::disk('public')->size($path),
            'width' => is_array($dimensions) ? ($dimensions[0] ?? null) : null,
            'height' => is_array($dimensions) ? ($dimensions[1] ?? null) : null,
            'alt_text' => $owner instanceof Course ? $owner->title : $owner->name,
            'sort_order' => 0,
        ]);

        return 'created';
    }

    public static function urlForPath(?string $path, string $disk = 'public'): ?string
    {
        if (! $path) {
            return null;
        }
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        $segments = array_map('rawurlencode', explode('/', ltrim($path, '/')));
        $encodedPath = implode('/', $segments);
        if ($disk === 'public' && config('filesystems.disks.public.driver') === 'local') {
            $request = request();
            if ($request->getHost()) {
                return $request->getSchemeAndHttpHost().'/storage/'.$encodedPath;
            }
        }

        return Storage::disk($disk)->url($path);
    }

    private function legacyColumn(Model $owner, string $role): ?string
    {
        return match (true) {
            $owner instanceof Course && $role === 'thumbnail' => 'thumbnail',
            $owner instanceof User && $role === 'avatar' => 'avatar',
            default => null,
        };
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';

        return Str::limit(trim($name) ?: 'image', 255, '');
    }

    /** @param array<int, array{disk:string,path:string}> $references */
    private function cleanupAfterCommit(array $references): void
    {
        $references = collect($references)
            ->filter(fn ($reference) => filled($reference['path'] ?? null))
            ->unique(fn ($reference) => ($reference['disk'] ?? 'public').'|'.$reference['path'])
            ->values()
            ->all();

        if (! $references) {
            return;
        }

        $cleanup = fn () => $this->deleteUnreferencedFiles($references);
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($cleanup);
        } else {
            $cleanup();
        }
    }

    /** @param array<int, array{disk:string,path:string}> $references */
    private function deleteUnreferencedFiles(array $references): void
    {
        foreach ($references as $reference) {
            $path = (string) $reference['path'];
            $disk = (string) ($reference['disk'] ?? 'public');
            if (! $path || filter_var($path, FILTER_VALIDATE_URL) || $this->isReferenced($disk, $path)) {
                continue;
            }
            Storage::disk($disk)->delete($path);
        }
    }

    private function isReferenced(string $disk, string $path): bool
    {
        if (Schema::hasTable('images') && DB::table('images')->where('disk', $disk)->where('path', $path)->exists()) {
            return true;
        }

        if ($disk === 'public') {
            if (Schema::hasTable('courses') && DB::table('courses')->where('thumbnail', $path)->exists()) {
                return true;
            }
            if (Schema::hasTable('users') && DB::table('users')->where('avatar', $path)->exists()) {
                return true;
            }
            if (Schema::hasTable('course_submissions') && Schema::hasColumn('course_submissions', 'snapshot')
                && DB::table('course_submissions')->where('snapshot', 'like', '%'.$path.'%')->exists()) {
                return true;
            }
        }

        return false;
    }
}
