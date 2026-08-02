<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit;

use Hopex\BambuLab\BambuClient;
use Hopex\BambuLab\Camera\CameraApi;
use Hopex\BambuLab\Device\DeviceApi;
use Hopex\BambuLab\Events\EventsApi;
use Hopex\BambuLab\Fan\FanApi;
use Hopex\BambuLab\Files\FilesApi;
use Hopex\BambuLab\Firmware\FirmwareApi;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Gcode\GcodeApi;
use Hopex\BambuLab\Hms\HmsApi;
use Hopex\BambuLab\Light\LightApi;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Printer\PrinterApi;
use Hopex\BambuLab\Printer\PrinterState;
use Hopex\BambuLab\Temperature\TemperatureApi;
use Hopex\BambuLab\Tests\Fakes\FakeTransport;
use Hopex\BambuLab\Transport\Exceptions\TransportNotConnectedException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет основную работу клиента Bambu Lab.
 */
final class BambuClientTest extends TestCase
{
    /**
     * Проверяет начальное отключённое состояние клиента.
     */
    public function testItStartsDisconnected(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        self::assertFalse(
            $client->isConnected(),
        );
    }

    /**
     * Проверяет регистрацию внутреннего обработчика транспорта.
     */
    public function testItRegistersTransportMessageHandler(): void
    {
        $transport = new FakeTransport();

        $this->createClient($transport);

        self::assertSame(
            1,
            $transport->handlersCount(),
        );
    }

    /**
     * Проверяет возврат переданных учётных данных.
     */
    public function testItReturnsCredentials(): void
    {
        $transport = new FakeTransport();
        $credentials = $this->credentials();

        $client = new BambuClient(
            credentials: $credentials,
            transport: $transport,
        );

        self::assertSame(
            $credentials,
            $client->credentials(),
        );
    }

    /**
     * Проверяет подключение без первичной синхронизации.
     */
    public function testItConnectsWithoutSynchronization(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $result = $client->connect(
            synchronize: false,
            subscriptionWarmupMilliseconds: 0,
        );

        self::assertSame(
            $client,
            $result,
        );

        self::assertTrue(
            $client->isConnected(),
        );

        self::assertSame(
            $client->credentials(),
            $transport->credentials(),
        );

        self::assertSame(
            [],
            $transport->sentMessages,
        );
    }

