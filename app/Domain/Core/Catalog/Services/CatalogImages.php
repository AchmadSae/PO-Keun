<?php

namespace App\Domain\Core\Catalog\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Keeps the image files of products and categories in step with their rows. */
class CatalogImages
{
    /**
     * Stores $image, lets $save write its name, and removes the file that is no longer used:
     * the new one when saving fails, $old when it succeeds.
     *
     * @template T
     *
     * @param  callable(array{image?: string}): T  $save
     * @return T
     */
    public function saving(string $directory, ?UploadedFile $image, ?string $old, callable $save): mixed
    {
        $name = $image?->hashName();
        $image?->storeAs($directory, $name, 'public');

        try {
            $result = DB::transaction(fn () => $save($name !== null ? ['image' => $name] : []));
        } catch (Throwable $exception) {
            $this->delete($directory, $name);

            throw $exception;
        }

        if ($name !== null) {
            $this->delete($directory, $old);
        }

        return $result;
    }

    /** Deletes the row, then its image. A row other records still point to is refused with $inUse. */
    public function deleting(string $directory, Model $model, string $key, string $inUse): void
    {
        $image = $model->getRawOriginal('image');

        try {
            DB::transaction(fn () => $model->delete());
        } catch (QueryException $exception) {
            // Foreign key violation, as reported by PostgreSQL 17 and by 18 (restrict).
            throw in_array($exception->getCode(), ['23503', '23001'], true)
                ? ValidationException::withMessages([$key => $inUse])
                : $exception;
        }

        $this->delete($directory, $image);
    }

    private function delete(string $directory, ?string $name): void
    {
        if ($name !== null && $name !== '') {
            Storage::disk('public')->delete($directory.'/'.basename($name));
        }
    }
}
