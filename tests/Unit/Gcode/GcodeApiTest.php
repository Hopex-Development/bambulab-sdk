<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Gcode;

use Hopex\BambuLab\Gcode\Exceptions\InvalidGcodeException;
use Hopex\BambuLab\Gcode\GcodeApi;
use Hopex\BambuLab\Gcode\GcodeValidator;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет отправку и нормализацию G-code команд.
 */
final class GcodeApiTest extends TestCase
{
    /**
     * Проверяет отправку одной команды.
     */
    public function testItSendsSingleCommand(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        self::assertTrue(
            $api->send('M104 S220'),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'sequence_id' => '0',
                        'command' => 'gcode_line',
                        'param' => "M104 S220\n",
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет отправку нескольких команд.
     */
    public function testItSendsMultipleCommands(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        self::assertTrue(
            $api->send([
                'M104 S220',
                'M140 S60',
            ]),
        );

        self::assertSame(
            "M104 S220\nM140 S60\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет разбор многострочной строки.
     */
    public function testItSplitsMultilineString(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $api->send(
            "M104 S220\nM140 S60",
        );

        self::assertSame(
            "M104 S220\nM140 S60\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет разбор многострочных элементов массива.
     */
    public function testItSplitsMultilineArrayItems(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $api->send([
            "M104 S220\nM140 S60",
            "M106 S255",
        ]);

        self::assertSame(
            "M104 S220\nM140 S60\nM106 S255\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет удаление пустых строк.
     */
    public function testItIgnoresEmptyLines(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $api->send(
            "\nM104 S220\n\nM140 S60\n",
        );

        self::assertSame(
            "M104 S220\nM140 S60\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет очистку пробелов.
     */
    public function testItTrimsCommands(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $api->send([
            '   M104 S220   ',
            '   M140 S60',
        ]);

        self::assertSame(
            "M104 S220\nM140 S60\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет исключение для пустой строки.
     */
    public function testItRejectsEmptyString(): void
    {
        $this->expectException(
            InvalidGcodeException::class,
        );

        $payloads = [];
        $this->createApi($payloads)
            ->send('');
    }

    /**
     * Проверяет исключение для пустого массива.
     */
    public function testItRejectsEmptyArray(): void
    {
        $this->expectException(
            InvalidGcodeException::class,
        );

        $payloads = [];
        $this->createApi($payloads)
            ->send([]);
    }

    /**
     * Проверяет исключение для массива пустых строк.
     */
    public function testItRejectsOnlyEmptyLines(): void
    {
        $this->expectException(
            InvalidGcodeException::class,
        );

        $payloads = [];
        $this->createApi($payloads)
            ->send([
                '',
                ' ',
                "\n",
            ]);
    }

    /**
     * Проверяет валидацию команд.
     */
    public function testItRejectsInvalidCommand(): void
    {
        $this->expectException(
            InvalidGcodeException::class,
        );

        $payloads = [];
        $this->createApi($payloads)
            ->send('INVALID');
    }

    /**
     * Проверяет отключение валидации.
     */
    public function testItAllowsInvalidCommandWithoutValidation(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        self::assertTrue(
            $api->send(
                'INVALID',
                validate: false,
            ),
        );

        self::assertSame(
            "INVALID\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет результат отправителя.
     */
    public function testItReturnsSenderResult(): void
    {
        $payloads = [];

        $api = new GcodeApi(
            sender: static function (array $payload) use (&$payloads): bool {
                $payloads[] = $payload;

                return false;
            },
            validator: new GcodeValidator(),
        );

        self::assertFalse(
            $api->send(
                'M104 S220',
            ),
        );

        self::assertCount(
            1,
            $payloads,
        );
    }

    /**
     * Проверяет отправку готового G-code блока без нормализации.
     */
    public function testItSendsRawGcode(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $gcode = "  M104 S220  \n\nM140 S60";

        self::assertTrue(
            $api->sendRaw($gcode),
        );

        self::assertSame(
            "  M104 S220  \n\nM140 S60\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет сохранение существующего завершающего перевода строки.
     */
    public function testRawGcodeDoesNotDuplicateTrailingNewline(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $api->sendRaw(
            "M104 S220\n",
        );

        self::assertSame(
            "M104 S220\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет сохранение исходного форматирования.
     */
    public function testRawGcodePreservesFormatting(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $gcode = "  M104 S220  \r\n"
            . "\r\n"
            . "\tM140 S60\t";

        $api->sendRaw($gcode);

        self::assertSame(
            $gcode . "\n",
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет исключение для пустого сырого блока.
     */
    public function testItRejectsEmptyRawGcode(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $this->expectException(
            InvalidGcodeException::class,
        );

        $api->sendRaw('');
    }

    /**
     * Проверяет исключение для сырого блока из пробелов.
     */
    public function testItRejectsWhitespaceOnlyRawGcode(): void
    {
        $payloads = [];

        $api = $this->createApi($payloads);

        $this->expectException(
            InvalidGcodeException::class,
        );

        $api->sendRaw(" \t\r\n ");
    }

    /**
     * Проверяет возврат результата отправителя для сырого G-code.
     */
    public function testRawGcodeReturnsSenderResult(): void
    {
        $payloads = [];

        $api = new GcodeApi(
            sender: static function (array $payload) use (&$payloads): bool {
                $payloads[] = $payload;

                return false;
            },
            validator: new GcodeValidator(),
        );

        self::assertFalse(
            $api->sendRaw('M104 S220'),
        );

        self::assertCount(
            1,
            $payloads,
        );
    }

    /**
     * Создаёт тестовый экземпляр API.
     *
     * @param list<array<string, mixed>> $payloads
     */
    private function createApi(
        array &$payloads,
    ): GcodeApi {
        return new GcodeApi(
            sender: static function (array $payload) use (&$payloads): bool {
                $payloads[] = $payload;

                return true;
            },
            validator: new GcodeValidator(),
        );
    }
}