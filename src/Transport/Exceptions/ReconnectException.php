<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Transport\Exceptions;

use Hopex\BambuLab\Exceptions\BambuException;
use Throwable;

/**
 * Возникает, когда клиент не смог восстановить соединение
 * за разрешённое количество попыток.
 */
final class ReconnectException extends BambuException
{
    /**
     * Создаёт исключение после исчерпания попыток переподключения.
     *
     * @param int            $attempts Выполненное количество попыток.
     * @param Throwable|null $previous Последняя ошибка подключения.
     *
     * @return self
     */
    public static function attemptsExhausted(
        int $attempts,
        ?Throwable $previous = null,
    ): self {
        return new self(
            message: sprintf(
                'Unable to reconnect to the printer after %d attempts.',
                $attempts,
            ),
            previous: $previous,
        );
    }
}