<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Hms;

use Hopex\BambuLab\Hms\Enum\HmsLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет преобразование и вспомогательные методы уровней HMS.
 */
final class HmsLevelTest extends TestCase
{
    /**
     * Проверяет преобразование значений, полученных от принтера.
     *
     * @param mixed $value Исходное значение уровня.
     * @param HmsLevel $expected Ожидаемый уровень.
     */
    #[DataProvider('printerValuesProvider')]
    public function testItConvertsPrinterValues(
        mixed $value,
        HmsLevel $expected,
    ): void {
        self::assertSame(
            $expected,
            HmsLevel::fromPrinterValue($value),
        );
    }

    /**
     * Возвращает варианты значений уровня HMS.
     *
     * @return iterable<string, array{mixed, HmsLevel}>
     */
    public static function printerValuesProvider(): iterable
    {
        yield 'numeric info' => [
            0,
            HmsLevel::INFO,
        ];

        yield 'numeric warning' => [
            1,
            HmsLevel::WARNING,
        ];

        yield 'numeric error' => [
            2,
            HmsLevel::ERROR,
        ];

        yield 'numeric critical error' => [
            3,
            HmsLevel::ERROR,
        ];

        yield 'unknown numeric value' => [
            99,
            HmsLevel::UNKNOWN,
        ];

        yield 'info string' => [
            'info',
            HmsLevel::INFO,
        ];

        yield 'information string' => [
            'information',
            HmsLevel::INFO,
        ];

        yield 'notice string' => [
            'notice',
            HmsLevel::INFO,
        ];

        yield 'warning string' => [
            'warning',
            HmsLevel::WARNING,
        ];

        yield 'warn string' => [
            'warn',
            HmsLevel::WARNING,
        ];

        yield 'error string' => [
            'error',
            HmsLevel::ERROR,
        ];

        yield 'critical string' => [
            'critical',
            HmsLevel::ERROR,
        ];

        yield 'fatal string' => [
            'fatal',
            HmsLevel::ERROR,
        ];

        yield 'upper case string' => [
            'WARNING',
            HmsLevel::WARNING,
        ];

        yield 'string with spaces' => [
            '  error  ',
            HmsLevel::ERROR,
        ];

        yield 'unknown string' => [
            'unknown',
            HmsLevel::UNKNOWN,
        ];

        yield 'empty string' => [
            '',
            HmsLevel::UNKNOWN,
        ];

        yield 'null' => [
            null,
            HmsLevel::UNKNOWN,
        ];

        yield 'boolean' => [
            true,
            HmsLevel::UNKNOWN,
        ];

        yield 'array' => [
            [],
            HmsLevel::UNKNOWN,
        ];
    }

    /**
     * Проверяет определение информационного уровня.
     */
    public function testItDetectsInfoLevel(): void
    {
        self::assertTrue(HmsLevel::INFO->isInfo());

        self::assertFalse(HmsLevel::WARNING->isInfo());
        self::assertFalse(HmsLevel::ERROR->isInfo());
        self::assertFalse(HmsLevel::UNKNOWN->isInfo());
    }

    /**
     * Проверяет определение предупреждения.
     */
    public function testItDetectsWarningLevel(): void
    {
        self::assertTrue(HmsLevel::WARNING->isWarning());

        self::assertFalse(HmsLevel::INFO->isWarning());
        self::assertFalse(HmsLevel::ERROR->isWarning());
        self::assertFalse(HmsLevel::UNKNOWN->isWarning());
    }

    /**
     * Проверяет определение ошибки.
     */
    public function testItDetectsErrorLevel(): void
    {
        self::assertTrue(HmsLevel::ERROR->isError());

        self::assertFalse(HmsLevel::INFO->isError());
        self::assertFalse(HmsLevel::WARNING->isError());
        self::assertFalse(HmsLevel::UNKNOWN->isError());
    }

    /**
     * Проверяет определение известного уровня.
     */
    public function testItDetectsKnownLevel(): void
    {
        self::assertTrue(HmsLevel::INFO->isKnown());
        self::assertTrue(HmsLevel::WARNING->isKnown());
        self::assertTrue(HmsLevel::ERROR->isKnown());

        self::assertFalse(HmsLevel::UNKNOWN->isKnown());
    }
}