    /**
     * Проверяет первичную синхронизацию после подключения.
     */
    public function testItSynchronizesAfterConnection(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $client->connect(
            // synchronize: true,
            subscriptionWarmupMilliseconds: 0,
        );

        self::assertTrue(
            $client->isConnected(),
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
     * Проверяет отсутствие повторного подключения.
     */
    public function testItDoesNotReconnectWhenAlreadyConnected(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $client->connect(
            synchronize: false,
            subscriptionWarmupMilliseconds: 0,
        );

        $transport->clearSentMessages();

        $result = $client->connect(
            // synchronize: true,
            subscriptionWarmupMilliseconds: 0,
        );

        self::assertSame(
            $client,
            $result,
        );

        self::assertTrue(
            $client->isConnected(),
        );

        /*
         * Повторная синхронизация не выполняется, потому что connect()
         * завершился досрочно.
         */
        self::assertSame(
            [],
            $transport->sentMessages,
        );
    }

    /**
     * Проверяет отключение клиента.
     */
    public function testItDisconnects(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->disconnect();

        self::assertFalse(
            $client->isConnected(),
        );
    }

    /**
     * Проверяет безопасное повторное отключение.
     */
    public function testItIgnoresRepeatedDisconnect(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->disconnect();
        $client->disconnect();

        self::assertFalse(
            $client->isConnected(),
        );
    }

    /**
     * Проверяет отправку произвольного payload.
     */
    public function testItSendsPayload(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $payload = [
            'system' => [
                'command' => 'test',
            ],
        ];

        self::assertTrue(
            $client->send($payload),
        );

        self::assertSame(
            $payload,
            $transport->lastMessage(),
        );
    }

    /**
     * Проверяет возврат результата транспорта.
     */
    public function testSendReturnsTransportResult(): void
    {
        $transport = new FakeTransport();
        $transport->nextSendResult = false;

        $client = $this->createConnectedClient($transport);

        self::assertFalse(
            $client->send([
                'system' => [
                    'command' => 'test',
                ],
            ]),
        );
    }

    /**
     * Проверяет запрет отправки без соединения.
     */
    public function testItRejectsSendingWhenDisconnected(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $this->expectException(
            TransportNotConnectedException::class,
        );

        $client->send([
            'system' => [
                'command' => 'test',
            ],
        ]);
    }

    /**
     * Проверяет одну итерацию транспорта.
     */
    public function testItTicksTransport(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->tick(
            allowSleep: false,
        );

        self::assertSame(
            1,
            $transport->tickCount(),
        );
    }

    /**
     * Проверяет запрет tick() без соединения.
     */
    public function testItRejectsTickWhenDisconnected(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $this->expectException(
            TransportNotConnectedException::class,
        );

        $client->tick();
    }

    /**
     * Проверяет запуск транспортного цикла.
     */
    public function testItRunsTransport(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->run();

        self::assertTrue(
            $transport->isRunning(),
        );
    }

    /**
     * Проверяет запрет run() без соединения.
     */
    public function testItRejectsRunWhenDisconnected(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $this->expectException(
            TransportNotConnectedException::class,
        );

        $client->run();
    }

    /**
     * Проверяет остановку транспортного цикла.
     */
    public function testItStopsTransport(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        $client->run();

        self::assertTrue(
            $transport->isRunning(),
        );

        $client->stop();

        self::assertFalse(
            $transport->isRunning(),
        );

        /*
         * stop() не должен закрывать соединение.
         */
        self::assertTrue(
            $client->isConnected(),
        );
    }

    /**
     * Проверяет обновление PrinterState входящим сообщением.
     */
    public function testItUpdatesStateFromIncomingMessage(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $transport->receive([
            'print' => [
                'gcode_state' => 'RUNNING',
                'gcode_file' => 'model.3mf',
                'mc_percent' => 25,
                'mc_remaining_time' => 60,
                'layer_num' => 5,
                'total_layer_num' => 20,
                'wifi_signal' => '-52dBm',
            ],
        ]);

        self::assertSame(
            'model.3mf',
            $client->state()->currentJob()?->fileName,
        );

        self::assertSame(
            25,
            $client->state()->currentJob()?->progress,
        );

        self::assertSame(
            '-52dBm',
            $client->device()->wifiSignal(),
        );

        self::assertSame(
            -52,
            $client->device()->wifiSignalDbm(),
        );
    }

    /**
     * Проверяет вызов пользовательского обработчика сообщения.
     */
    public function testItCallsUserMessageHandler(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $receivedPayload = null;

        $result = $client->onMessage(
            static function (array $payload) use (&$receivedPayload): void {
                $receivedPayload = $payload;
            },
        );

        $payload = [
            'print' => [
                'gcode_state' => 'IDLE',
            ],
        ];

        $transport->receive($payload);

        self::assertSame(
            $client,
            $result,
        );

        self::assertSame(
            $payload,
            $receivedPayload,
        );
    }

    /**
     * Проверяет порядок вызова пользовательских обработчиков.
     */
    public function testItCallsMessageHandlersInRegistrationOrder(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $calls = [];

        $client->onMessage(
            static function () use (&$calls): void {
                $calls[] = 'first';
            },
        );

        $client->onMessage(
            static function () use (&$calls): void {
                $calls[] = 'second';
            },
        );

        $transport->receive([
            'print' => [
                'gcode_state' => 'IDLE',
            ],
        ]);

        self::assertSame(
            [
                'first',
                'second',
            ],
            $calls,
        );
    }

    /**
     * Проверяет, что состояние обновляется до пользовательского обработчика.
     */
    public function testItUpdatesStateBeforeCallingMessageHandler(): void
    {
        $transport = new FakeTransport();
        $client = $this->createClient($transport);

        $stateInsideHandler = null;

        $client->onMessage(
            static function () use (
                $client,
                &$stateInsideHandler,
            ): void {
                $stateInsideHandler = $client->state()->gcodeState();
            },
        );

        $transport->receive([
            'print' => [
                'gcode_state' => 'RUNNING',
            ],
        ]);

        self::assertSame(
            GcodeState::RUNNING,
            $stateInsideHandler,
        );
    }

    /**
     * Проверяет доступ к накопленному состоянию.
     */
    public function testItReturnsPrinterState(): void
    {
        $client = $this->createClient(
            new FakeTransport(),
        );

        self::assertInstanceOf(
            PrinterState::class,
            $client->state(),
        );

        self::assertSame(
            $client->state(),
            $client->state(),
        );
    }

    /**
     * Проверяет доступ ко всем предметным API клиента.
     */
    public function testItReturnsDomainApis(): void
    {
        $client = $this->createClient(
            new FakeTransport(),
        );

        self::assertInstanceOf(
            PrinterApi::class,
            $client->printer(),
        );

        self::assertInstanceOf(
            GcodeApi::class,
            $client->gcode(),
        );

        self::assertInstanceOf(
            LightApi::class,
            $client->light(),
        );

        self::assertInstanceOf(
            TemperatureApi::class,
            $client->temperature(),
        );

        self::assertInstanceOf(
            FanApi::class,
            $client->fans(),
        );

        self::assertInstanceOf(
            FilesApi::class,
            $client->files(),
        );

        self::assertInstanceOf(
            DeviceApi::class,
            $client->device(),
        );

        self::assertInstanceOf(
            FirmwareApi::class,
            $client->firmware(),
        );

        self::assertInstanceOf(
            HmsApi::class,
            $client->hms(),
        );

        self::assertInstanceOf(
            CameraApi::class,
            $client->camera(),
        );

        self::assertInstanceOf(
            EventsApi::class,
            $client->events(),
        );
    }

    /**
     * Проверяет, что API клиента используют общий sender.
     */
    public function testDomainApisSendThroughTransport(): void
    {
        $transport = new FakeTransport();
        $client = $this->createConnectedClient($transport);

        self::assertTrue(
            $client->light()->turnOn(),
        );

        self::assertSame(
            [
                'system' => [
                    'led_mode' => 'on',
                ],
            ],
            $transport->lastMessage(),
        );

        self::assertTrue(
            $client->temperature()->setNozzle(220),
        );

        self::assertSame(
            [
                'print' => [
                    'sequence_id' => '0',
                    'command' => 'gcode_line',
                    'param' => "M104 S220\n",
                ],
            ],
            $transport->lastMessage(),
        );

        self::assertTrue(
            $client->fans()->setPart(128),
        );

        self::assertSame(
            [
                'print' => [
                    'sequence_id' => '0',
                    'command' => 'gcode_line',
                    'param' => "M106 P1 S128\n",
                ],
            ],
            $transport->lastMessage(),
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