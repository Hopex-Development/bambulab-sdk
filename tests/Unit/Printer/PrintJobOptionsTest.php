<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Printer;

use Hopex\BambuLab\Printer\DTO\PrintJobOptions;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет параметры запуска задания печати.
 */
final class PrintJobOptionsTest extends TestCase
{
    /**
     * Проверяет значения по умолчанию.
     */
    public function testItUsesDefaultValues(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
        );

        self::assertSame('model.3mf', $options->filename);
        self::assertSame(1, $options->plate);
        self::assertTrue($options->useAms);
        self::assertSame([0], $options->amsMapping);
        self::assertSame([], $options->skipObjects);
        self::assertTrue($options->bedLeveling);
        self::assertTrue($options->flowCalibration);
        self::assertTrue($options->vibrationCalibration);
        self::assertFalse($options->layerInspection);
        self::assertFalse($options->timelapse);
    }

    /**
     * Проверяет сохранение пользовательских параметров.
     */
    public function testItStoresCustomValues(): void
    {
        $options = new PrintJobOptions(
            filename: 'cache/model.3mf',
            plate: 3,
            useAms: false,
            amsMapping: [2, 1, 0],
            skipObjects: [4, 7],
            bedLeveling: false,
            flowCalibration: false,
            vibrationCalibration: false,
            layerInspection: true,
            timelapse: true,
        );

        self::assertSame('cache/model.3mf', $options->filename);
        self::assertSame(3, $options->plate);
        self::assertFalse($options->useAms);
        self::assertSame([2, 1, 0], $options->amsMapping);
        self::assertSame([4, 7], $options->skipObjects);
        self::assertFalse($options->bedLeveling);
        self::assertFalse($options->flowCalibration);
        self::assertFalse($options->vibrationCalibration);
        self::assertTrue($options->layerInspection);
        self::assertTrue($options->timelapse);
    }

    /**
     * Проверяет формирование пути для числовой пластины.
     */
    public function testItBuildsPlatePathFromNumber(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            plate: 1,
        );

        self::assertSame(
            'Metadata/plate_1.gcode',
            $options->platePath(),
        );
    }

    /**
     * Проверяет формирование пути для другой числовой пластины.
     */
    public function testItBuildsPlatePathFromCustomNumber(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            plate: 5,
        );

        self::assertSame(
            'Metadata/plate_5.gcode',
            $options->platePath(),
        );
    }

    /**
     * Проверяет возврат строкового пути без изменений.
     */
    public function testItReturnsCustomPlatePath(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            plate: 'Metadata/custom.gcode',
        );

        self::assertSame(
            'Metadata/custom.gcode',
            $options->platePath(),
        );
    }

    /**
     * Проверяет запрет пустого имени файла.
     */
    public function testItRejectsEmptyFilename(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Print filename cannot be empty.',
        );

        new PrintJobOptions(
            filename: '',
        );
    }

    /**
     * Проверяет запрет имени файла из пробелов.
     */
    public function testItRejectsWhitespaceFilename(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Print filename cannot be empty.',
        );

        new PrintJobOptions(
            filename: '   ',
        );
    }

    /**
     * Проверяет запрет нулевого номера пластины.
     */
    public function testItRejectsZeroPlateNumber(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Plate number must be greater than zero.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            plate: 0,
        );
    }

    /**
     * Проверяет запрет отрицательного номера пластины.
     */
    public function testItRejectsNegativePlateNumber(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Plate number must be greater than zero.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            plate: -1,
        );
    }

    /**
     * Проверяет запрет пустого строкового пути пластины.
     */
    public function testItRejectsEmptyPlatePath(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Plate path cannot be empty.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            plate: '',
        );
    }

    /**
     * Проверяет запрет строкового пути из пробелов.
     */
    public function testItRejectsWhitespacePlatePath(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Plate path cannot be empty.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            plate: '   ',
        );
    }

    /**
     * Проверяет допустимость нулевого номера слота AMS.
     */
    public function testItAllowsZeroAmsSlot(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            amsMapping: [0],
        );

        self::assertSame(
            [0],
            $options->amsMapping,
        );
    }

    /**
     * Проверяет запрет отрицательного номера слота AMS.
     */
    public function testItRejectsNegativeAmsMappingValue(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'AMS mapping values cannot be negative.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            amsMapping: [0, -1],
        );
    }

    /**
     * Проверяет допустимость нулевого идентификатора объекта.
     */
    public function testItAllowsZeroSkippedObjectIdentifier(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            skipObjects: [0],
        );

        self::assertSame(
            [0],
            $options->skipObjects,
        );
    }

    /**
     * Проверяет запрет отрицательного идентификатора объекта.
     */
    public function testItRejectsNegativeSkippedObjectIdentifier(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Skipped object identifiers cannot be negative.',
        );

        new PrintJobOptions(
            filename: 'model.3mf',
            skipObjects: [1, -2],
        );
    }

    /**
     * Проверяет пустое сопоставление AMS.
     */
    public function testItAllowsEmptyAmsMapping(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            amsMapping: [],
        );

        self::assertSame(
            [],
            $options->amsMapping,
        );
    }

    /**
     * Проверяет пустой список пропускаемых объектов.
     */
    public function testItAllowsEmptySkippedObjects(): void
    {
        $options = new PrintJobOptions(
            filename: 'model.3mf',
            skipObjects: [],
        );

        self::assertSame(
            [],
            $options->skipObjects,
        );
    }
}