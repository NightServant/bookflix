<?php

namespace App\Harvest;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An admin's harvest request that cannot be done as asked: the record is gone (404), the person is not an active admin (403), or the record is
 * no longer waiting for that step (409). The message is the plain reason the admin sees. It is an expected answer, so nothing is logged.
 */
final class HarvestRequestRefused extends RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->status);
    }
}
