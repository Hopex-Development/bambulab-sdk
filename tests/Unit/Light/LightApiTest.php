<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Light;

use Hopex\BambuLab\Light\Enum\LightState;
use Hopex\BambuLab\Light\LightApi;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет работу управления подсветкой принтера.
 */
final class LightApiTest extends TestCase
{
    /**
     * Проверяет включение света.
     */
    public function testItTurnsLightOn(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::OFF,
            messages: $messages,
        );

        self::assertTrue(
            $api->turnOn(),
        );

        self::assertCount(1, $messages);

        self::assertSame(
            [
                'system' => [
                    'led_mode' => 'on',
                ],
            ],
            $messages[0],
        );
    }

    /**
     * Проверяет выключение света.
     */
    public function testItTurnsLightOff(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::ON,
            messages: $messages,
        );

        self::assertTrue(
            $api->turnOff(),
        );

        self::assertCount(1, $messages);

        self::assertSame(
            [
                'system' => [
                    'led_mode' => 'off',
                ],
            ],
            $messages[0],
        );
    }

    /**
     * Проверяет отсутствие повторной команды включения.
     */
    public function testItDoesNotSendTurnOnWhenAlreadyOn(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::ON,
            messages: $messages,
        );

        self::assertTrue(
            $api->turnOn(),
        );

        self::assertEmpty($messages);
    }

    /**
     * Проверяет отсутствие повторной команды выключения.
     */
    public function testItDoesNotSendTurnOffWhenAlreadyOff(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::OFF,
            messages: $messages,
        );

        self::assertTrue(
            $api->turnOff(),
        );

        self::assertEmpty($messages);
    }

    /**
     * Проверяет обработку ошибки отправки команды.
     */
    public function testItReturnsFalseWhenSenderFails(): void
    {
        $api = new LightApi(
            sender: static function (): bool {
                return false;
            },
            stateResolver: static fn (): ?LightState => LightState::OFF,
        );

        self::assertFalse(
            $api->turnOn(),
        );
    }

    /**
     * Проверяет получение текущего состояния.
     */
    public function testItReturnsCurrentState(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::ON,
            messages: $messages,
        );

        self::assertSame(
            LightState::ON,
            $api->state(),
        );
    }

    /**
     * Проверяет определение включённого света.
     */
    public function testItDetectsLightOn(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::ON,
            messages: $messages,
        );

        self::assertTrue($api->isOn());
        self::assertFalse($api->isOff());
    }

    /**
     * Проверяет определение выключенного света.
     */
    public function testItDetectsLightOff(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: LightState::OFF,
            messages: $messages,
        );

        self::assertTrue($api->isOff());
        self::assertFalse($api->isOn());
    }

    /**
     * Проверяет неизвестное состояние света.
     */
    public function testItHandlesUnknownState(): void
    {
        $messages = [];

        $api = $this->createApi(
            state: null,
            messages: $messages,
        );

        self::assertNull(
            $api->state(),
        );

        self::assertFalse($api->isOn());
        self::assertFalse($api->isOff());
    }

    /**
     * Создаёт экземпляр API с тестовыми обработчиками.
     *
     * @param LightState|null $state Текущее состояние света.
     * @param list<array<string, mixed>> $messages История отправленных сообщений.
     */
    private function createApi(
        ?LightState $state,
        array &$messages,
    ): LightApi {
        return new LightApi(
            sender: static function (array $payload) use (&$messages): bool {
                $messages[] = $payload;

                return true;
            },
            stateResolver: static fn (): ?LightState => $state,
        );
    }
}