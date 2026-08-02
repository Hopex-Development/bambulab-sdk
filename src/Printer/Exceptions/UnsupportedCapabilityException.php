<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\Exceptions;

use Hopex\BambuLab\Exceptions\BambuException;

/**
 * Возникает при попытке использовать недоступную возможность принтера.
 */
final class UnsupportedCapabilityException extends BambuException
{
    /**
     * Создаёт исключение для отсутствующей камеры.
     *
     * @return self
     */
    public static function camera(): self
    {
        return self::forCapability('camera');
    }

    /**
     * Создаёт исключение для отсутствующей возможности.
     *
     * @param string $capability Название возможности.
     *
     * @return self
     */
    public static function forCapability(string $capability): self
    {
        return new self(
            sprintf(
                'The printer does not support capability: %s.',
                $capability,
            ),
        );
    }

    /**
     * Создаёт исключение для отсутствующего дополнительного вентилятора.
     *
     * @return self
     */
    public static function auxiliaryFan(): self
    {
        return self::forCapability('auxiliary fan');
    }

    /**
     * Создаёт исключение для отсутствующего вентилятора камеры.
     *
     * @return self
     */
    public static function chamberFan(): self
    {
        return self::forCapability('chamber fan');
    }
}