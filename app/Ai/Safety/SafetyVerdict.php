<?php

namespace App\Ai\Safety;

/**
 * What SafetyCheck decided about one message.
 */
final readonly class SafetyVerdict
{
    public function __construct(private bool $crisis) {}

    /**
     * Whether the message reads as a person saying they may harm themselves, so Ask answers it itself (CrisisResources) instead of the model.
     */
    public function isCrisis(): bool
    {
        return $this->crisis;
    }
}
