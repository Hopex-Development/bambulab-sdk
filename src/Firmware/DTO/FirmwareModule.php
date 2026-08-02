<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Firmware\DTO;

/**
 * Описывает один программный или аппаратный модуль принтера.
 *
 * Информация о модулях приходит в ответе на команду get_version
 * внутри массива info.module.
 */
final readonly class FirmwareModule
{
    /**
     * Создаёт описание модуля принтера.
     *
     * @param string               $name            Внутреннее имя модуля.
     * @param string|null          $softwareVersion Версия программного обеспечения.
     * @param string|null          $hardwareVersion Версия аппаратного обеспечения.
     * @param string|null          $serialNumber    Серийный номер модуля.
     * @param array<string, mixed> $raw             Полный исходный набор данных модуля.
     */
    public function __construct(
        public string $name,
        public ?string $softwareVersion,
        public ?string $hardwareVersion,
        public ?string $serialNumber,
        public array $raw,
    ) {
    }

    /**
     * Создаёт DTO из массива, полученного от принтера.
     *
     * Неизвестные поля сохраняются в raw, чтобы SDK не терял данные
     * новых версий прошивки.
     *
     * @param array<string, mixed> $data Данные модуля.
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: self::stringValue($data['name'] ?? null) ?? 'unknown',
            softwareVersion: self::stringValue($data['sw_ver'] ?? null),
            hardwareVersion: self::stringValue($data['hw_ver'] ?? null),
            serialNumber: self::stringValue($data['sn'] ?? null),
            raw: $data,
        );
    }

    /**
     * Преобразует поддерживаемое значение в непустую строку.
     *
     * Числовые значения также преобразуются в строку.
     *
     * @param mixed $value Исходное значение.
     *
     * @return string|null
     */
    private static function stringValue(mixed $value): ?string
    {
        if (is_string($value)) {
            $value = trim($value);

            return $value !== ''
                ? $value
                : null;
        }

        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }

        return null;
    }

    /**
     * Проверяет, является ли модуль основным OTA-модулем принтера.
     *
     * Основная версия прошивки обычно находится в модуле с именем ota.
     *
     * @return bool
     */
    public function isOta(): bool
    {
        return strtolower($this->name) === 'ota';
    }
}