<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Fan;

use Closure;
use Hopex\BambuLab\Printer\Exceptions\UnsupportedCapabilityException;
use InvalidArgumentException;

/**
 * Предоставляет API управления вентиляторами принтера.
 *
 * Через этот класс можно управлять:
 *
 * - вентилятором охлаждения печатаемой модели;
 * - дополнительным боковым вентилятором;
 * - вентилятором камеры принтера.
 *
 * Скорость передаётся в диапазоне от 0 до 255:
 *
 * - 0 полностью выключает вентилятор;
 * - 255 включает максимальную скорость.
 *
 * Не все модели принтеров имеют дополнительный или камерный вентилятор.
 */
final readonly class FanApi
{
    /**
     * Номер вентилятора охлаждения печатаемой модели.
     */
    private const int PART_FAN_NUMBER = 1;

    /**
     * Номер дополнительного бокового вентилятора.
     */
    private const int AUXILIARY_FAN_NUMBER = 2;

    /**
     * Номер вентилятора камеры принтера.
     */
    private const int CHAMBER_FAN_NUMBER = 3;

    /**
     * Минимальная скорость вентилятора.
     */
    private const int MIN_SPEED = 0;

    /**
     * Максимальная скорость вентилятора.
     */
    private const int MAX_SPEED = 255;

    /**
     * Минимальная скорость вентилятора в процентах.
     */
    private const int MIN_PERCENT = 0;

    /**
     * Максимальная скорость вентилятора в процентах.
     */
    private const int MAX_PERCENT = 100;

    /**
     * Создаёт API управления вентиляторами.
     *
     * @param Closure          $sender                     Отправитель G-code команды.
     * @param Closure(): ?int  $partSpeedResolver          Получатель текущей скорости
     *                                                     вентилятора охлаждения модели.
     * @param Closure(): ?int  $auxiliarySpeedResolver     Получатель текущей скорости
     *                                                     дополнительного вентилятора.
     * @param Closure(): ?int  $chamberSpeedResolver       Получатель текущей скорости
     *                                                     вентилятора камеры.
     * @param Closure(): ?bool $auxiliaryAvailableResolver Проверка наличия
     *                                                     дополнительного вентилятора.
     * @param Closure(): ?bool $chamberAvailableResolver   Проверка наличия
     *                                                     вентилятора камеры.
     */
    public function __construct(
        private Closure $sender,
        private Closure $partSpeedResolver,
        private Closure $auxiliarySpeedResolver,
        private Closure $chamberSpeedResolver,
        private Closure $auxiliaryAvailableResolver,
        private Closure $chamberAvailableResolver,
    ) {
    }

    /**
     * Возвращает текущую скорость вентилятора охлаждения модели.
     *
     * @return int|null Скорость от 0 до 255 или null,
     *                  если принтер ещё не передал значение.
     */
    public function part(): ?int
    {
        return ($this->partSpeedResolver)();
    }

    /**
     * Возвращает текущую скорость дополнительного вентилятора.
     *
     * Не все модели принтеров имеют этот вентилятор.
     *
     * @return int|null Скорость от 0 до 255 или null.
     */
    public function auxiliary(): ?int
    {
        return ($this->auxiliarySpeedResolver)();
    }

    /**
     * Возвращает текущую скорость вентилятора камеры.
     *
     * Не все модели принтеров имеют этот вентилятор.
     *
     * @return int|null Скорость от 0 до 255 или null.
     */
    public function chamber(): ?int
    {
        return ($this->chamberSpeedResolver)();
    }

    /**
     * Устанавливает скорость вентилятора охлаждения модели в процентах.
     *
     * Процент автоматически преобразуется в диапазон от 0 до 255.
     *
     * @param int $percent Скорость от 0 до 100 процентов.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если процент выходит
     *                                  за допустимый диапазон.
     */
    public function setPartPercent(int $percent): bool
    {
        return $this->setPart(
            $this->percentToSpeed($percent),
        );
    }

    /**
     * Устанавливает скорость вентилятора охлаждения модели.
     *
     * Используется команда M106 P1.
     *
     * @param int $speed Скорость от 0 до 255.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если скорость выходит
     *                                  за допустимый диапазон.
     */
    public function setPart(int $speed): bool
    {
        return $this->setFanSpeed(
            fanNumber: self::PART_FAN_NUMBER,
            speed: $speed,
        );
    }

    /**
     * Отправляет команду установки скорости указанного вентилятора.
     *
     * @param int $fanNumber Номер вентилятора в протоколе принтера.
     * @param int $speed     Скорость от 0 до 255.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если скорость выходит
     *                                  за допустимый диапазон.
     */
    private function setFanSpeed(
        int $fanNumber,
        int $speed,
    ): bool {
        $this->validateSpeed($speed);

        return ($this->sender)(
            sprintf(
                'M106 P%d S%d',
                $fanNumber,
                $speed,
            ),
        );
    }

    /**
     * Проверяет числовую скорость вентилятора.
     *
     * @param int $speed Скорость от 0 до 255.
     *
     * @throws InvalidArgumentException Если скорость выходит
     *                                  за допустимый диапазон.
     */
    private function validateSpeed(int $speed): void
    {
        if (
            $speed < self::MIN_SPEED
            || $speed > self::MAX_SPEED
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'Fan speed must be between %d and %d.',
                    self::MIN_SPEED,
                    self::MAX_SPEED,
                ),
            );
        }
    }

    /**
     * Преобразует процент скорости в значение от 0 до 255.
     *
     * @param int $percent Скорость от 0 до 100 процентов.
     *
     * @return int Скорость в диапазоне от 0 до 255.
     *
     * @throws InvalidArgumentException Если процент выходит
     *                                  за допустимый диапазон.
     */
    private function percentToSpeed(int $percent): int
    {
        if (
            $percent < self::MIN_PERCENT
            || $percent > self::MAX_PERCENT
        ) {
            throw new InvalidArgumentException(
                sprintf(
                    'Fan speed percentage must be between %d and %d.',
                    self::MIN_PERCENT,
                    self::MAX_PERCENT,
                ),
            );
        }

        return (int)round(
            self::MAX_SPEED * ($percent / self::MAX_PERCENT),
        );
    }

    /**
     * Устанавливает скорость дополнительного вентилятора в процентах.
     *
     * Процент автоматически преобразуется в диапазон от 0 до 255.
     *
     * @param int $percent Скорость от 0 до 100 процентов.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если процент выходит
     *                                  за допустимый диапазон.
     */
    public function setAuxiliaryPercent(int $percent): bool
    {
        return $this->setAuxiliary(
            $this->percentToSpeed($percent),
        );
    }

    /**
     * Устанавливает скорость дополнительного бокового вентилятора.
     *
     * @param int $speed Скорость от 0 до 255.
     *
     * @return bool
     *
     * @throws UnsupportedCapabilityException Если вентилятор отсутствует.
     */
    public function setAuxiliary(int $speed): bool
    {
        if (($this->auxiliaryAvailableResolver)() === false) {
            throw UnsupportedCapabilityException::auxiliaryFan();
        }

        return $this->setFanSpeed(
            fanNumber: self::AUXILIARY_FAN_NUMBER,
            speed: $speed,
        );
    }

    /**
     * Устанавливает скорость вентилятора камеры в процентах.
     *
     * Процент автоматически преобразуется в диапазон от 0 до 255.
     *
     * @param int $percent Скорость от 0 до 100 процентов.
     *
     * @return bool true, если команда успешно передана транспорту.
     *
     * @throws InvalidArgumentException Если процент выходит
     *                                  за допустимый диапазон.
     */
    public function setChamberPercent(int $percent): bool
    {
        return $this->setChamber(
            $this->percentToSpeed($percent),
        );
    }

    /**
     * Устанавливает скорость вентилятора камеры.
     *
     * @param int $speed Скорость от 0 до 255.
     *
     * @return bool
     *
     * @throws UnsupportedCapabilityException Если вентилятор отсутствует.
     */
    public function setChamber(int $speed): bool
    {
        if (($this->chamberAvailableResolver)() === false) {
            throw UnsupportedCapabilityException::chamberFan();
        }

        return $this->setFanSpeed(
            fanNumber: self::CHAMBER_FAN_NUMBER,
            speed: $speed,
        );
    }

    /**
     * Выключает все поддерживаемые вентиляторы.
     *
     * Команды отправляются последовательно. Метод возвращает true,
     * только если все команды успешно переданы транспорту.
     *
     * Следует учитывать, что не каждая модель физически имеет
     * вентиляторы P2 и P3.
     *
     * @return bool true, если все команды успешно отправлены.
     */
    public function turnOffAll(): bool
    {
        $result = $this->turnOffPart();

        if (($this->auxiliaryAvailableResolver)() !== false) {
            $result = $this->turnOffAuxiliary() && $result;
        }

        if (($this->chamberAvailableResolver)() !== false) {
            $result = $this->turnOffChamber() && $result;
        }

        return $result;
    }

    /**
     * Выключает вентилятор охлаждения модели.
     *
     * @return bool true, если команда успешно передана транспорту.
     */
    public function turnOffPart(): bool
    {
        return $this->setPart(self::MIN_SPEED);
    }

    /**
     * Выключает дополнительный боковой вентилятор.
     *
     * @return bool true, если команда успешно передана транспорту.
     */
    public function turnOffAuxiliary(): bool
    {
        return $this->setAuxiliary(self::MIN_SPEED);
    }

    /**
     * Выключает вентилятор камеры.
     *
     * @return bool true, если команда успешно передана транспорту.
     */
    public function turnOffChamber(): bool
    {
        return $this->setChamber(self::MIN_SPEED);
    }

    /**
     * Проверяет наличие дополнительного бокового вентилятора.
     *
     * Не все модели принтеров оснащены этим вентилятором.
     * До получения информации о возможностях принтера метод
     * может вернуть null.
     *
     * @return bool|null
     *         - true, если вентилятор поддерживается;
     *         - false, если вентилятор отсутствует;
     *         - null, если возможности принтера ещё не определены.
     */
    public function hasAuxiliary(): ?bool
    {
        return ($this->auxiliaryAvailableResolver)();
    }

    /**
     * Проверяет наличие вентилятора камеры.
     *
     * Не все модели принтеров оснащены этим вентилятором.
     * До получения информации о возможностях принтера метод
     * может вернуть null.
     *
     * @return bool|null
     *         - true, если вентилятор поддерживается;
     *         - false, если вентилятор отсутствует;
     *         - null, если возможности принтера ещё не определены.
     */
    public function hasChamber(): ?bool
    {
        return ($this->chamberAvailableResolver)();
    }
}