<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit;

use Hopex\BambuLab\BambuClient;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Tests\Fakes\FakeTransport;
use Hopex\BambuLab\Transport\Exceptions\ReconnectException;
use Hopex\BambuLab\Transport\Exceptions\TransportNotConnectedException;
use Hopex\BambuLab\Transport\ReconnectPolicy;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Проверяет ожидание состояния и автоматическое
 * восстановление соединения клиента.
 */
final class BambuClientReconnectTest extends TestCase
{
    /**
     * Проверяет успешное ручное переподключение.
     */
    public function testItReconnects(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        self::assertTrue(
            $client->reconnect(
                new ReconnectPolicy(
                    attempts: 1,
                    delayMilliseconds: 0,
                    subscriptionWarmupMilliseconds: 0,
                    synchronizeAfterReconnect: false,
                    clearStateBeforeReconnect: false,
                ),
            ),
        );

        self::assertTrue($client->isConnected());
        self::assertSame(1, $transport->connectCount());
        self::assertSame(1, $transport->disconnectCount());

        self::assertSame(
            $client->credentials(),
            $transport->credentials(),
        );
    }

    /**
     * Проверяет отключённую политику переподключения.
     */
    public function testReconnectReturnsFalseWhenPolicyIsDisabled(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        self::assertFalse(
            $client->reconnect(
                new ReconnectPolicy(
                    enabled: false,
                ),
            ),
        );

        self::assertFalse($client->isConnected());
        self::assertSame(0, $transport->connectCount());
        self::assertSame(0, $transport->disconnectCount());
    }

    /**
     * Проверяет повторную попытку после ошибки подключения.
     */
    public function testItRetriesFailedConnection(): void
    {
        $transport = new FakeTransport();

        /*
         * Исключение сбрасывается FakeTransport после первого connect().
         */
        $transport->connectException = new RuntimeException(
            'First connection failed.',
        );

        $client = $this->createClient($transport);

        self::assertTrue(
            $client->reconnect(
                new ReconnectPolicy(
                    attempts: 2,
                    delayMilliseconds: 0,
                    subscriptionWarmupMilliseconds: 0,
                    synchronizeAfterReconnect: false,
                    clearStateBeforeReconnect: false,
                ),
            ),
        );

        self::assertTrue($client->isConnected());
        self::assertSame(2, $transport->connectCount());

        /*
         * Первая попытка вызывает disconnect() до connect()
         * и ещё один disconnect() после ошибки.
         * Вторая попытка снова начинает с disconnect().
         */
        self::assertSame(3, $transport->disconnectCount());
    }

    /**
     * Проверяет исключение после исчерпания попыток.
     */
    public function testItThrowsWhenReconnectAttemptsAreExhausted(): void
    {
        $transport = new FakeTransport();
        $transport->connectException = new RuntimeException(
            'Connection failed.',
        );

        $client = $this->createClient($transport);

        $this->expectException(
            ReconnectException::class,
        );

        $client->reconnect(
            new ReconnectPolicy(
                attempts: 1,
                delayMilliseconds: 0,
                subscriptionWarmupMilliseconds: 0,
                synchronizeAfterReconnect: false,
                clearStateBeforeReconnect: false,
            ),
        );
    }

    /**
     * Проверяет синхронизацию после переподключения.
     */
    public function testItSynchronizesAfterReconnect(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $client->reconnect(
            new ReconnectPolicy(
                attempts: 1,
                delayMilliseconds: 0,
                subscriptionWarmupMilliseconds: 0,
                synchronizeAfterReconnect: true,
                clearStateBeforeReconnect: false,
            ),
        );

        self::assertSame(
            [
                [
                    'pushing' => [
                        'sequence_id' => '1',
                        'command' => 'pushall',
                        'version' => 1,
                        'push_target' => 1,
                    ],
                ],
                [
                    'info' => [
                        'sequence_id' => '2',
                        'command' => 'get_version',
                    ],
                ],
                [
                    'upgrade' => [
                        'sequence_id' => '3',
                        'command' => 'get_history',
                    ],
                ],
            ],
            $transport->sentMessages,
        );
    }

