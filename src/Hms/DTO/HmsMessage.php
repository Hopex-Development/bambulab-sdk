<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Hms\DTO;

use Hopex\BambuLab\Hms\Enum\HmsLevel;

/**
 * Описывает одно сообщение системы мониторинга оборудования HMS.
 *
 * Принтер может передавать разные наборы полей в зависимости от модели
 * и версии прошивки. Поэтому исходные данные всегда сохраняются в raw.
 */
final readonly class HmsMessage
{
    /**
     * Создаёт сообщение HMS.
     *
     * @param string|null          $code        Код сообщения.
     * @param string|null          $attribute   Дополнительный атрибут сообщения.
     * @param HmsLevel             $level       Определённый уровень сообщения.
     * @param string|null          $module      Имя модуля, если оно передано принтером.
     * @param string|null          $description Описание сообщения, если оно присутствует.
     * @param array<string, mixed> $raw         Полные исходные данные.
     */
    public function __construct(
        public ?string $code,
        public ?string $attribute,
        public HmsLevel $level,
        public ?string $module,
        public ?string $description,
        public array $raw,
    ) {
    }

    /**
     * Создаёт DTO из сообщения, полученного от принтера.
     *
     * Метод не пытается расшифровывать неизвестные HMS-коды и не назначает
     * уровень ошибки на основании самого кода.
     *
     * @param array<string, mixed> $data Исходные данные HMS.
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            code: self::codeValue(
                $data['code']
                ?? $data['hms_code']
                ?? null,
            ),
            attribute: self::codeValue(
                $data['attr']
                ?? $data['attribute']
                ?? null,
            ),
            level: HmsLevel::fromPrinterValue(
                $data['level']
                ?? $data['severity']
                ?? $data['type']
                ?? null,
            ),
            module: self::stringValue(
                $data['module']
                ?? $data['source']
                ?? null,
            ),
            description: self::stringValue(
                $data['description']
                ?? $data['message']
                ?? $data['msg']
                ?? null,
            ),
            raw: $data,
        );
    }

    /**
     * Преобразует код или атрибут в строку.
     *
     * Числовые значения сохраняются без потери информации.
     *
     * @param mixed $value Исходное значение.
     *
     * @return string|null
     */
    private static function codeValue(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string)$value;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== ''
            ? $value
            : null;
    }

    /**
     * Возвращает непустое строковое значение.
     *
     * @param mixed $value Исходное значение.
     *
     * @return string|null
     */
    private static function stringValue(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== ''
            ? $value
            : null;
    }

    /**
     * Возвращает составной идентификатор сообщения.
     *
     * Если доступны code и attribute, они объединяются через дефис.
     * Если присутствует только одно значение, возвращается оно.
     *
     * @return string|null
     */
    public function identifier(): ?string
    {
        if ($this->code !== null && $this->attribute !== null) {
            return sprintf(
                '%s-%s',
                $this->code,
                $this->attribute,
            );
        }

        return $this->code ?? $this->attribute;
    }

    /**
     * Проверяет, является ли сообщение предупреждением.
     *
     * @return bool
     */
    public function isWarning(): bool
    {
        return $this->level->isWarning();
    }

    /**
     * Проверяет, является ли сообщение ошибкой.
     *
     * @return bool
     */
    public function isError(): bool
    {
        return $this->level->isError();
    }

    /**
     * Проверяет, удалось ли определить уровень сообщения.
     *
     * @return bool
     */
    public function hasKnownLevel(): bool
    {
        return $this->level->isKnown();
    }
}