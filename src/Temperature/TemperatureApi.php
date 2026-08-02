<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Temperature;

use Closure;
use InvalidArgumentException;

/**
 * Предоставляет API управления температурами принтера.
 *
 * Через этот класс можно:
 *
 * - получить текущую и целевую температуру стола;
 * - получить текущую и целевую температуру сопла;
 * - получить температуру камеры;
 * - установить температуру стола;
 * - установить температуру сопла;
 * - отключить нагрев стола или сопла.
 *
 * Команды отправляются через GcodeApi.
 */
final readonly class TemperatureApi
{
    /**
     * Минимально допустимая температура нагревателя.
     */
    private const int MIN_TEMPERATURE = 0;

    /**
     * Создаёт API управления температурами.
     *
     * Максимальные значения передаются через конструктор, поскольку
     * допустимые температуры могут отличаться между моделями принтеров.
     *
     * Значения по умолчанию подходят для большинства принтеров Bambu Lab,
     * но позже их можно будет получать из PrinterCapabilities.
     *
     * @param Closure(string): bool $sender                          Отправитель G-code команды.
     * @param Closure(): ?float     $bedTemperatureResolver          Получатель текущей
     *                                                               температуры стола.
     * @param Closure(): ?float     $bedTargetTemperatureResolver    Получатель целевой
     *                                                               температуры стола.
     * @param Closure(): ?float     $nozzleTemperatureResolver       Получатель текущей
     *                                                               температуры сопла.
     * @param Closure(): ?float     $nozzleTargetTemperatureResolver Получатель
     *                                                               целевой температуры сопла.
     * @param Closure(): ?float     $chamberTemperatureResolver      Получатель текущей
     *                                                               температуры камеры.
     * @param int                   $maximumBedTemperature           Максимально допустимая температура стола.
     * @param int                   $maximumNozzleTemperature        Максимально допустимая температура сопла.
     */
    public function __construct(
        private Closure $sender,
        private Closure $bedTemperatureResolver,
        private Closure $bedTargetTemperatureResolver,
        private Closure $nozzleTemperatureResolver,
        private Closure $nozzleTargetTemperatureResolver,
        private Closure $chamberTemperatureResolver,
        private int $maximumBedTemperature = 120,
        private int $maximumNozzleTemperature = 300,
    ) {
        if ($this->maximumBedTemperature() <= self::MIN_TEMPERATURE) {
            throw new InvalidArgumentException(
                'Maximum bed temperature must be greater than zero.',
            );
        }

        if ($this->maximumNozzleTemperature() <= self::MIN_TEMPERATURE) {
            throw new InvalidArgumentException(
                'Maximum nozzle temperature must be greater than zero.',
            );
        }
    }

    /**
     * Возвращает максимально допустимую температуру стола.
     *
     * @return int Температура в градусах Цельсия.
     */
    public function maximumBedTemperature(): int
    {
        return $this->maximumBedTemperature;
    }

    /**
     * Возвращает максимально допустимую температуру сопла.
     *
     * @return int Температура в градусах Цельсия.
     */
    public function maximumNozzleTemperature(): int
    {
        return $this->maximumNozzleTemperature;
    }

    /**
     * Возвращает текущую температуру печатного стола.
     *
     * @return float|null Температура в градусах Цельсия или null,
     *                    если принтер ещё не передал значение.
     */
    public function bed(): ?float
    {
        return ($this->bedTemperatureResolver)();
    }

    /**
     * Возвращает целевую температуру печатного стола.
     *
     * Нулевое значение означает, что нагрев стола выключен.
     *
     * @return float|null Целевая температура в градусах Цельсия или null.
     */
    public function bedTarget(): ?float
    {
        return ($this->bedTargetTemperatureResolver)();
    }

    /**
     * Возвращает текущую температуру сопла.
     *
     * @return float|null Температура в градусах Цельсия или null,
     *                    если принтер ещё не передал значение.
     */
    public function nozzle(): ?float
    {
        return ($this->nozzleTemperatureResolver)();
    }

    /**
     * Возвращает целевую температуру сопла.
     *
     * Нулевое значение означает, что нагрев сопла выключен.
     *
     * @return float|null Целевая температура в градусах Цельсия или null.
     */
    public function nozzleTarget(): ?float
    {
        return ($this->nozzleTargetTemperatureResolver)();
    }

    /**
     * Возвращает текущую температуру камеры принтера.
     *
     * Не все модели имеют отдельный датчик температуры камеры.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function chamber(): ?float
    {
        return ($this->chamberTemperatureResolver)();
    }

    /**
     * Выключает нагрев стола и сопла.
     *
     * Команды отправляются последовательно. Метод возвращает true,
     * только если обе команды успешно переданы транспорту.
     *
     * @return bool true, если обе команды успешно отправлены.
     */
    public function turnOffAll(): bool
    {
        $bedSent = $this->turnOffBed();
        $nozzleSent = $this->turnOffNozzle();

        return $bedSent && $nozzleSent;
    }

    /**
     * Выключает нагрев печатного стола.
     *
     * Метод устанавливает целевую температуру стола в 0 градусов
     * с помощью команды M140 S0.
     *
     * @return bool true, если команда успешно передана транспорту.
     */
    public function turnOffBed(): bool
    {
        return $this->setBed(0);
    }

    /**
     * Устанавливает целевую температуру печатного стола.
     *
     * При $wait = false отправляется команда M140. Она устанавливает
     * температуру и не блокирует дальнейшее выполнение G-code принтером.
     *
     * При $wait = true отправляется команда M190. Принтер будет ожидать
     * достижения заданной температуры перед выполнением следующих
     * G-code команд.
     *
     * Сам PHP-метод не ожидает нагрева. Он завершается после отправки
     * команды транспорту.
     *
     * @param int  $temperature Температура в градусах Цельсия.
     * @param bool $wait        Должен ли принтер ожидать достижения температуры.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если температура выходит
     *                                  за допустимый диапазон.
     */
    public function setBed(
        int $temperature,
        bool $wait = false,
    ): bool {
        $this->validateTemperature(
            temperature: $temperature,
            maximum: $this->maximumBedTemperature(),
            heater: 'bed',
        );

        $command = $wait ? 'M190' : 'M140';

        return ($this->sender)(
            sprintf('%s S%d', $command, $temperature),
        );
    }

    /**
     * Проверяет температуру перед отправкой команды нагревателю.
     *
     * Нулевая температура разрешена и используется для отключения нагрева.
     *
     * @param int    $temperature Проверяемая температура.
     * @param int    $maximum     Максимально допустимая температура.
     * @param string $heater      Название нагревателя для сообщения об ошибке.
     *
     * @throws InvalidArgumentException Если значение выходит
     *                                  за допустимый диапазон.
     */
    private function validateTemperature(
        int $temperature,
        int $maximum,
        string $heater,
    ): void {
        if (
            $temperature < self::MIN_TEMPERATURE
            || $temperature > $maximum
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'The %s temperature must be between %d and %d degrees Celsius.',
                    $heater,
                    self::MIN_TEMPERATURE,
                    $maximum,
                ),
            );
        }
    }

    /**
     * Выключает нагрев сопла.
     *
     * Метод устанавливает целевую температуру сопла в 0 градусов
     * с помощью команды M104 S0.
     *
     * @return bool true, если команда успешно передана транспорту.
     */
    public function turnOffNozzle(): bool
    {
        return $this->setNozzle(0);
    }

    /**
     * Устанавливает целевую температуру сопла.
     *
     * При $wait = false отправляется команда M104. Она устанавливает
     * температуру и не блокирует дальнейшее выполнение G-code принтером.
     *
     * При $wait = true отправляется команда M109. Принтер будет ожидать
     * достижения заданной температуры перед выполнением следующих команд.
     *
     * Сам PHP-метод не ожидает нагрева. Он завершается после отправки
     * команды транспорту.
     *
     * @param int  $temperature Температура в градусах Цельсия.
     * @param bool $wait        Должен ли принтер ожидать достижения температуры.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если температура выходит
     *                                  за допустимый диапазон.
     */
    public function setNozzle(
        int $temperature,
        bool $wait = false,
    ): bool {
        $this->validateTemperature(
            temperature: $temperature,
            maximum: $this->maximumNozzleTemperature(),
            heater: 'nozzle',
        );

        $command = $wait ? 'M109' : 'M104';

        return ($this->sender)(
            sprintf('%s S%d', $command, $temperature),
        );
    }
}