<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Firmware\DTO;

/**
 * Описывает текущее состояние процесса обновления прошивки.
 *
 * Данные берутся из секции print.upgrade_state полного состояния
 * принтера.
 */
final readonly class FirmwareUpgradeState
{
    /**
     * Создаёт состояние обновления прошивки.
     *
     * @param string|null                $status           Текстовый статус операции.
     * @param int|null                   $progress         Прогресс обновления в процентах.
     * @param string|null                $module           Обновляемый модуль.
     * @param string|null                $message          Сообщение принтера.
     * @param int|null                   $errorCode        Код ошибки обновления.
     * @param bool|null                  $forceUpgrade     Требуется ли принудительное обновление.
     * @param int|null                   $currentStateCode Внутренний код текущего состояния.
     * @param int|null                   $newVersionState  Состояние доступности новой версии.
     * @param list<array<string, mixed>> $newVersions      Список новых версий.
     * @param array<string, mixed>       $raw              Полные исходные данные.
     */
    public function __construct(
        public ?string $status,
        public ?int $progress,
        public ?string $module,
        public ?string $message,
        public ?int $errorCode,
        public ?bool $forceUpgrade,
        public ?int $currentStateCode,
        public ?int $newVersionState,
        public array $newVersions,
        public array $raw,
    ) {
    }

    /**
     * Создаёт DTO из массива состояния обновления.
     *
     * @param array<string, mixed> $data Данные print.upgrade_state.
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: self::stringValue($data['status'] ?? null),
            progress: self::progressValue($data['progress'] ?? null),
            module: self::stringValue($data['module'] ?? null),
            message: self::stringValue($data['message'] ?? null),
            errorCode: self::intValue($data['err_code'] ?? null),
            forceUpgrade: self::boolValue($data['force_upgrade'] ?? null),
            currentStateCode: self::intValue($data['cur_state_code'] ?? null),
            newVersionState: self::intValue($data['new_version_state'] ?? null),
            newVersions: self::arrayList($data['new_ver_list'] ?? null),
            raw: $data,
        );
    }

    /**
     * Преобразует значение в непустую строку.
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
     * Преобразует значение прогресса в целое число.
     *
     * Поддерживаются числа и строки вида "25" или "25%".
     *
     * @param mixed $value Исходное значение.
     *
     * @return int|null
     */
    private static function progressValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return max(0, min(100, $value));
        }

        if (is_float($value)) {
            return max(0, min(100, (int)$value));
        }

        if (!is_string($value)) {
            return null;
        }

        if (preg_match('/\d+/', $value, $matches) !== 1) {
            return null;
        }

        return max(0, min(100, (int)$matches[0]));
    }

    /**
     * Преобразует числовое значение в int.
     *
     * @param mixed $value Исходное значение.
     *
     * @return int|null
     */
    private static function intValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int)$value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int)$value;
        }

        return null;
    }

    /**
     * Преобразует поддерживаемое значение в bool.
     *
     * @param mixed $value Исходное значение.
     *
     * @return bool|null
     */
    private static function boolValue(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return match ($value) {
                0       => false,
                1       => true,
                default => null,
            };
        }

        if (!is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            '0', 'false', 'off', 'disable', 'disabled' => false,
            '1', 'true', 'on', 'enable', 'enabled'     => true,
            default                                    => null,
        };
    }

    /**
     * Возвращает список массивов из произвольного значения.
     *
     * Некорректные элементы исключаются.
     *
     * @param mixed $value Исходное значение.
     *
     * @return list<array<string, mixed>>
     */
    private static function arrayList(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return [];
        }

        return array_values(
            array_filter(
                $value,
                static fn(mixed $item): bool => is_array($item),
            ),
        );
    }

    /**
     * Проверяет, выполняется ли обновление прошивки.
     *
     * Метод использует статус, прогресс и имя активного модуля.
     *
     * @return bool
     */
    public function isRunning(): bool
    {
        if ($this->progress !== null && $this->progress > 0 && $this->progress < 100) {
            return true;
        }

        if ($this->module !== null) {
            return true;
        }

        return in_array(
            strtolower($this->status ?? ''),
            [
                'downloading',
                'download',
                'installing',
                'upgrading',
                'updating',
            ],
            true,
        );
    }

    /**
     * Проверяет наличие ошибки обновления.
     *
     * @return bool
     */
    public function hasError(): bool
    {
        return $this->errorCode !== null
            && $this->errorCode !== 0;
    }
}