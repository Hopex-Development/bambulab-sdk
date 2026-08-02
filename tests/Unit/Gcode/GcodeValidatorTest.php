<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Gcode;

use Hopex\BambuLab\Gcode\GcodeValidator;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет базовую валидацию G-code команд.
 */
final class GcodeValidatorTest extends TestCase
{
    private GcodeValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new GcodeValidator();
    }

    /**
     * Проверяет корректные команды без параметров.
     */
    public function testItAcceptsInstructionsWithoutParameters(): void
    {
        self::assertTrue($this->validator->validate('G0'));
        self::assertTrue($this->validator->validate('G1'));
        self::assertTrue($this->validator->validate('G28'));
        self::assertTrue($this->validator->validate('M104'));
        self::assertTrue($this->validator->validate('M140'));
        self::assertTrue($this->validator->validate('m106'));
    }

    /**
     * Проверяет корректные команды с параметрами.
     */
    public function testItAcceptsCommandsWithParameters(): void
    {
        self::assertTrue(
            $this->validator->validate('M104 S220'),
        );

        self::assertTrue(
            $this->validator->validate('M106 P1 S255'),
        );

        self::assertTrue(
            $this->validator->validate('G1 X10 Y20 Z0.3 F6000'),
        );

        self::assertTrue(
            $this->validator->validate('G1 E-2.5'),
        );

        self::assertTrue(
            $this->validator->validate('G92 E0'),
        );
    }

    /**
     * Проверяет регистронезависимость.
     */
    public function testItAcceptsMixedCaseCommands(): void
    {
        self::assertTrue(
            $this->validator->validate('g1 x10 y20'),
        );

        self::assertTrue(
            $this->validator->validate('M106 p1 s255'),
        );
    }

    /**
     * Проверяет игнорирование комментариев.
     */
    public function testItIgnoresComments(): void
    {
        self::assertTrue(
            $this->validator->validate(
                'G28 ; home all axes',
            ),
        );

        self::assertTrue(
            $this->validator->validate(
                'M104 S220 ; nozzle',
            ),
        );
    }

    /**
     * Проверяет удаление пробелов по краям.
     */
    public function testItTrimsCommand(): void
    {
        self::assertTrue(
            $this->validator->validate(
                '   G28   ',
            ),
        );
    }

    /**
     * Проверяет пустые команды.
     */
    public function testItRejectsEmptyCommands(): void
    {
        self::assertFalse(
            $this->validator->validate(''),
        );

        self::assertFalse(
            $this->validator->validate(' '),
        );

        self::assertFalse(
            $this->validator->validate("\t"),
        );
    }

    /**
     * Проверяет команды, состоящие только из комментария.
     */
    public function testItRejectsCommentOnlyCommands(): void
    {
        self::assertFalse(
            $this->validator->validate('; comment'),
        );

        self::assertFalse(
            $this->validator->validate('   ; comment'),
        );
    }

    /**
     * Проверяет неверную инструкцию.
     */
    public function testItRejectsInvalidInstruction(): void
    {
        self::assertFalse(
            $this->validator->validate('INVALID'),
        );

        self::assertFalse(
            $this->validator->validate('A10'),
        );

        self::assertFalse(
            $this->validator->validate('X10'),
        );

        self::assertFalse(
            $this->validator->validate('G'),
        );

        self::assertFalse(
            $this->validator->validate('M'),
        );

        self::assertFalse(
            $this->validator->validate('G1A'),
        );
    }

    /**
     * Проверяет неверные параметры.
     */
    public function testItRejectsInvalidParameters(): void
    {
        self::assertFalse(
            $this->validator->validate('G1 X'),
        );

        self::assertFalse(
            $this->validator->validate('G1 X-'),
        );

        self::assertFalse(
            $this->validator->validate('G1 X10.'),
        );

        self::assertFalse(
            $this->validator->validate('G1 X10.2.3'),
        );

        self::assertFalse(
            $this->validator->validate('G1 123'),
        );

        self::assertFalse(
            $this->validator->validate('G1 =10'),
        );
    }

    /**
     * Проверяет отрицательные значения параметров.
     */
    public function testItAcceptsNegativeValues(): void
    {
        self::assertTrue(
            $this->validator->validate(
                'G1 X-10 Y-20 Z-0.2',
            ),
        );
    }

    /**
     * Проверяет десятичные значения.
     */
    public function testItAcceptsDecimalValues(): void
    {
        self::assertTrue(
            $this->validator->validate(
                'G1 X10.25',
            ),
        );

        self::assertTrue(
            $this->validator->validate(
                'G1 Z0.2',
            ),
        );
    }

    /**
     * Проверяет несколько пробелов между параметрами.
     */
    public function testItAcceptsMultipleSpaces(): void
    {
        self::assertTrue(
            $this->validator->validate(
                'G1     X10      Y20',
            ),
        );
    }

    /**
     * Проверяет табуляцию.
     */
    public function testItAcceptsTabs(): void
    {
        self::assertTrue(
            $this->validator->validate(
                "G1\tX10\tY20",
            ),
        );
    }
}