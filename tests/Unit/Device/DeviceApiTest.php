<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Device;

use Hopex\BambuLab\Device\DeviceApi;
use Hopex\BambuLab\Printer\DTO\PrinterCapabilities;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет получение общей информации о принтере
 * и его аппаратных возможностях.
 */
final class DeviceApiTest extends TestCase
{
    /**
     * Проверяет получение адреса и серийного номера
     * из учётных данных принтера.
     */
    public function testItReturnsCredentialValues(): void
    {
        $api = $this->createApi(
        // host: '192.168.50.104',
        // serialNumber: '01P00C510900280',
        );

        self::assertSame(
            '192.168.50.104',
            $api->host(),
        );

        self::assertSame(
            '01P00C510900280',
            $api->serialNumber(),
        );
    }

    /**
     * Проверяет получение строкового уровня сигнала Wi-Fi.
     */
    public function testItReturnsWifiSignal(): void
    {
        $api = $this->createApi(
            wifiSignal: '-52dBm',
        );

        self::assertSame(
            '-52dBm',
            $api->wifiSignal(),
        );
    }

    /**
     * Проверяет извлечение числового уровня сигнала Wi-Fi.
     */
    public function testItReturnsWifiSignalDbm(): void
    {
        $api = $this->createApi(
            wifiSignal: '-52dBm',
        );

        self::assertSame(
            -52,
            $api->wifiSignalDbm(),
        );
    }

    /**
     * Проверяет извлечение положительного числового значения
     * из строки сигнала.
     */
    public function testItParsesPositiveWifiSignalValue(): void
    {
        $api = $this->createApi(
            wifiSignal: '42 dBm',
        );

        self::assertSame(
            42,
            $api->wifiSignalDbm(),
        );
    }

    /**
     * Проверяет отсутствие числового сигнала,
     * если значение ещё не было получено.
     */
    public function testItReturnsNullWhenWifiSignalIsUnknown(): void
    {
        $api = $this->createApi(
        // wifiSignal: null,
        );

        self::assertNull($api->wifiSignal());
        self::assertNull($api->wifiSignalDbm());
    }

    /**
     * Проверяет обработку строки сигнала без числа.
     */
    public function testItReturnsNullForInvalidWifiSignal(): void
    {
        $api = $this->createApi(
            wifiSignal: 'unknown',
        );

        self::assertSame(
            'unknown',
            $api->wifiSignal(),
        );

        self::assertNull(
            $api->wifiSignalDbm(),
        );
    }

    /**
     * Проверяет получение типа и диаметра сопла.
     */
    public function testItReturnsNozzleInformation(): void
    {
        $api = $this->createApi(
            nozzleType: 'stainless_steel',
            nozzleDiameter: 0.4,
        );

        self::assertSame(
            'stainless_steel',
            $api->nozzleType(),
        );

        self::assertSame(
            0.4,
            $api->nozzleDiameter(),
        );
    }

    /**
     * Проверяет неизвестные данные сопла.
     */
    public function testItSupportsUnknownNozzleInformation(): void
    {
        $api = $this->createApi(
            // nozzleType: null,
            // nozzleDiameter: null,
        );

        self::assertNull($api->nozzleType());
        self::assertNull($api->nozzleDiameter());
    }

    /**
     * Проверяет доступность SD-карты.
     */
    public function testItReturnsSdCardState(): void
    {
        self::assertTrue(
            $this->createApi(
                sdCard: true,
            )->hasSdCard(),
        );

        self::assertFalse(
            $this->createApi(
                sdCard: false,
            )->hasSdCard(),
        );

        self::assertNull(
            $this->createApi(
                // sdCard: null,
            )->hasSdCard(),
        );
    }

    /**
     * Проверяет наличие AMS.
     */
    public function testItReturnsAmsState(): void
    {
        self::assertTrue(
            $this->createApi(
                ams: true,
            )->hasAms(),
        );

        self::assertFalse(
            $this->createApi(
                // ams: false,
            )->hasAms(),
        );
    }

    /**
     * Проверяет доступность камеры.
     */
    public function testItReturnsCameraAvailability(): void
    {
        self::assertTrue(
            $this->createApi(
                cameraAvailable: true,
            )->cameraAvailable(),
        );

        self::assertFalse(
            $this->createApi(
                cameraAvailable: false,
            )->cameraAvailable(),
        );

        self::assertNull(
            $this->createApi(
                // cameraAvailable: null,
            )->cameraAvailable(),
        );
    }

