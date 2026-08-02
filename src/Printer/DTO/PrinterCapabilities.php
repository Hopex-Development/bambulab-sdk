<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\DTO;

/**
 * Описывает доступные аппаратные возможности принтера.
 *
 * Значение null означает, что SDK пока не может определить наличие
 * соответствующей возможности. Обычно это происходит до получения
 * полного состояния принтера.
 */
final readonly class PrinterCapabilities
{
    /**
     * Создаёт набор возможностей принтера.
     *
     * @param bool|null $camera                   Наличие встроенной камеры.
     * @param bool|null $ams                      Наличие подключённой системы AMS.
     * @param bool|null $sdCard                   Доступность SD-карты.
     * @param bool|null $auxiliaryFan             Наличие дополнительного вентилятора.
     * @param bool|null $chamberFan               Наличие вентилятора камеры.
     * @param int       $maximumBedTemperature    Максимальная температура стола.
     * @param int       $maximumNozzleTemperature Максимальная температура сопла.
     */
    public function __construct(
        private ?bool $camera,
        private ?bool $ams,
        private ?bool $sdCard,
        private ?bool $auxiliaryFan,
        private ?bool $chamberFan,
        private int $maximumBedTemperature,
        private int $maximumNozzleTemperature,
    ) {
    }

    /**
     * Возвращает наличие встроенной камеры.
     *
     * @return bool|null true, если камера доступна;
     *                   false, если отсутствует;
     *                   null, если возможность ещё не определена.
     */
    public function hasCamera(): ?bool
    {
        return $this->camera;
    }

    /**
     * Возвращает наличие подключённой системы AMS.
     *
     * @return bool|null true, если AMS доступна;
     *                   false, если отсутствует;
     *                   null, если возможность ещё не определена.
     */
    public function hasAms(): ?bool
    {
        return $this->ams;
    }

    /**
     * Возвращает доступность SD-карты.
     *
     * @return bool|null true, если SD-карта доступна;
     *                   false, если отсутствует;
     *                   null, если состояние ещё не определено.
     */
    public function hasSdCard(): ?bool
    {
        return $this->sdCard;
    }

    /**
     * Возвращает наличие дополнительного бокового вентилятора.
     *
     * @return bool|null true, если вентилятор доступен;
     *                   false, если отсутствует;
     *                   null, если возможность ещё не определена.
     */
    public function hasAuxiliaryFan(): ?bool
    {
        return $this->auxiliaryFan;
    }

    /**
     * Возвращает наличие вентилятора камеры.
     *
     * @return bool|null true, если вентилятор доступен;
     *                   false, если отсутствует;
     *                   null, если возможность ещё не определена.
     */
    public function hasChamberFan(): ?bool
    {
        return $this->chamberFan;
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
     * Проверяет, получена ли информация обо всех аппаратных возможностях.
     *
     * @return bool
     */
    public function isResolved(): bool
    {
        return $this->camera !== null
            && $this->ams !== null
            && $this->sdCard !== null
            && $this->auxiliaryFan !== null
            && $this->chamberFan !== null;
    }
}