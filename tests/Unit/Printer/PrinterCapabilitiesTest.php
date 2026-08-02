<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Printer;

use Hopex\BambuLab\Printer\DTO\PrinterCapabilities;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет описание аппаратных возможностей принтера.
 */
final class PrinterCapabilitiesTest extends TestCase
{
    /**
     * Проверяет сохранение известных аппаратных возможностей.
     */
    public function testItReturnsKnownCapabilities(): void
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

        self::assertTrue($capabilities->hasCamera());
        self::assertFalse($capabilities->hasAms());
        self::assertTrue($capabilities->hasSdCard());
        self::assertTrue($capabilities->hasAuxiliaryFan());
        self::assertFalse($capabilities->hasChamberFan());

        self::assertSame(
            120,
            $capabilities->maximumBedTemperature(),
        );

        self::assertSame(
            300,
            $capabilities->maximumNozzleTemperature(),
        );
    }

    /**
     * Проверяет поддержку неопределённых возможностей.
     *
     * Значение null означает, что SDK пока не получил достаточно
     * информации для определения наличия оборудования.
     */
    public function testItSupportsUnresolvedCapabilities(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: null,
            ams: null,
            sdCard: null,
            auxiliaryFan: null,
            chamberFan: null,
            maximumBedTemperature: 120,
            maximumNozzleTemperature: 300,
        );

        self::assertNull($capabilities->hasCamera());
        self::assertNull($capabilities->hasAms());
        self::assertNull($capabilities->hasSdCard());
        self::assertNull($capabilities->hasAuxiliaryFan());
        self::assertNull($capabilities->hasChamberFan());

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет полностью определённый набор возможностей.
     *
     * Для isResolved() важен не положительный результат возможности,
     * а отсутствие значений null.
     */
    public function testItIsResolvedWhenAllCapabilitiesAreKnown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: false,
            ams: false,
            sdCard: false,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertTrue(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет, что одного неизвестного значения достаточно,
     * чтобы набор возможностей считался неопределённым.
     */
    public function testItIsNotResolvedWhenCameraIsUnknown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: null,
            ams: false,
            sdCard: true,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет, что одного неизвестного значения достаточно,
     * чтобы набор возможностей считался неопределённым.
     */
    public function testItIsNotResolvedWhenAmsIsUnknown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: null,
            sdCard: true,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет, что одного неизвестного значения достаточно,
     * чтобы набор возможностей считался неопределённым.
     */
    public function testItIsNotResolvedWhenSdCardIsUnknown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: false,
            sdCard: null,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет, что одного неизвестного значения достаточно,
     * чтобы набор возможностей считался неопределённым.
     */
    public function testItIsNotResolvedWhenAuxiliaryFanIsUnknown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: false,
            sdCard: true,
            auxiliaryFan: null,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет, что одного неизвестного значения достаточно,
     * чтобы набор возможностей считался неопределённым.
     */
    public function testItIsNotResolvedWhenChamberFanIsUnknown(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: false,
            sdCard: true,
            auxiliaryFan: false,
            chamberFan: null,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse(
            $capabilities->isResolved(),
        );
    }

    /**
     * Проверяет температурные ограничения принтера.
     */
    public function testItReturnsTemperatureLimits(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: false,
            ams: false,
            sdCard: true,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 110,
            maximumNozzleTemperature: 280,
        );

        self::assertSame(
            110,
            $capabilities->maximumBedTemperature(),
        );

        self::assertSame(
            280,
            $capabilities->maximumNozzleTemperature(),
        );
    }

    /**
     * Проверяет конфигурацию принтера со всеми доступными возможностями.
     */
    public function testItSupportsAllCapabilities(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: true,
            ams: true,
            sdCard: true,
            auxiliaryFan: true,
            chamberFan: true,
            maximumBedTemperature: 120,
            maximumNozzleTemperature: 300,
        );

        self::assertTrue($capabilities->hasCamera());
        self::assertTrue($capabilities->hasAms());
        self::assertTrue($capabilities->hasSdCard());
        self::assertTrue($capabilities->hasAuxiliaryFan());
        self::assertTrue($capabilities->hasChamberFan());
        self::assertTrue($capabilities->isResolved());
    }

    /**
     * Проверяет конфигурацию принтера без дополнительных возможностей.
     */
    public function testItSupportsMissingCapabilities(): void
    {
        $capabilities = new PrinterCapabilities(
            camera: false,
            ams: false,
            sdCard: false,
            auxiliaryFan: false,
            chamberFan: false,
            maximumBedTemperature: 100,
            maximumNozzleTemperature: 260,
        );

        self::assertFalse($capabilities->hasCamera());
        self::assertFalse($capabilities->hasAms());
        self::assertFalse($capabilities->hasSdCard());
        self::assertFalse($capabilities->hasAuxiliaryFan());
        self::assertFalse($capabilities->hasChamberFan());

        /*
         * Возможности известны, даже если все они отсутствуют.
         */
        self::assertTrue($capabilities->isResolved());
    }
}