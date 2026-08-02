<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Hms\Enum;

/**
 * Уровень сообщения системы HMS.
 *
 * Протокол принтера не всегда передаёт уровень явно. В таком случае
 * используется UNKNOWN, а не предположение на основании кода.
 */
enum HmsLevel: string
{
    case INFO = 'info';

    case WARNING = 'warning';

    case ERROR = 'error';

    case UNKNOWN = 'unknown';

    /**
     * Преобразует значение протокола в уровень HMS.
     *
     * Поддерживаются распространённые строковые варианты и числовые уровни.
     * Если значение отсутствует или неизвестно, возвращается UNKNOWN.
     *
     * @param mixed $value Значение уровня из сообщения принтера.
     *
     * @return self
     */
    public static function fromPrinterValue(mixed $value): self
    {
        if (is_int($value)) {
            return match ($value) {
                0       => self::INFO,
                1       => self::WARNING,
                2, 3    => self::ERROR,
                default => self::UNKNOWN,
            };
        }

        if (!is_string($value)) {
            return self::UNKNOWN;
        }

        return match (strtolower(trim($value))) {
            'info',
            'information',
            'notice'  => self::INFO,

            'warn',
            'warning' => self::WARNING,

            'error',
            'critical',
            'fatal'   => self::ERROR,

            default   => self::UNKNOWN,
        };
    }

    /**
     * Проверяет, является ли сообщение информационным.
     *
     * @return bool
     */
    public function isInfo(): bool
    {
        return $this === self::INFO;
    }

    /**
     * Проверяет, является ли сообщение предупреждением.
     *
     * @return bool
     */
    public function isWarning(): bool
    {
        return $this === self::WARNING;
    }

    /**
     * Проверяет, является ли сообщение ошибкой.
     *
     * @return bool
     */
    public function isError(): bool
    {
        return $this === self::ERROR;
    }

    /**
     * Проверяет, удалось ли определить уровень сообщения.
     *
     * @return bool
     */
    public function isKnown(): bool
    {
        return $this !== self::UNKNOWN;
    }
}