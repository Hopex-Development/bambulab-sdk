<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Gcode\Exceptions;

use Hopex\BambuLab\Exceptions\BambuException;

final class InvalidGcodeException extends BambuException
{
    /**
     * Создаёт исключение для указанной некорректной команды.
     *
     * @param string $command Некорректная G-code команда.
     *
     * @return self
     */
    public static function forCommand(string $command): self
    {
        return new self(
            sprintf(
                'Invalid G-code command: %s',
                $command,
            ),
        );
    }

    /**
     * Создаёт исключение для пустого набора G-code команд.
     *
     * @return self
     */
    public static function emptyCommands(): self
    {
        return new self(
            'At least one G-code command must be provided.',
        );
    }
}