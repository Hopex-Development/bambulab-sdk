<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Temperature;

use Hopex\BambuLab\Temperature\TemperatureApi;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет чтение температур, формирование G-code команд
 * и валидацию допустимых значений.
 */
final class TemperatureApiTest extends TestCase
{
    /**
     * Проверяет получение текущих температур.
     */
    public function testItReturnsCurrentTemperatures(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            bed: 60.5,
            bedTarget: 65.0,
            nozzle: 220.25,
            nozzleTarget: 230.0,
            chamber: 35.5,
        );

        self::assertSame(60.5, $api->bed());
        self::assertSame(65.0, $api->bedTarget());
        self::assertSame(220.25, $api->nozzle());
        self::assertSame(230.0, $api->nozzleTarget());
        self::assertSame(35.5, $api->chamber());
    }

    /**
     * Проверяет неизвестные значения температур.
     */
    public function testItSupportsUnknownTemperatures(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertNull($api->bed());
        self::assertNull($api->bedTarget());
        self::assertNull($api->nozzle());
        self::assertNull($api->nozzleTarget());
        self::assertNull($api->chamber());
    }

    /**
     * Проверяет максимальные температуры.
     */
    public function testItReturnsMaximumTemperatures(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            maximumBedTemperature: 110,
            maximumNozzleTemperature: 280,
        );

        self::assertSame(
            110,
            $api->maximumBedTemperature(),
        );

        self::assertSame(
            280,
            $api->maximumNozzleTemperature(),
        );
    }

    /**
     * Проверяет обычную установку температуры стола.
     */
    public function testItSetsBedTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setBed(60),
        );

        self::assertSame(
            ['M140 S60'],
            $commands,
        );
    }

    /**
     * Проверяет установку температуры стола с ожиданием.
     */
    public function testItSetsBedTemperatureWithWait(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setBed(
                temperature: 60,
                wait: true,
            ),
        );

        self::assertSame(
            ['M190 S60'],
            $commands,
        );
    }

    /**
     * Проверяет обычную установку температуры сопла.
     */
    public function testItSetsNozzleTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setNozzle(220),
        );

        self::assertSame(
            ['M104 S220'],
            $commands,
        );
    }

    /**
     * Проверяет установку температуры сопла с ожиданием.
     */
    public function testItSetsNozzleTemperatureWithWait(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->setNozzle(
                temperature: 220,
                wait: true,
            ),
        );

        self::assertSame(
            ['M109 S220'],
            $commands,
        );
    }

    /**
     * Проверяет отключение нагрева стола.
     */
    public function testItTurnsOffBed(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->turnOffBed(),
        );

        self::assertSame(
            ['M140 S0'],
            $commands,
        );
    }

    /**
     * Проверяет отключение нагрева сопла.
     */
    public function testItTurnsOffNozzle(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->turnOffNozzle(),
        );

        self::assertSame(
            ['M104 S0'],
            $commands,
        );
    }

    /**
     * Проверяет отключение всех нагревателей.
     */
    public function testItTurnsOffAllHeaters(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M140 S0',
                'M104 S0',
            ],
            $commands,
        );
    }

    /**
     * Проверяет, что turnOffAll() возвращает false,
     * если команда отключения стола не отправилась.
     */
    public function testTurnOffAllReturnsFalseWhenBedCommandFails(): void
    {
        $commands = [];
        $sendResults = [false, true];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M140 S0',
                'M104 S0',
            ],
            $commands,
        );
    }

    /**
     * Проверяет, что turnOffAll() возвращает false,
     * если команда отключения сопла не отправилась.
     */
    public function testTurnOffAllReturnsFalseWhenNozzleCommandFails(): void
    {
        $commands = [];
        $sendResults = [true, false];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->turnOffAll(),
        );

        self::assertSame(
            [
                'M140 S0',
                'M104 S0',
            ],
            $commands,
        );
    }

    /**
     * Проверяет обработку неуспешной отправки температуры стола.
     */
    public function testSetBedReturnsFalseWhenSenderFails(): void
    {
        $commands = [];
        $sendResults = [false];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->setBed(60),
        );

        self::assertSame(
            ['M140 S60'],
            $commands,
        );
    }

    /**
     * Проверяет обработку неуспешной отправки температуры сопла.
     */
    public function testSetNozzleReturnsFalseWhenSenderFails(): void
    {
        $commands = [];
        $sendResults = [false];

        $api = $this->createApi(
            commands: $commands,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->setNozzle(220),
        );

        self::assertSame(
            ['M104 S220'],
            $commands,
        );
    }

    /**
     * Проверяет минимальное допустимое значение температуры.
     */
    public function testItAllowsZeroTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        self::assertTrue($api->setBed(0));
        self::assertTrue($api->setNozzle(0));
    }

    /**
     * Проверяет максимальные допустимые значения.
     */
    public function testItAllowsMaximumTemperatures(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            // maximumBedTemperature: 120,
            // maximumNozzleTemperature: 300,
        );

        self::assertTrue($api->setBed(120));
        self::assertTrue($api->setNozzle(300));

        self::assertSame(
            [
                'M140 S120',
                'M104 S300',
            ],
            $commands,
        );
    }

    /**
     * Проверяет запрет отрицательной температуры стола.
     */
    public function testItRejectsNegativeBedTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'The bed temperature must be between 0 and 120 degrees Celsius.',
        );

        $api->setBed(-1);
    }

    /**
     * Проверяет превышение максимальной температуры стола.
     */
    public function testItRejectsExcessiveBedTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            maximumBedTemperature: 110,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'The bed temperature must be between 0 and 110 degrees Celsius.',
        );

        $api->setBed(111);
    }

    /**
     * Проверяет запрет отрицательной температуры сопла.
     */
    public function testItRejectsNegativeNozzleTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'The nozzle temperature must be between 0 and 300 degrees Celsius.',
        );

        $api->setNozzle(-1);
    }

    /**
     * Проверяет превышение максимальной температуры сопла.
     */
    public function testItRejectsExcessiveNozzleTemperature(): void
    {
        $commands = [];

        $api = $this->createApi(
            commands: $commands,
            maximumNozzleTemperature: 280,
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'The nozzle temperature must be between 0 and 280 degrees Celsius.',
        );

        $api->setNozzle(281);
    }

    /**
     * Проверяет запрет некорректного максимума температуры стола.
     */
    public function testItRejectsInvalidMaximumBedTemperature(): void
    {
        $commands = [];

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Maximum bed temperature must be greater than zero.',
        );

        $this->createApi(
            commands: $commands,
            maximumBedTemperature: 0,
        );
    }

    /**
     * Проверяет запрет некорректного максимума температуры сопла.
     */
    public function testItRejectsInvalidMaximumNozzleTemperature(): void
    {
        $commands = [];

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Maximum nozzle temperature must be greater than zero.',
        );

        $this->createApi(
            commands: $commands,
            maximumNozzleTemperature: 0,
        );
    }

    /**
     * Создаёт API температуры с тестовыми зависимостями.
     *
     * @param list<string> $commands История отправленных G-code команд.
     * @param list<bool> $sendResults Последовательность результатов отправки.
     * @param float|null $bed Текущая температура стола.
     * @param float|null $bedTarget Целевая температура стола.
     * @param float|null $nozzle Текущая температура сопла.
     * @param float|null $nozzleTarget Целевая температура сопла.
     * @param float|null $chamber Температура камеры.
     * @param int $maximumBedTemperature Максимальная температура стола.
     * @param int $maximumNozzleTemperature Максимальная температура сопла.
     */
    private function createApi(
        array &$commands,
        array $sendResults = [],
        ?float $bed = null,
        ?float $bedTarget = null,
        ?float $nozzle = null,
        ?float $nozzleTarget = null,
        ?float $chamber = null,
        int $maximumBedTemperature = 120,
        int $maximumNozzleTemperature = 300,
    ): TemperatureApi {
        return new TemperatureApi(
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
            bedTemperatureResolver:
            static fn(): ?float => $bed,
            bedTargetTemperatureResolver:
            static fn(): ?float => $bedTarget,
            nozzleTemperatureResolver:
            static fn(): ?float => $nozzle,
            nozzleTargetTemperatureResolver:
            static fn(): ?float => $nozzleTarget,
            chamberTemperatureResolver:
            static fn(): ?float => $chamber,
            maximumBedTemperature: $maximumBedTemperature,
            maximumNozzleTemperature: $maximumNozzleTemperature,
        );
    }
}