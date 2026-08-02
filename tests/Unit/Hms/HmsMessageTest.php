<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Hms;

use Hopex\BambuLab\Hms\DTO\HmsMessage;
use Hopex\BambuLab\Hms\Enum\HmsLevel;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет преобразование и вспомогательные методы HMS-сообщения.
 */
final class HmsMessageTest extends TestCase
{
    /**
     * Проверяет создание сообщения из стандартного набора полей.
     */
    public function testItCreatesMessageFromArray(): void
    {
        $data = [
            'code' => '0300',
            'attr' => '0001',
            'level' => 'warning',
            'module' => 'mc',
            'description' => 'Test HMS warning.',
        ];

        $message = HmsMessage::fromArray($data);

        self::assertSame('0300', $message->code);
        self::assertSame('0001', $message->attribute);
        self::assertSame(HmsLevel::WARNING, $message->level);
        self::assertSame('mc', $message->module);
        self::assertSame(
            'Test HMS warning.',
            $message->description,
        );

        self::assertSame($data, $message->raw);
    }

    /**
     * Проверяет альтернативные названия полей протокола.
     */
    public function testItSupportsAlternativeFieldNames(): void
    {
        $message = HmsMessage::fromArray([
            'hms_code' => '0500',
            'attribute' => '0002',
            'severity' => 'error',
            'source' => 'th',
            'message' => 'Temperature error.',
        ]);

        self::assertSame('0500', $message->code);
        self::assertSame('0002', $message->attribute);
        self::assertSame(HmsLevel::ERROR, $message->level);
        self::assertSame('th', $message->module);
        self::assertSame(
            'Temperature error.',
            $message->description,
        );
    }

    /**
     * Проверяет получение описания из поля msg.
     */
    public function testItReadsDescriptionFromMsgField(): void
    {
        $message = HmsMessage::fromArray([
            'code' => '0100',
            'msg' => 'Informational message.',
        ]);

        self::assertSame(
            'Informational message.',
            $message->description,
        );
    }

    /**
     * Проверяет преобразование числовых кодов в строки.
     */
    public function testItConvertsNumericCodesToStrings(): void
    {
        $message = HmsMessage::fromArray([
            'code' => 300,
            'attr' => 12,
        ]);

        self::assertSame('300', $message->code);
        self::assertSame('12', $message->attribute);
    }

    /**
     * Проверяет составной идентификатор из кода и атрибута.
     */
    public function testItBuildsIdentifierFromCodeAndAttribute(): void
    {
        $message = HmsMessage::fromArray([
            'code' => '0300',
            'attr' => '0001',
        ]);

        self::assertSame(
            '0300-0001',
            $message->identifier(),
        );
    }

    /**
     * Проверяет идентификатор только из кода.
     */
    public function testItUsesCodeAsIdentifierWhenAttributeIsMissing(): void
    {
        $message = HmsMessage::fromArray([
            'code' => '0300',
        ]);

        self::assertSame(
            '0300',
            $message->identifier(),
        );
    }

    /**
     * Проверяет идентификатор только из атрибута.
     */
    public function testItUsesAttributeAsIdentifierWhenCodeIsMissing(): void
    {
        $message = HmsMessage::fromArray([
            'attr' => '0001',
        ]);

        self::assertSame(
            '0001',
            $message->identifier(),
        );
    }

    /**
     * Проверяет отсутствие идентификатора.
     */
    public function testItReturnsNullWhenIdentifierIsUnavailable(): void
    {
        $message = HmsMessage::fromArray([]);

        self::assertNull(
            $message->identifier(),
        );
    }

    /**
     * Проверяет преобразование пустых строк в null.
     */
    public function testItConvertsEmptyStringsToNull(): void
    {
        $message = HmsMessage::fromArray([
            'code' => '   ',
            'attr' => '',
            'module' => '  ',
            'description' => '',
        ]);

        self::assertNull($message->code);
        self::assertNull($message->attribute);
        self::assertNull($message->module);
        self::assertNull($message->description);
    }

    /**
     * Проверяет использование неизвестного уровня по умолчанию.
     */
    public function testItUsesUnknownLevelWhenLevelIsMissing(): void
    {
        $message = HmsMessage::fromArray([
            'code' => '0300',
        ]);

        self::assertSame(
            HmsLevel::UNKNOWN,
            $message->level,
        );

        self::assertFalse(
            $message->hasKnownLevel(),
        );
    }

    /**
     * Проверяет определение предупреждения.
     */
    public function testItDetectsWarning(): void
    {
        $message = HmsMessage::fromArray([
            'level' => 'warning',
        ]);

        self::assertTrue($message->isWarning());
        self::assertFalse($message->isError());
        self::assertTrue($message->hasKnownLevel());
    }

    /**
     * Проверяет определение ошибки.
     */
    public function testItDetectsError(): void
    {
        $message = HmsMessage::fromArray([
            'level' => 'error',
        ]);

        self::assertTrue($message->isError());
        self::assertFalse($message->isWarning());
        self::assertTrue($message->hasKnownLevel());
    }

    /**
     * Проверяет сохранение неизвестных полей в raw.
     */
    public function testItPreservesUnknownFieldsInRawData(): void
    {
        $data = [
            'code' => '0300',
            'unknown_field' => [
                'value' => 123,
            ],
        ];

        $message = HmsMessage::fromArray($data);

        self::assertSame(
            $data,
            $message->raw,
        );

        self::assertSame(
            123,
            $message->raw['unknown_field']['value'],
        );
    }
}