<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Validation\ValidationException;

/** For dashboard pages that show a refused action as a flash message, not next to a form field. */
trait FlashesRefusals
{
    protected function orFlash(callable $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->getMessage());
        }
    }
}
