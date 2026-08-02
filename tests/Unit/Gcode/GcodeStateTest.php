<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Gcode;

use Hopex\BambuLab\Gcode\Enum\GcodeState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет преобразование и вспомогательные методы состояний G-code.
 */
final class GcodeStateTest extends TestCase
{
    /**
     * Проверяет преобразование значений, полученных от принтера.
     *
     * @param mixed $value Исходное значение.
     * @param GcodeState|null $expected Ожидаемое состояние.
     */
    #[DataProvider('printerValuesProvider')]
    public function testItConvertsPrinterValues(
        mixed $value,
        ?GcodeState $expected,
    ): void {
        self::assertSame(
            $expected,
            GcodeState::tryFromPrinterValue($value),
        );
    }

    /**
     * Возвращает варианты значений, которые могут быть получены
     * от принтера.
     *
     * @return iterable<string, array{mixed, GcodeState|null}>
     */
    public static function printerValuesProvider(): iterable
    {
        yield 'idle' => [
            'IDLE',
            GcodeState::IDLE,
        ];

        yield 'running' => [
            'RUNNING',
            GcodeState::RUNNING,
        ];

        yield 'pause' => [
            'PAUSE',
            GcodeState::PAUSE,
        ];

        yield 'failed' => [
            'FAILED',
            GcodeState::FAILED,
        ];

        yield 'finish' => [
            'FINISH',
            GcodeState::FINISH,
        ];

        yield 'prepare' => [
            'PREPARE',
            GcodeState::PREPARE,
        ];

        yield 'slicing' => [
            'SLICING',
            GcodeState::SLICING,
        ];

        yield 'lowercase value' => [
            'running',
            GcodeState::RUNNING,
        ];

        yield 'mixed case value' => [
            'PaUsE',
            GcodeState::PAUSE,
        ];

        yield 'unknown value' => [
            'UNKNOWN',
            null,
        ];

        yield 'empty string' => [
            '',
            null,
        ];

        yield 'integer' => [
            1,
            null,
        ];

        yield 'boolean' => [
            true,
            null,
        ];

        yield 'null' => [
            null,
            null,
        ];

        yield 'array' => [
            [],
            null,
        ];
    }

    /**
     * Проверяет определение активного задания печати.
     *
     * @param GcodeState $state Проверяемое состояние.
     * @param bool $expected Ожидаемый результат.
     */
    #[DataProvider('printingStatesProvider')]
    public function testItDetectsPrintingState(
        GcodeState $state,
        bool $expected,
    ): void {
        self::assertSame(
            $expected,
            $state->isPrinting(),
        );
    }

    /**
     * Возвращает состояния для проверки isPrinting().
     *
     * @return iterable<string, array{GcodeState, bool}>
     */
    public static function printingStatesProvider(): iterable
    {
        yield 'running is printing' => [
            GcodeState::RUNNING,
            true,
        ];

        yield 'pause is printing' => [
            GcodeState::PAUSE,
            true,
        ];

        yield 'prepare is printing' => [
            GcodeState::PREPARE,
            true,
        ];

        yield 'idle is not printing' => [
            GcodeState::IDLE,
            false,
        ];

        yield 'failed is not printing' => [
            GcodeState::FAILED,
            false,
        ];

        yield 'finish is not printing' => [
            GcodeState::FINISH,
            false,
        ];

        yield 'slicing is not printing' => [
            GcodeState::SLICING,
            false,
        ];
    }

    /**
     * Проверяет вспомогательный метод состояния ожидания.
     */
    public function testItDetectsIdleState(): void
    {
        self::assertTrue(GcodeState::IDLE->isIdle());
        self::assertFalse(GcodeState::RUNNING->isIdle());
    }

    /**
     * Проверяет вспомогательный метод состояния паузы.
     */
    public function testItDetectsPausedState(): void
    {
        self::assertTrue(GcodeState::PAUSE->isPaused());
        self::assertFalse(GcodeState::RUNNING->isPaused());
    }

    /**
     * Проверяет вспомогательный метод состояния подготовки.
     */
    public function testItDetectsPreparingState(): void
    {
        self::assertTrue(GcodeState::PREPARE->isPreparing());
        self::assertFalse(GcodeState::RUNNING->isPreparing());
    }

    /**
     * Проверяет вспомогательный метод успешного завершения.
     */
    public function testItDetectsFinishedState(): void
    {
        self::assertTrue(GcodeState::FINISH->isFinished());
        self::assertFalse(GcodeState::FAILED->isFinished());
    }

    /**
     * Проверяет вспомогательный метод неуспешного завершения.
     */
    public function testItDetectsFailedState(): void
    {
        self::assertTrue(GcodeState::FAILED->isFailed());
        self::assertFalse(GcodeState::FINISH->isFailed());
    }
}