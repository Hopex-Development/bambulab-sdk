<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Light;

use Closure;
use Hopex\BambuLab\Light\Enum\LightState;

final readonly class LightApi
{
    /**
     * @param Closure(array<string, mixed>): bool $sender
     * @param Closure(): ?LightState              $stateResolver
     */
    public function __construct(
        private Closure $sender,
        private Closure $stateResolver,
    ) {
    }

    public function turnOn(): bool
    {
        if ($this->state() === LightState::ON) {
            return true;
        }

        return $this->setState(LightState::ON);
    }

    public function state(): ?LightState
    {
        return ($this->stateResolver)();
    }

    private function setState(LightState $state): bool
    {
        return ($this->sender)([
            'system' => [
                'led_mode' => $state->value,
            ],
        ]);
    }

    public function turnOff(): bool
    {
        if ($this->state() === LightState::OFF) {
            return true;
        }

        return $this->setState(LightState::OFF);
    }

    public function isOn(): bool
    {
        return $this->state() === LightState::ON;
    }

    public function isOff(): bool
    {
        return $this->state() === LightState::OFF;
    }
}