<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Fan;

use Hopex\BambuLab\Fan\FanApi;
use Hopex\BambuLab\Printer\Exceptions\UnsupportedCapabilityException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет чтение состояния и управление вентиляторами принтера.
 */
final class FanApiTest extends TestCase
{
    /**
     * Проверяет получение текущих скоростей вентиляторов.
     */
    public function testItReturnsCurrentFanSpeeds(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            partSpeed: 100,
            auxiliarySpeed: 150,
            chamberSpeed: 200,
        );

        self::assertSame(100, $api->part());
        self::assertSame(150, $api->auxiliary());
        self::assertSame(200, $api->chamber());
    }

    /**
     * Проверяет неизвестные скорости вентиляторов.
     */
    public function testItSupportsUnknownFanSpeeds(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertNull($api->part());
        self::assertNull($api->auxiliary());
        self::assertNull($api->chamber());
    }

    /**
     * Проверяет получение информации о наличии вентиляторов.
     */
    public function testItReturnsOptionalFanAvailability(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // auxiliaryAvailable: true,
            chamberAvailable: false,
        );

        self::assertTrue($api->hasAuxiliary());
        self::assertFalse($api->hasChamber());
    }

    /**
     * Проверяет неизвестную доступность вентиляторов.
     */
    public function testItSupportsUnknownFanAvailability(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            auxiliaryAvailable: null,
            chamberAvailable: null,
        );

        self::assertNull($api->hasAuxiliary());
        self::assertNull($api->hasChamber());
    }

    /**
     * Проверяет установку скорости вентилятора охлаждения модели.
     */
    public function testItSetsPartFanSpeed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setPart(128),
        );

        self::assertSame(
            ['M106 P1 S128'],
            $commands,
        );
    }

    /**
     * Проверяет установку скорости дополнительного вентилятора.
     */
    public function testItSetsAuxiliaryFanSpeed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // auxiliaryAvailable: true,
        );

        self::assertTrue(
            $api->setAuxiliary(200),
        );

        self::assertSame(
            ['M106 P2 S200'],
            $commands,
        );
    }

    /**
     * Проверяет установку скорости вентилятора камеры.
     */
    public function testItSetsChamberFanSpeed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // chamberAvailable: true,
        );

        self::assertTrue(
            $api->setChamber(255),
        );

        self::assertSame(
            ['M106 P3 S255'],
            $commands,
        );
    }

    /**
     * Проверяет преобразование процентов для вентилятора модели.
     */
    public function testItSetsPartFanPercent(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setPartPercent(50),
        );

        self::assertSame(
            ['M106 P1 S128'],
            $commands,
        );
    }

    /**
     * Проверяет преобразование процентов для дополнительного вентилятора.
     */
    public function testItSetsAuxiliaryFanPercent(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // auxiliaryAvailable: true,
        );

        self::assertTrue(
            $api->setAuxiliaryPercent(25),
        );

        self::assertSame(
            ['M106 P2 S64'],
            $commands,
        );
    }

    /**
     * Проверяет преобразование процентов для вентилятора камеры.
     */
    public function testItSetsChamberFanPercent(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // chamberAvailable: true,
        );

        self::assertTrue(
            $api->setChamberPercent(100),
        );

        self::assertSame(
            ['M106 P3 S255'],
            $commands,
        );
    }

    /**
     * Проверяет минимальную и максимальную скорость вентилятора.
     */
    public function testItAllowsSpeedBoundaries(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue($api->setPart(0));
        self::assertTrue($api->setPart(255));

        self::assertSame(
            [
                'M106 P1 S0',
                'M106 P1 S255',
            ],
            $commands,
        );
    }

    /**
     * Проверяет минимальное и максимальное процентное значение.
     */
    public function testItAllowsPercentBoundaries(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue($api->setPartPercent(0));
        self::assertTrue($api->setPartPercent(100));

        self::assertSame(
            [
                'M106 P1 S0',
                'M106 P1 S255',
            ],
            $commands,
        );
    }

    /**
     * Проверяет запрет отрицательной скорости.
     */
    public function testItRejectsNegativeSpeed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Fan speed must be between 0 and 255.',
        );

        $api->setPart(-1);
    }

    /**
     * Проверяет запрет скорости выше максимальной.
     */
    public function testItRejectsExcessiveSpeed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Fan speed must be between 0 and 255.',
        );

        $api->setPart(256);
    }

    /**
     * Проверяет запрет отрицательного процентного значения.
     */
    public function testItRejectsNegativePercent(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Fan speed percentage must be between 0 and 100.',
        );

        $api->setPartPercent(-1);
    }

    /**
     * Проверяет запрет процентного значения выше максимального.
     */
    public function testItRejectsExcessivePercent(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Fan speed percentage must be between 0 and 100.',
        );

        $api->setPartPercent(101);
    }

    /**
     * Проверяет запрет управления отсутствующим дополнительным вентилятором.
     */
    public function testItRejectsMissingAuxiliaryFan(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            auxiliaryAvailable: false,
        );

        $this->expectException(
            UnsupportedCapabilityException::class,
        );

        $api->setAuxiliary(100);
    }

    /**
     * Проверяет запрет управления отсутствующим вентилятором камеры.
     */
    public function testItRejectsMissingChamberFan(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            chamberAvailable: false,
        );

        $this->expectException(
            UnsupportedCapabilityException::class,
        );

        $api->setChamber(100);
    }

    /**
     * Проверяет, что неизвестная доступность не блокирует отправку.
     *
     * Значение null означает, что возможности ещё не определены.
     */
    public function testUnknownAvailabilityDoesNotBlockSending(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            auxiliaryAvailable: null,
            chamberAvailable: null,
        );

        self::assertTrue($api->setAuxiliary(100));
        self::assertTrue($api->setChamber(100));

        self::assertSame(
            [
                'M106 P2 S100',
                'M106 P3 S100',
            ],
            $commands,
        );
    }

    /**
     * Проверяет выключение вентилятора модели.
     */
    public function testItTurnsOffPartFan(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->turnOffPart(),
        );

        self::assertSame(
            ['M106 P1 S0'],
            $commands,
        );
    }

    /**
     * Проверяет выключение дополнительного вентилятора.
     */
    public function testItTurnsOffAuxiliaryFan(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // auxiliaryAvailable: true,
        );

        self::assertTrue(
            $api->turnOffAuxiliary(),
        );

        self::assertSame(
            ['M106 P2 S0'],
            $commands,
        );
    }

    /**
     * Проверяет выключение вентилятора камеры.
     */
    public function testItTurnsOffChamberFan(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // chamberAvailable: true,
        );

        self::assertTrue(
            $api->turnOffChamber(),
        );

        self::assertSame(
            ['M106 P3 S0'],
            $commands,
        );
    }

    /**
     * Проверяет выключение всех доступных вентиляторов.
     */
    public function testItTurnsOffAllAvailableFans(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // auxiliaryAvailable: true,
            // chamberAvailable: true,
        );

        self::assertTrue(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M106 P1 S0',
                'M106 P2 S0',
                'M106 P3 S0',
            ],
            $commands,
        );
    }

    /**
     * Проверяет пропуск отсутствующих вентиляторов при общем выключении.
     */
    public function testTurnOffAllSkipsUnavailableFans(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            auxiliaryAvailable: false,
            chamberAvailable: false,
        );

        self::assertTrue(
            $api->turnOffAll(),
        );

        self::assertSame(
            ['M106 P1 S0'],
            $commands,
        );
    }

    /**
     * Проверяет, что неизвестные вентиляторы выключаются.
     *
     * При null SDK не знает, отсутствует вентилятор или ещё не успел
     * определить возможность, поэтому команда отправляется.
     */
    public function testTurnOffAllIncludesUnknownFans(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            auxiliaryAvailable: null,
            chamberAvailable: null,
        );

        self::assertTrue(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M106 P1 S0',
                'M106 P2 S0',
                'M106 P3 S0',
            ],
            $commands,
        );
    }

    /**
     * Проверяет обработку неуспешной отправки команды.
     */
    public function testItReturnsFalseWhenSenderFails(): void
    {
        $commands = [];
        $sendResults = [false];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->setPart(100),
        );

        self::assertSame(
            ['M106 P1 S100'],
            $commands,
        );
    }

    /**
     * Проверяет результат turnOffAll() при ошибке одной команды.
     */
    public function testTurnOffAllReturnsFalseWhenOneCommandFails(): void
    {
        $commands = [];
        $sendResults = [true, false, true];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
            // auxiliaryAvailable: true,
            // chamberAvailable: true,
        );

        self::assertFalse(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M106 P1 S0',
                'M106 P2 S0',
                'M106 P3 S0',
            ],
            $commands,
        );
    }

    /**
     * Создаёт API вентиляторов с тестовыми зависимостями.
     *
     * @param list<string> $commands История отправленных команд.
     * @param list<bool> $sendResults Последовательность результатов отправки.
     * @param int|null $partSpeed Скорость вентилятора модели.
     * @param int|null $auxiliarySpeed Скорость дополнительного вентилятора.
     * @param int|null $chamberSpeed Скорость вентилятора камеры.
     * @param bool|null $auxiliaryAvailable Наличие дополнительного вентилятора.
     * @param bool|null $chamberAvailable Наличие вентилятора камеры.
     */
    private function createApi(
        array &$commands,
        array $sendResults = [],
        ?int $partSpeed = null,
        ?int $auxiliarySpeed = null,
        ?int $chamberSpeed = null,
        ?bool $auxiliaryAvailable = true,
        ?bool $chamberAvailable = true,
    ): FanApi {
        return new FanApi(
            sender: static function (string $command) use (
                &$commands,
                &$sendResults,
            ): bool {
                $commands[] = $command;

                if ($sendResults === []) {
                    return true;
                }

                return array_shift($sendResults);
            },
            partSpeedResolver:
            static fn(): ?int => $partSpeed,
            auxiliarySpeedResolver:
            static fn(): ?int => $auxiliarySpeed,
            chamberSpeedResolver:
            static fn(): ?int => $chamberSpeed,
            auxiliaryAvailableResolver:
            static fn(): ?bool => $auxiliaryAvailable,
            chamberAvailableResolver:
            static fn(): ?bool => $chamberAvailable,
        );
    }
}