    /**
     * Проверяет состояние записи камеры.
     */
    public function testItReturnsCameraRecordingState(): void
    {
        self::assertTrue(
            $this->createApi(
                cameraRecording: true,
            )->cameraRecordingEnabled(),
        );

        self::assertFalse(
            $this->createApi(
                cameraRecording: false,
            )->cameraRecordingEnabled(),
        );

        self::assertNull(
            $this->createApi(
                // cameraRecording: null,
            )->cameraRecordingEnabled(),
        );
    }

    /**
     * Проверяет состояние таймлапса.
     */
    public function testItReturnsTimelapseState(): void
    {
        self::assertTrue(
            $this->createApi(
                timelapse: true,
            )->timelapseEnabled(),
        );

        self::assertFalse(
            $this->createApi(
                timelapse: false,
            )->timelapseEnabled(),
        );

        self::assertNull(
            $this->createApi(
                // timelapse: null,
            )->timelapseEnabled(),
        );
    }

    /**
     * Проверяет получение режима жизненного цикла.
     */
    public function testItReturnsLifecycle(): void
    {
        $api = $this->createApi(
            lifecycle: 'product',
        );

        self::assertSame(
            'product',
            $api->lifecycle(),
        );
    }

    /**
     * Проверяет неизвестный режим жизненного цикла.
     */
    public function testItSupportsUnknownLifecycle(): void
    {
        $api = $this->createApi(
            // lifecycle: null,
        );

        self::assertNull(
            $api->lifecycle(),
        );
    }

    /**
     * Проверяет возврат объекта аппаратных возможностей.
     */
    public function testItReturnsPrinterCapabilities(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: false,
            sdCard: true,
            auxiliaryFan: true,
            chamberFan: false,
            maximumBedTemperature: 120,
            maximumNozzleTemperature: 300,
        );

        $api = $this->createApi(
            capabilities: $capabilities,
        );

        self::assertSame(
            $capabilities,
            $api->capabilities(),
        );

        self::assertTrue(
            $api->capabilities()->hasCamera(),
        );

        self::assertFalse(
            $api->capabilities()->hasAms(),
        );

        self::assertSame(
            120,
            $api->capabilities()->maximumBedTemperature(),
        );

        self::assertSame(
            300,
            $api->capabilities()->maximumNozzleTemperature(),
        );
    }

    /**
     * Создаёт DeviceApi с тестовыми значениями.
     *
     * @param string                   $host            Адрес принтера.
     * @param string                   $serialNumber    Серийный номер.
     * @param string|null              $wifiSignal      Уровень Wi-Fi.
     * @param string|null              $nozzleType      Тип сопла.
     * @param float|null               $nozzleDiameter  Диаметр сопла.
     * @param bool|null                $sdCard          Доступность SD-карты.
     * @param bool                     $ams             Наличие AMS.
     * @param bool|null                $cameraAvailable Наличие камеры.
     * @param bool|null                $cameraRecording Состояние записи камеры.
     * @param bool|null                $timelapse       Состояние таймлапса.
     * @param string|null              $lifecycle       Режим жизненного цикла.
     * @param PrinterCapabilities|null $capabilities    Возможности принтера.
     */
    private function createApi(
        string $host = '192.168.50.104',            // Установить свое значение
        string $serialNumber = '01P00C510900280',   // Установить свое значение
        ?string $wifiSignal = null,
        ?string $nozzleType = null,
        ?float $nozzleDiameter = null,
        ?bool $sdCard = null,
        bool $ams = false,
        ?bool $cameraAvailable = null,
        ?bool $cameraRecording = null,
        ?bool $timelapse = null,
        ?string $lifecycle = null,
        ?PrinterCapabilities $capabilities = null,
    ): DeviceApi {
        $capabilities ??= new PrinterCapabilities(
            camera: null,
            ams: null,
            sdCard: null,
            auxiliaryFan: null,
            chamberFan: null,
            maximumBedTemperature: 120,
            maximumNozzleTemperature: 300,
        );

        return new DeviceApi(
            credentials: new PrinterCredentials(
                host: $host,
                accessCode: 'test-access-code',
                serialNumber: $serialNumber,
            ),
            wifiSignalResolver: static fn(): ?string => $wifiSignal,
            nozzleTypeResolver: static fn(): ?string => $nozzleType,
            nozzleDiameterResolver: static fn(): ?float => $nozzleDiameter,
            sdCardResolver: static fn(): ?bool => $sdCard,
            amsResolver: static fn(): bool => $ams,
            cameraAvailableResolver: static fn(): ?bool => $cameraAvailable,
            cameraRecordingResolver: static fn(): ?bool => $cameraRecording,
            timelapseResolver: static fn(): ?bool => $timelapse,
            lifecycleResolver: static fn(): ?string => $lifecycle,
            capabilitiesResolver: static fn(): PrinterCapabilities => $capabilities,
        );
    }
}