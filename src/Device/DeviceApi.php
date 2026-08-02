<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Device;

use Closure;
use Hopex\BambuLab\Printer\DTO\PrinterCapabilities;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

/**
 * Предоставляет общую информацию о принтере и его возможностях.
 *
 * Часть данных берётся из PrinterCredentials, остальные значения
 * получаются из текущего PrinterState через переданные обработчики.
 *
 * Методы этого API не отправляют команды принтеру.
 */
final readonly class DeviceApi
{
    /**
     * Создаёт API информации об устройстве.
     *
     * @param PrinterCredentials             $credentials             Учётные данные принтера.
     * @param Closure(): ?string             $wifiSignalResolver      Получатель уровня Wi-Fi.
     * @param Closure(): ?string             $nozzleTypeResolver      Получатель типа сопла.
     * @param Closure(): ?float              $nozzleDiameterResolver  Получатель диаметра сопла.
     * @param Closure(): ?bool               $sdCardResolver          Получатель состояния SD-карты.
     * @param Closure(): bool                $amsResolver             Проверка наличия AMS.
     * @param Closure(): ?bool               $cameraAvailableResolver Проверка наличия камеры.
     * @param Closure(): ?bool               $cameraRecordingResolver Получатель состояния записи камеры.
     * @param Closure(): ?bool               $timelapseResolver       Получатель состояния таймлапса.
     * @param Closure(): ?string             $lifecycleResolver       Получатель режима жизненного цикла.
     * @param Closure(): PrinterCapabilities $capabilitiesResolver    Получатель возможностей принтера.
     */
    public function __construct(
        private PrinterCredentials $credentials,
        private Closure $wifiSignalResolver,
        private Closure $nozzleTypeResolver,
        private Closure $nozzleDiameterResolver,
        private Closure $sdCardResolver,
        private Closure $amsResolver,
        private Closure $cameraAvailableResolver,
        private Closure $cameraRecordingResolver,
        private Closure $timelapseResolver,
        private Closure $lifecycleResolver,
        private Closure $capabilitiesResolver,
    ) {
    }

    /**
     * Возвращает аппаратные возможности принтера.
     *
     * Возможности формируются на основании текущего полного состояния
     * и настроенных температурных ограничений SDK.
     *
     * @return PrinterCapabilities
     */
    public function capabilities(): PrinterCapabilities
    {
        return ($this->capabilitiesResolver)();
    }

    /**
     * Возвращает сетевой адрес принтера.
     *
     * Значение берётся из PrinterCredentials и может быть IP-адресом
     * либо именем хоста.
     *
     * @return string Адрес принтера.
     */
    public function host(): string
    {
        return $this->credentials->host;
    }

    /**
     * Возвращает серийный номер принтера.
     *
     * @return string Серийный номер принтера.
     */
    public function serialNumber(): string
    {
        return $this->credentials->serialNumber;
    }

    /**
     * Возвращает числовой уровень сигнала Wi-Fi.
     *
     * Из строкового значения вида "-52dBm" извлекается число -52.
     *
     * @return int|null Уровень сигнала в dBm или null.
     */
    public function wifiSignalDbm(): ?int
    {
        $signal = $this->wifiSignal();

        if ($signal === null) {
            return null;
        }

        if (preg_match('/-?\d+/', $signal, $matches) !== 1) {
            return null;
        }

        return (int)$matches[0];
    }

    /**
     * Возвращает уровень сигнала Wi-Fi.
     *
     * Принтер обычно передаёт значение в строковом формате, например:
     * -52dBm.
     *
     * @return string|null Уровень сигнала или null, если значение не получено.
     */
    public function wifiSignal(): ?string
    {
        return ($this->wifiSignalResolver)();
    }

    /**
     * Возвращает тип установленного сопла.
     *
     * Пример значения: stainless_steel.
     *
     * @return string|null Тип сопла или null.
     */
    public function nozzleType(): ?string
    {
        return ($this->nozzleTypeResolver)();
    }

    /**
     * Возвращает диаметр установленного сопла.
     *
     * @return float|null Диаметр сопла в миллиметрах или null.
     */
    public function nozzleDiameter(): ?float
    {
        return ($this->nozzleDiameterResolver)();
    }

    /**
     * Проверяет доступность SD-карты.
     *
     * @return bool|null true, если SD-карта доступна;
     *                   false, если недоступна;
     *                   null, если данные ещё не получены.
     */
    public function hasSdCard(): ?bool
    {
        return ($this->sdCardResolver)();
    }

    /**
     * Проверяет наличие подключённой системы AMS.
     *
     * @return bool true, если принтер сообщил о подключённом AMS.
     */
    public function hasAms(): bool
    {
        return ($this->amsResolver)();
    }

    /**
     * Проверяет наличие встроенной камеры.
     *
     * @return bool|null true, если камера доступна;
     *                   false, если камера отсутствует;
     *                   null, если данные ещё не получены.
     */
    public function cameraAvailable(): ?bool
    {
        return ($this->cameraAvailableResolver)();
    }

    /**
     * Проверяет, включена ли запись встроенной камерой.
     *
     * @return bool|null true, если запись включена;
     *                   false, если выключена;
     *                   null, если состояние неизвестно.
     */
    public function cameraRecordingEnabled(): ?bool
    {
        return ($this->cameraRecordingResolver)();
    }

    /**
     * Проверяет, включена ли запись таймлапса.
     *
     * @return bool|null true, если таймлапс включён;
     *                   false, если выключен;
     *                   null, если состояние неизвестно.
     */
    public function timelapseEnabled(): ?bool
    {
        return ($this->timelapseResolver)();
    }

    /**
     * Возвращает режим жизненного цикла принтера.
     *
     * В полученном состоянии принтер передавал значение product.
     *
     * @return string|null Режим жизненного цикла или null.
     */
    public function lifecycle(): ?string
    {
        return ($this->lifecycleResolver)();
    }
}