    /**
     * Проверяет очистку накопленного состояния
     * перед переподключением.
     */
    public function testItClearsStateBeforeReconnect(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $transport->receive([
            'print' => [
                'gcode_state' => 'RUNNING',
                'gcode_file' => 'model.3mf',
            ],
        ]);

        self::assertSame(
            GcodeState::RUNNING,
            $client->state()->gcodeState(),
        );

        $client->reconnect(
            new ReconnectPolicy(
                attempts: 1,
                delayMilliseconds: 0,
                subscriptionWarmupMilliseconds: 0,
                synchronizeAfterReconnect: false,
                clearStateBeforeReconnect: true,
            ),
        );

        self::assertNull(
            $client->state()->gcodeState(),
        );
    }

    /**
     * Проверяет сохранение состояния, если очистка отключена.
     */
    public function testItPreservesStateWhenClearingIsDisabled(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $transport->receive([
            'print' => [
                'gcode_state' => 'RUNNING',
            ],
        ]);

        $client->reconnect(
            new ReconnectPolicy(
                attempts: 1,
                delayMilliseconds: 0,
                subscriptionWarmupMilliseconds: 0,
                synchronizeAfterReconnect: false,
                clearStateBeforeReconnect: false,
            ),
        );

        self::assertSame(
            GcodeState::RUNNING,
            $client->state()->gcodeState(),
        );
    }

