<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\DTO;

use Hopex\BambuLab\Gcode\Enum\GcodeState;

final readonly class PrinterStatus
{
    public function __construct(
        public ?GcodeState $state,
        public ?int $progress,
        public ?int $remainingMinutes,
        public ?int $currentLayer,
        public ?int $totalLayers,
        public ?float $bedTemperature,
        public ?float $bedTargetTemperature,
        public ?float $nozzleTemperature,
        public ?float $nozzleTargetTemperature,
        public ?float $chamberTemperature,
        public ?int $printSpeed,
        public ?string $fileName,
        public ?string $sequenceId,
    ) {
    }

    public function isPrinting(): bool
    {
        return $this->state?->isPrinting() ?? false;
    }

    public function isPaused(): bool
    {
        return $this->state?->isPaused() ?? false;
    }

    public function hasProgress(): bool
    {
        return $this->progress !== null;
    }
}