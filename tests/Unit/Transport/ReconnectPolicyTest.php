<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Transport;

use Hopex\BambuLab\Transport\ReconnectPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет настройки политики автоматического переподключения.
 */
final class ReconnectPolicyTest extends TestCase
{
    /**
     * Проверяет значения политики по умолчанию.
     */
    public function testItUsesDefaultValues(): void
    {
        $policy = new ReconnectPolicy();

        self::assertTrue($policy->enabled);
        self::assertSame(5, $policy->attempts);
        self::assertSame(2_000, $policy->delayMilliseconds);
        self::assertSame(
            1_000,
            $policy->subscriptionWarmupMilliseconds,
        );
        self::assertTrue($policy->synchronizeAfterReconnect);
        self::assertTrue($policy->clearStateBeforeReconnect);
    }

    /**
     * Проверяет сохранение пользовательских параметров.
     */
    public function testItStoresCustomValues(): void
    {
        $policy = new ReconnectPolicy(
            enabled: false,
            attempts: 10,
            delayMilliseconds: 3_000,
            subscriptionWarmupMilliseconds: 500,
            synchronizeAfterReconnect: false,
            clearStateBeforeReconnect: false,
        );

        self::assertFalse($policy->enabled);
        self::assertSame(10, $policy->attempts);
        self::assertSame(3_000, $policy->delayMilliseconds);
        self::assertSame(
            500,
            $policy->subscriptionWarmupMilliseconds,
        );
        self::assertFalse($policy->synchronizeAfterReconnect);
        self::assertFalse($policy->clearStateBeforeReconnect);
    }

    /**
     * Проверяет запрет нулевого количества попыток.
     */
    public function testItRejectsZeroAttempts(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Reconnect attempts must be greater than zero.',
        );

        new ReconnectPolicy(
            attempts: 0,
        );
    }

    /**
     * Проверяет запрет отрицательного количества попыток.
     */
    public function testItRejectsNegativeAttempts(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Reconnect attempts must be greater than zero.',
        );

        new ReconnectPolicy(
            attempts: -1,
        );
    }

    /**
     * Проверяет допустимость нулевой задержки.
     */
    public function testItAllowsZeroReconnectDelay(): void
    {
        $policy = new ReconnectPolicy(
            delayMilliseconds: 0,
        );

        self::assertSame(
            0,
            $policy->delayMilliseconds,
        );
    }

    /**
     * Проверяет запрет отрицательной задержки между попытками.
     */
    public function testItRejectsNegativeReconnectDelay(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Reconnect delay cannot be negative.',
        );

        new ReconnectPolicy(
            delayMilliseconds: -1,
        );
    }

    /**
     * Проверяет допустимость отсутствия прогрева подписки.
     */
    public function testItAllowsZeroSubscriptionWarmup(): void
    {
        $policy = new ReconnectPolicy(
            subscriptionWarmupMilliseconds: 0,
        );

        self::assertSame(
            0,
            $policy->subscriptionWarmupMilliseconds,
        );
    }

    /**
     * Проверяет запрет отрицательного времени прогрева подписки.
     */
    public function testItRejectsNegativeSubscriptionWarmup(): void
    {
        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Subscription warmup duration cannot be negative.',
        );

        new ReconnectPolicy(
            subscriptionWarmupMilliseconds: -1,
        );
    }

    /**
     * Проверяет, что отключённая политика остаётся валидной.
     *
     * Даже если автоматическое переподключение отключено, остальные
     * параметры политики сохраняются для возможного дальнейшего
     * использования.
     */
    public function testDisabledPolicyRemainsValid(): void
    {
        $policy = new ReconnectPolicy(
            enabled: false,
            attempts: 1,
            delayMilliseconds: 0,
            subscriptionWarmupMilliseconds: 0,
        );

        self::assertFalse($policy->enabled);
        self::assertSame(1, $policy->attempts);
        self::assertSame(0, $policy->delayMilliseconds);
        self::assertSame(
            0,
            $policy->subscriptionWarmupMilliseconds,
        );
    }
}