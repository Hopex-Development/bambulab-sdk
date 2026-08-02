<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Firmware;

use Hopex\BambuLab\Firmware\DTO\FirmwareModule;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет создание и вспомогательные методы модуля прошивки.
 */
final class FirmwareModuleTest extends TestCase
{
    /**
     * Проверяет сохранение данных, переданных через конструктор.
     */
    public function testItStoresConstructorValues(): void
    {
        $raw = [
            'name' => 'mc',
            'sw_ver' => '00.00.22.34',
            'hw_ver' => 'MC07',
            'sn' => '01D06B4C2003529',
        ];

        $module = new FirmwareModule(
            name: 'mc',
            softwareVersion: '00.00.22.34',
            hardwareVersion: 'MC07',
            serialNumber: '01D06B4C2003529',
            raw: $raw,
        );

        self::assertSame('mc', $module->name);
        self::assertSame('00.00.22.34', $module->softwareVersion);
        self::assertSame('MC07', $module->hardwareVersion);
        self::assertSame('01D06B4C2003529', $module->serialNumber);
        self::assertSame($raw, $module->raw);
    }

    /**
     * Проверяет создание DTO из полного ответа принтера.
     */
    public function testItCreatesModuleFromArray(): void
    {
        $data = [
            'name' => 'esp32',
            'sw_ver' => '01.07.23.22',
            'hw_ver' => 'AP04',
            'sn' => '01P00C510900280',
        ];

        $module = FirmwareModule::fromArray($data);

        self::assertSame('esp32', $module->name);
        self::assertSame('01.07.23.22', $module->softwareVersion);
        self::assertSame('AP04', $module->hardwareVersion);
        self::assertSame('01P00C510900280', $module->serialNumber);
        self::assertSame($data, $module->raw);
    }

    /**
     * Проверяет удаление пробелов вокруг строковых значений.
     */
    public function testItTrimsStringValues(): void
    {
        $module = FirmwareModule::fromArray([
            'name' => '  ota  ',
            'sw_ver' => '  01.05.01.00  ',
            'hw_ver' => '  OTA  ',
            'sn' => '  01P00C510900280  ',
        ]);

        self::assertSame('ota', $module->name);
        self::assertSame('01.05.01.00', $module->softwareVersion);
        self::assertSame('OTA', $module->hardwareVersion);
        self::assertSame('01P00C510900280', $module->serialNumber);
    }

    /**
     * Проверяет преобразование числовых значений в строки.
     */
    public function testItConvertsNumericValuesToStrings(): void
    {
        $module = FirmwareModule::fromArray([
            'name' => 123,
            'sw_ver' => 1.5,
            'hw_ver' => 7,
            'sn' => 100500,
        ]);

        self::assertSame('123', $module->name);
        self::assertSame('1.5', $module->softwareVersion);
        self::assertSame('7', $module->hardwareVersion);
        self::assertSame('100500', $module->serialNumber);
    }

    /**
     * Проверяет имя unknown при отсутствии валидного имени модуля.
     */
    public function testItUsesUnknownNameWhenNameIsMissing(): void
    {
        $module = FirmwareModule::fromArray([]);

        self::assertSame('unknown', $module->name);
    }

    /**
     * Проверяет имя unknown для пустой строки.
     */
    public function testItUsesUnknownNameForEmptyString(): void
    {
        $module = FirmwareModule::fromArray([
            'name' => '   ',
        ]);

        self::assertSame('unknown', $module->name);
    }

    /**
     * Проверяет null для отсутствующих необязательных значений.
     */
    public function testItUsesNullForMissingOptionalValues(): void
    {
        $module = FirmwareModule::fromArray([
            'name' => 'mc',
        ]);

        self::assertNull($module->softwareVersion);
        self::assertNull($module->hardwareVersion);
        self::assertNull($module->serialNumber);
    }

    /**
     * Проверяет null для неподдерживаемых типов значений.
     */
    public function testItRejectsUnsupportedValueTypes(): void
    {
        $module = FirmwareModule::fromArray([
            'name' => [],
            'sw_ver' => true,
            'hw_ver' => new \stdClass(),
            'sn' => [],
        ]);

        self::assertSame('unknown', $module->name);
        self::assertNull($module->softwareVersion);
        self::assertNull($module->hardwareVersion);
        self::assertNull($module->serialNumber);
    }

    /**
     * Проверяет сохранение неизвестных полей в raw.
     */
    public function testItPreservesUnknownFieldsInRawData(): void
    {
        $data = [
            'name' => 'th',
            'sw_ver' => '00.00.07.12',
            'unknown_field' => [
                'value' => 123,
            ],
        ];

        $module = FirmwareModule::fromArray($data);

        self::assertSame($data, $module->raw);

        self::assertSame(
            123,
            $module->raw['unknown_field']['value'],
        );
    }

    /**
     * Проверяет определение основного OTA-модуля.
     */
    public function testItDetectsOtaModule(): void
    {
        self::assertTrue(
            FirmwareModule::fromArray([
                'name' => 'ota',
            ])->isOta(),
        );

        self::assertTrue(
            FirmwareModule::fromArray([
                'name' => 'OTA',
            ])->isOta(),
        );

        self::assertTrue(
            FirmwareModule::fromArray([
                'name' => 'OtA',
            ])->isOta(),
        );
    }

    /**
     * Проверяет, что другие модули не считаются OTA.
     */
    public function testItRejectsNonOtaModules(): void
    {
        self::assertFalse(
            FirmwareModule::fromArray([
                'name' => 'mc',
            ])->isOta(),
        );

        self::assertFalse(
            FirmwareModule::fromArray([
                'name' => 'esp32',
            ])->isOta(),
        );

        self::assertFalse(
            FirmwareModule::fromArray([])->isOta(),
        );
    }
}