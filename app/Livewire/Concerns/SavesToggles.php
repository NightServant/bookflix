<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Settings that save the moment they change (A3): a switch saves on its own and says so, and a save that fails puts the switch back and says that.
 * `$toggleResult[$key]` holds the last outcome for `<x-settings.toggle-status>`: `ok`, and `n`, which counts the saves so the line is drawn anew
 * (and announced again) each time. A save that worked dispatches `setting-saved` for the summary column.
 */
trait SavesToggles
{
    /** @var array<string, array{ok: bool, n: int}> */
    public array $toggleResult = [];

    /**
     * Save `$property` with `$persist`. A validation error is left to show at its field (the switch keeps its new place until it is answered);
     * any other failure is reported, the switch goes back to `$previous`, and nothing was stored.
     */
    protected function saveToggle(string $property, mixed $previous, Closure $persist): void
    {
        try {
            $persist();
        } catch (ValidationException $exception) {
            unset($this->toggleResult[$property]);

            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            $this->{$property} = $previous;
            $this->recordToggleResult($property, false);

            return;
        }

        $this->markSaved($property);
    }

    /**
     * Say that `$key` was saved: the inline "Saved." line, and `setting-saved` for the summary column.
     */
    protected function markSaved(string $key): void
    {
        $this->recordToggleResult($key, true);
        $this->dispatch('setting-saved', setting: $key);
    }

    private function recordToggleResult(string $key, bool $ok): void
    {
        $this->toggleResult[$key] = ['ok' => $ok, 'n' => ($this->toggleResult[$key]['n'] ?? 0) + 1];
    }
}