    /**
     * Проверяет обычную итерацию без переподключения.
     */
    public function testTickWithReconnectReturnsTrueWithoutFailure(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        self::assertTrue(
            $client->tickWithReconnect(
                policy: new ReconnectPolicy(
                    attempts: 1,
                    delayMilliseconds: 0,
                    subscriptionWarmupMilliseconds: 0,
                    synchronizeAfterReconnect: false,
                    clearStateBeforeReconnect: false,
                ),
                allowSleep: false,
            ),
        );

        self::assertSame(
            1,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет восстановление соединения после ошибки tick().
     */
    public function testTickWithReconnectRestoresConnection(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->tickException = new TransportNotConnectedException();

        self::assertFalse(
            $client->tickWithReconnect(
                policy: new ReconnectPolicy(
                    attempts: 1,
                    delayMilliseconds: 0,
                    subscriptionWarmupMilliseconds: 0,
                    synchronizeAfterReconnect: false,
                    clearStateBeforeReconnect: false,
                ),
                allowSleep: false,
            ),
        );

        self::assertTrue(
            $client->isConnected(),
        );
    }

    /**
     * Проверяет передачу ошибки tick(), когда
     * автоматическое переподключение отключено.
     */
    public function testTickWithReconnectThrowsWhenDisabled(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->tickException = new TransportNotConnectedException();

        $this->expectException(
            TransportNotConnectedException::class,
        );

        $client->tickWithReconnect(
            policy: new ReconnectPolicy(
                enabled: false,
            ),
        );
    }

    /**
     * Проверяет немедленное выполнение уже истинного условия.
     */
    public function testWaitUntilReturnsImmediatelyWhenConditionIsMet(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        self::assertTrue(
            $client->waitUntil(
                condition: static fn(): bool => true,
                timeoutSeconds: 1,
                allowSleep: false,
            ),
        );

        self::assertSame(
            0,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет выполнение условия после входящего сообщения.
     */
    public function testWaitUntilProcessesIncomingMessage(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->tickCallback = static function (
            FakeTransport $transport,
        ): void {
            $transport->receive([
                'print' => [
                    'mc_percent' => 50,
                ],
            ]);
        };

        self::assertTrue(
            $client->waitUntil(
                condition: static fn($state): bool =>
                    ($state->progress() ?? 0) >= 50,
                timeoutSeconds: 1,
                allowSleep: false,
            ),
        );

        self::assertSame(
            1,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет запрет некорректного таймаута.
     */
    public function testWaitUntilRejectsInvalidTimeout(): void
    {
        $client = $this->createConnectedClient(
            new FakeTransport(),
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'Timeout must be greater than zero.',
        );

        $client->waitUntil(
            condition: static fn(): bool => false,
            timeoutSeconds: 0,
        );
    }

    /**
     * Проверяет запрет ожидания без соединения.
     */
    public function testWaitUntilRejectsDisconnectedClient(): void
    {
        $client = $this->createClient(
            new FakeTransport(),
        );

        $this->expectException(
            TransportNotConnectedException::class,
        );

        $client->waitUntil(
            condition: static fn(): bool => false,
            timeoutSeconds: 1,
        );
    }

    /**
     * Проверяет немедленный возврат текущего состояния.
     */
    public function testWaitForStateReturnsCurrentStateImmediately(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->receive([
            'print' => [
                'gcode_state' => 'RUNNING',
            ],
        ]);

        self::assertSame(
            GcodeState::RUNNING,
            $client->waitForState(
                states: GcodeState::RUNNING,
                timeoutSeconds: 1,
                allowSleep: false,
            ),
        );

        self::assertSame(
            0,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет ожидание состояния через входящее сообщение.
     */
    public function testWaitForStateProcessesIncomingMessage(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->tickCallback = static function (
            FakeTransport $transport,
        ): void {
            $transport->receive([
                'print' => [
                    'gcode_state' => 'PAUSE',
                ],
            ]);
        };

        self::assertSame(
            GcodeState::PAUSE,
            $client->waitForState(
                states: [
                    GcodeState::RUNNING,
                    GcodeState::PAUSE,
                ],
                timeoutSeconds: 1,
                allowSleep: false,
            ),
        );
    }

    /**
     * Проверяет запрет пустого списка состояний.
     */
    public function testWaitForStateRejectsEmptyStateList(): void
    {
        $client = $this->createConnectedClient(
            new FakeTransport(),
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'At least one G-code state must be provided.',
        );

        $client->waitForState(
            states: [],
        );
    }

    /**
     * Проверяет запрет элементов неправильного типа.
     */
    public function testWaitForStateRejectsInvalidStateValue(): void
    {
        $client = $this->createConnectedClient(
            new FakeTransport(),
        );

        $this->expectException(
            InvalidArgumentException::class,
        );

        $this->expectExceptionMessage(
            'All expected states must be instances of GcodeState.',
        );

        $client->waitForState(
            states: [
                GcodeState::RUNNING,
                'PAUSE',
            ],
        );
    }

    /**
     * Проверяет ожидание полной синхронизации состояния.
     */
    public function testWaitUntilReadyProcessesFullState(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $transport->tickCallback = static function (
            FakeTransport $transport,
        ): void {
            $transport->receive([
                'print' => [
                    'gcode_state' => 'IDLE',
                    'nozzle_temper' => 25.0,
                    'bed_temper' => 24.0,
                    'mc_percent' => 0,
                    'mc_remaining_time' => 0,
                ],
            ]);
        };

        self::assertTrue(
            $client->waitUntilReady(
                timeoutSeconds: 1,
            ),
        );

        self::assertSame(
            1,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет обычное завершение runWithReconnect().
     */
    public function testRunWithReconnectReturnsWhenConnectionRemainsActive(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->runWithReconnect(
            new ReconnectPolicy(
                attempts: 1,
                delayMilliseconds: 0,
                subscriptionWarmupMilliseconds: 0,
                synchronizeAfterReconnect: false,
                clearStateBeforeReconnect: false,
            ),
        );

        self::assertTrue(
            $transport->isRunning(),
        );

        self::assertTrue(
            $client->isConnected(),
        );
    }

    /**
     * Создаёт отключённый клиент.
     */
    private function createClient(
        FakeTransport $transport,
    ): BambuClient {
        return new BambuClient(
            credentials: $this->credentials(),
            transport: $transport,
        );
    }

    /**
     * Создаёт подключённый клиент без синхронизации.
     */
    private function createConnectedClient(
        FakeTransport $transport,
    ): BambuClient {
        $client = $this->createClient($transport);

        $client->connect(
            synchronize: false,
            subscriptionWarmupMilliseconds: 0,
        );

        return $client;
    }

    /**
     * Создаёт тестовые учётные данные.
     */
    private function credentials(): PrinterCredentials
    {
        return new PrinterCredentials(
            host: '192.168.50.104',
            accessCode: 'test-access-code',
            serialNumber: '01P00C510900280',
        );
    }
}