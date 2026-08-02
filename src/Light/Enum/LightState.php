<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Light\Enum;

enum LightState: string
{
    case ON = 'on';

    case OFF = 'off';

    public static function tryFromPrinterValue(mixed $value): ?self
    {
        if (!is_string($value)) {
            return null;
        }

        return self::tryFrom(strtolower(trim($value)));
    }

    public function isOn(): bool
    {
        return $this === self::ON;
    }

    public function isOff(): bool
    {
        return $this === self::OFF;
    }
}