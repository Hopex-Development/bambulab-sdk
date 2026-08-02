<?php

declare(strict_types=1);

namespace Hopex\BambuLab;

use Closure;
use Hopex\BambuLab\Camera\CameraApi;
use Hopex\BambuLab\Camera\Contracts\CameraTransportContract;
use Hopex\BambuLab\Camera\TcpCameraTransport;
use Hopex\BambuLab\Device\DeviceApi;
use Hopex\BambuLab\Events\EventsApi;
use Hopex\BambuLab\Events\PrinterStateSnapshot;
use Hopex\BambuLab\Fan\FanApi;
use Hopex\BambuLab\Files\Contracts\FileTransferContract;
use Hopex\BambuLab\Files\CurlFtpsFileTransfer;
use Hopex\BambuLab\Files\FilesApi;
use Hopex\BambuLab\Firmware\DTO\FirmwareUpgradeState;
use Hopex\BambuLab\Firmware\FirmwareApi;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Gcode\GcodeApi;
use Hopex\BambuLab\Gcode\GcodeValidator;
use Hopex\BambuLab\Hms\HmsApi;
use Hopex\BambuLab\Light\Enum\LightState;
use Hopex\BambuLab\Light\LightApi;
use Hopex\BambuLab\Printer\DTO\PrinterCapabilities;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Printer\PrinterApi;
use Hopex\BambuLab\Printer\PrinterState;
use Hopex\BambuLab\Temperature\TemperatureApi;
use Hopex\BambuLab\Transport\Contracts\TransportContract;
use Hopex\BambuLab\Transport\Exceptions\ConnectionException;
use Hopex\BambuLab\Transport\Exceptions\ReconnectException;
use Hopex\BambuLab\Transport\Exceptions\TransportNotConnectedException;
use Hopex\BambuLab\Transport\ReconnectPolicy;
use InvalidArgumentException;
use Throwable;

/**
 * Основной клиент для взаимодействия с принтером Bambu Lab.
 *
 * Клиент объединяет транспорт, текущее состояние принтера и предметные API.
 * Он отвечает за подключение, получение сообщений, обновление состояния
 * и предоставление доступа к командам управления принтером.
 */
final class BambuClient
{
    /**
     * API управления процессом печати.
     */
    private readonly PrinterApi $printer;

    /**
     * Накопленное текущее состояние принтера.
     */
    private readonly PrinterState $state;

    /**
     * API управления подсветкой принтера.
     */
    private readonly LightApi $light;

    /**
     * API информации о прошивке принтера.
     */
    private readonly FirmwareApi $firmware;

    /**
     * API отправки G-code команд.
     */
    private readonly GcodeApi $gcode;

    /**
     * API управления температурами принтера.
     */
    private readonly TemperatureApi $temperature;

    /**
     * API управления вентиляторами принтера.
     */
    private readonly FanApi $fans;

    /**
     * API работы с файлами принтера.
     */
    private readonly FilesApi $files;

    /**
     * API общей информации о принтере.
     */
    private readonly DeviceApi $device;

    /**
     * API системы мониторинга оборудования HMS.
     */
    private readonly HmsApi $hms;

    /**
     * API подписок на изменения состояния принтера.
     */
    private readonly EventsApi $events;

    /**
     * Признак запроса остановки цикла с автоматическим переподключением.
     */
    private bool $reconnectLoopStopRequested = false;

    /**
     * Пользовательские обработчики входящих сообщений.
     *
     * @var list<Closure(array<string, mixed>): void>
     */
    private array $messageHandlers = [];

    /**
     * API получения изображений с камеры принтера.
     */
    private readonly CameraApi $camera;

    /**
     * Создаёт клиент для работы с принтером.
     *
     * Во время создания клиента:
     *
     * - создаётся хранилище состояния принтера;
     * - создаётся API управления печатью;
     * - создаётся API управления подсветкой;
     * - регистрируется внутренний обработчик входящих сообщений транспорта.
     *
     * Соединение с принтером автоматически не устанавливается.
     * Для подключения необходимо отдельно вызвать connect().
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     * @param TransportContract  $transport   Транспорт для обмена сообщениями.
     */
    public function __construct(
        private readonly PrinterCredentials $credentials,
        private readonly TransportContract $transport,
        ?FileTransferContract $fileTransfer = null,
        ?CameraTransportContract $cameraTransport = null,
    ) {
        $this->state = new PrinterState();
        $this->events = new EventsApi();

        $this->printer = new PrinterApi(
            sender: fn(array $payload): bool => $this->send($payload),
            stateResolver: fn(): ?GcodeState => $this->state->gcodeState(),
        );

        $this->light = new LightApi(
            sender: fn(array $payload): bool => $this->send($payload),
            stateResolver: fn(): ?LightState => $this->state->lightState(),
        );

        $this->gcode = new GcodeApi(
            sender: fn(array $payload): bool => $this->send($payload),
            validator: new GcodeValidator(),
        );

        $this->temperature = new TemperatureApi(
            sender: fn(string $command): bool => $this->gcode->send($command),
            bedTemperatureResolver: fn(): ?float => $this->state->bedTemperature(),
            bedTargetTemperatureResolver: fn(): ?float => $this->state->bedTargetTemperature(),
            nozzleTemperatureResolver: fn(): ?float => $this->state->nozzleTemperature(),
            nozzleTargetTemperatureResolver: fn(): ?float => $this->state->nozzleTargetTemperature(),
            chamberTemperatureResolver: fn(): ?float => $this->state->chamberTemperature(),
        );

        $this->fans = new FanApi(
            sender: fn(string $command): bool => $this->gcode->send($command),
            partSpeedResolver: fn(): ?int => $this->state->coolingFanSpeed(),
            auxiliarySpeedResolver: fn(): ?int => $this->state->auxiliaryFanSpeed(),
            chamberSpeedResolver: fn(): ?int => $this->state->chamberFanSpeed(),
            auxiliaryAvailableResolver: fn(): ?bool => $this->state->auxiliaryFanAvailable(),
            chamberAvailableResolver: fn(): ?bool => $this->state->chamberFanAvailable(),
        );

        $this->files = new FilesApi(
            credentials: $this->credentials,
            transfer: $fileTransfer ?? new CurlFtpsFileTransfer(),
        );

        /*
         * DeviceApi нужно создавать после TemperatureApi, потому что resolver
         * использует $this->temperature.
         */
        $this->device = new DeviceApi(
            credentials: $this->credentials,
            wifiSignalResolver: fn(): ?string => $this->state->wifiSignal(),
            nozzleTypeResolver: fn(): ?string => $this->state->nozzleType(),
            nozzleDiameterResolver: fn(): ?float => $this->state->nozzleDiameter(),
            sdCardResolver: fn(): ?bool => $this->state->sdCardAvailable(),
            amsResolver: fn(): bool => $this->state->hasAms(),
            cameraAvailableResolver: fn(): ?bool => $this->state->cameraAvailable(),
            cameraRecordingResolver: fn(): ?bool => $this->state->cameraRecordingEnabled(),
            timelapseResolver: fn(): ?bool => $this->state->timelapseEnabled(),
            lifecycleResolver: fn(): ?string => $this->state->lifecycle(),
            capabilitiesResolver: fn(): PrinterCapabilities => new PrinterCapabilities(
                camera: $this->state->cameraAvailable(),
                ams: $this->state->amsAvailable(),
                sdCard: $this->state->sdCardAvailable(),
                auxiliaryFan: $this->state->auxiliaryFanAvailable(),
                chamberFan: $this->state->chamberFanAvailable(),
                maximumBedTemperature: $this->temperature->maximumBedTemperature(),
                maximumNozzleTemperature: $this->temperature->maximumNozzleTemperature(),
            ),
        );

        $this->firmware = new FirmwareApi(
            modulesResolver: fn(): array => $this->state->firmwareModules(),
            historyResolver: fn(): array => $this->state->firmwareHistory(),
            upgradeStateResolver: fn(): ?FirmwareUpgradeState => $this->state->firmwareUpgradeState(),
            versionRequester: fn(): bool => $this->printer->requestVersion(),
            historyRequester: fn(): bool => $this->printer->requestFirmwareHistory(),
        );

        $this->hms = new HmsApi(
            messagesResolver: fn(): array => $this->state->hmsMessages(),
            refreshRequester: fn(): bool => $this->printer->requestFullState(),
        );

        $this->camera = new CameraApi(
            credentials: $this->credentials,
            transport: $cameraTransport ?? new TcpCameraTransport(),
            availableResolver: fn(): ?bool => $this->state->cameraAvailable(),
        );

        $this->transport->onMessage(fn(array $payload) => $this->handleMessage($payload));
    }

    /**
     * Отправляет произвольное сообщение принтеру.
     *
     * Метод предоставляет низкоуровневый доступ к протоколу и используется
     * предметными API для отправки команд.
     *
     * Возвращаемое значение подтверждает передачу сообщения транспорту,
     * но не гарантирует выполнение команды самим принтером.
     *
     * @param array<string, mixed> $payload Данные отправляемого сообщения.
     *
     * @return bool true, если транспорт успешно принял сообщение для отправки.
     *
     * @throws TransportNotConnectedException Если клиент не подключён.
     */
    public function send(array $payload): bool
    {
        $this->ensureConnected();

        return $this->transport->send($payload);
    }

    /**
     * Проверяет наличие активного соединения с принтером.
     *
     * @throws TransportNotConnectedException Если транспорт не подключён.
     */
    private function ensureConnected(): void
    {
        if (!$this->isConnected()) {
            throw new TransportNotConnectedException();
        }
    }

    /**
     * Проверяет, установлено ли соединение с принтером.
     *
     * @return bool true, если транспорт подключён.
     */
    public function isConnected(): bool
    {
        return $this->transport->isConnected();
    }

    /**
     * Регистрирует пользовательский обработчик входящих сообщений.
     *
     * Обработчик вызывается после обновления PrinterState и получает
     * исходный массив данных, пришедший от транспорта.
     *
     * Можно зарегистрировать несколько обработчиков. Они вызываются
     * в порядке регистрации.
     *
     * @param Closure(array<string, mixed>): void $handler Обработчик сообщения.
     *
     * @return self Текущий экземпляр клиента.
     */
    public function onMessage(Closure $handler): self
    {
        $this->messageHandlers[] = $handler;

        return $this;
    }

    /**
     * Обрабатывает входящее сообщение от транспорта.
     *
     * До обновления создаётся предыдущий снимок состояния. После применения
     * сообщения создаётся новый снимок, на основании которого вызываются
     * зарегистрированные события.
     *
     * Пользовательские onMessage-обработчики вызываются после обновления
     * состояния и отправки событий.
     *
     * @param array<string, mixed> $payload Входящее сообщение.
     */
    private function handleMessage(array $payload): void
    {
        $previous = PrinterStateSnapshot::fromState(
            $this->state,
        );

        $this->state->update($payload);

        $current = PrinterStateSnapshot::fromState(
            $this->state,
        );

        $this->events->dispatch(
            previous: $previous,
            current: $current,
        );

        foreach ($this->messageHandlers as $handler) {
            $handler($payload);
        }
    }

    /**
     * Выполняет одну итерацию обработки сообщений с автоматическим
     * восстановлением соединения при сетевой ошибке.
     *
     * После успешного переподключения метод завершается. Новые сообщения
     * будут обработаны следующим вызовом tickWithReconnect().
     *
     * @param ReconnectPolicy|null $policy     Политика переподключения.
     * @param bool                 $allowSleep Разрешить транспорту паузу между операциями.
     *
     * @return bool true, если итерация выполнена без переподключения;
     *              false, если соединение пришлось восстановить.
     *
     * @throws ConnectionException Если автоматическое переподключение отключено.
     * @throws ReconnectException Если соединение восстановить не удалось.
     *
     * @example
     *          $policy = new ReconnectPolicy(
     *              attempts: 5,
     *              delayMilliseconds: 2_000,
     *          );
     *          while (true) {
     *              $client->tickWithReconnect($policy);
     *          }
     */
    public function tickWithReconnect(
        ?ReconnectPolicy $policy = null,
        bool $allowSleep = true,
    ): bool {
        $policy ??= new ReconnectPolicy();

        try {
            $this->tick($allowSleep);

            return true;
        } catch (ConnectionException $exception) {
            if (!$policy->enabled) {
                throw $exception;
            }

            $this->reconnect($policy);

            return false;
        }
    }

    /**
     * Выполняет одну итерацию обработки входящих сообщений.
     *
     * Метод подходит для неблокирующих сценариев, где приложение
     * самостоятельно управляет основным циклом выполнения.
     *
     * @param bool $allowSleep Разрешить транспорту приостанавливать выполнение
     *                         между сетевыми операциями.
     *
     * @throws TransportNotConnectedException Если клиент не подключён.
     */
    public function tick(bool $allowSleep = true): void
    {
        $this->ensureConnected();

        $this->transport->tick($allowSleep);
    }

    /**
     * Восстанавливает соединение с принтером.
     *
     * Клиент последовательно выполняет разрешённое количество попыток.
     * Между неудачными попытками применяется фиксированная задержка.
     *
     * После успешного подключения клиент даёт MQTT-подписке время
     * активироваться и при необходимости запрашивает полное состояние.
     *
     * Зарегистрированные обработчики EventsApi и onMessage сохраняются,
     * поскольку переподключение не создаёт новый экземпляр BambuClient.
     *
     * @param ReconnectPolicy|null $policy Политика переподключения.
     *
     * @return bool true после успешного восстановления соединения.
     *
     * @throws ReconnectException Если все попытки завершились ошибкой.
     */
    public function reconnect(
        ?ReconnectPolicy $policy = null,
    ): bool {
        $policy ??= new ReconnectPolicy();

        if (!$policy->enabled) {
            return false;
        }

        $lastException = null;

        for ($attempt = 1; $attempt <= $policy->attempts; $attempt++) {
            if ($attempt > 1 && $policy->delayMilliseconds > 0) {
                usleep(
                    $policy->delayMilliseconds * 1_000,
                );
            }

            try {
                /*
                 * disconnect() должен очищать транспорт даже после
                 * аварийного разрыва соединения.
                 */
                $this->transport->disconnect();

                if ($policy->clearStateBeforeReconnect) {
                    $this->state->clear();
                }

                $this->transport->connect(
                    $this->credentials,
                );

                $this->warmUpSubscription(
                    $policy->subscriptionWarmupMilliseconds,
                );

                if ($policy->synchronizeAfterReconnect) {
                    $this->printer->synchronize();
                }

                return true;
            } catch (Throwable $exception) {
                $lastException = $exception;

                /*
                 * Удаляем частично созданный клиент перед новой попыткой.
                 */
                $this->transport->disconnect();
            }
        }

        throw ReconnectException::attemptsExhausted(
            attempts: $policy->attempts,
            previous: $lastException,
        );
    }

    /**
     * Закрывает соединение с принтером.
     *
     * Если транспорт уже отключён, метод ничего не делает.
     */
    public function disconnect(): void
    {
        if ($this->isConnected()) {
            $this->transport->disconnect();
        }
    }

    /**
     * Устанавливает соединение с принтером.
     *
     * После подключения клиент активирует MQTT-подписку и при необходимости
     * выполняет первичную синхронизацию состояния.
     *
     * @param bool $synchronize                    Выполнить первичную синхронизацию.
     * @param int  $subscriptionWarmupMilliseconds Время активации подписки.
     *
     * @return self Текущий экземпляр клиента.
     */
    public function connect(
        bool $synchronize = true,
        int $subscriptionWarmupMilliseconds = 1_000,
    ): self {
        if ($this->isConnected()) {
            return $this;
        }

        $this->transport->connect(
            $this->credentials,
        );

        $this->warmUpSubscription(
            $subscriptionWarmupMilliseconds,
        );

        if ($synchronize) {
            $this->printer->synchronize();
        }

        return $this;
    }

    /**
     * Обрабатывает транспортный цикл после подключения.
     *
     * Это даёт MQTT-клиенту время отправить SUBSCRIBE и получить SUBACK
     * до отправки команд, ответы на которые приходят через подписку.
     *
     * @param int $milliseconds Продолжительность обработки в миллисекундах.
     */
    private function warmUpSubscription(int $milliseconds): void
    {
        if ($milliseconds <= 0) {
            return;
        }

        $startedAt = microtime(true);
        $durationSeconds = $milliseconds / 1_000;

        while (microtime(true) - $startedAt < $durationSeconds) {
            $this->transport->tick();
        }
    }

    /**
     * Возвращает API камеры принтера.
     *
     * Камера использует отдельное TLS-соединение и не зависит
     * от текущего состояния MQTT-транспорта.
     *
     * @return CameraApi
     */
    public function camera(): CameraApi
    {
        return $this->camera;
    }

    /**
     * Возвращает API подписок на события принтера.
     *
     * Обработчики вызываются во время tick() или run().
     *
     * @return EventsApi
     */
    public function events(): EventsApi
    {
        return $this->events;
    }

    /**
     * Возвращает API системы мониторинга оборудования HMS.
     *
     * @return HmsApi
     */
    public function hms(): HmsApi
    {
        return $this->hms;
    }

    /**
     * Возвращает API информации о прошивке принтера.
     *
     * @return FirmwareApi
     */
    public function firmware(): FirmwareApi
    {
        return $this->firmware;
    }

    /**
     * Возвращает API общей информации о принтере.
     *
     * @return DeviceApi
     */
    public function device(): DeviceApi
    {
        return $this->device;
    }

    /**
     * Ожидает перехода принтера в одно из указанных состояний G-code.
     *
     * Метод принимает как одно состояние, так и список допустимых состояний.
     * Во время ожидания клиент продолжает обрабатывать MQTT-сообщения.
     *
     * Если текущее состояние уже входит в ожидаемый список, оно возвращается
     * немедленно.
     *
     * @param GcodeState|list<GcodeState> $states         Ожидаемое состояние
     *                                                    или список состояний.
     * @param int                         $timeoutSeconds Максимальное время ожидания в секундах.
     * @param bool                        $allowSleep     Разрешить транспорту приостанавливать выполнение
     *                                                    между сетевыми операциями.
     *
     * @return GcodeState|null Полученное состояние или null,
     *                         если время ожидания истекло.
     *
     * @throws InvalidArgumentException Если передан пустой список состояний
     *                                  или некорректный таймаут.
     * @throws TransportNotConnectedException Если клиент не подключён.
     *
     * @example
     *         // Ожидание запуска
     *         $state = $client->waitForState(
     *             GcodeState::RUNNING,
     *             timeoutSeconds: 300,
     *         );
     *         if ($state === null) {
     *             throw new RuntimeException('Принтер не начал печать.');
     *         }
     *
     *         // Ожидание паузы или ошибки
     *         $state = $client->waitForState(
     *             states: [
     *                 GcodeState::PAUSE,
     *                 GcodeState::FAILED,
     *             ],
     *             timeoutSeconds: 60,
     *          );
     */
    public function waitForState(
        GcodeState | array $states,
        int $timeoutSeconds = 30,
        bool $allowSleep = true,
    ): ?GcodeState {
        $expectedStates = $states instanceof GcodeState
            ? [$states]
            : array_values($states);

        if ($expectedStates === []) {
            throw new InvalidArgumentException(
                'At least one G-code state must be provided.',
            );
        }

        foreach ($expectedStates as $state) {
            if (!$state instanceof GcodeState) {
                throw new InvalidArgumentException(
                    'All expected states must be instances of GcodeState.',
                );
            }
        }

        $matchedState = null;

        $matched = $this->waitUntil(
            condition: function (PrinterState $state) use (
                $expectedStates,
                &$matchedState,
            ): bool {
                $currentState = $state->gcodeState();

                if (
                    $currentState === null
                    || !in_array($currentState, $expectedStates, true)
                ) {
                    return false;
                }

                $matchedState = $currentState;

                return true;
            },
            timeoutSeconds: $timeoutSeconds,
            allowSleep: $allowSleep,
        );

        return $matched
            ? $matchedState
            : null;
    }

    /**
     * Ожидает выполнения пользовательского условия.
     *
     * Во время ожидания клиент продолжает обрабатывать входящие сообщения
     * транспорта через tick(). Условие получает текущее состояние принтера
     * после каждой итерации.
     *
     * Если условие уже выполнено на момент вызова, метод сразу возвращает true.
     *
     * @param Closure(PrinterState): bool $condition      Проверяемое условие.
     * @param int                         $timeoutSeconds Максимальное время ожидания в секундах.
     * @param bool                        $allowSleep     Разрешить транспорту приостанавливать выполнение
     *                                                    между сетевыми операциями.
     *
     * @return bool true, если условие выполнено;
     *              false, если время ожидания истекло.
     *
     * @throws InvalidArgumentException Если таймаут меньше или равен нулю.
     * @throws TransportNotConnectedException Если клиент не подключён.
     *
     * @example
     *           // Ожидание прогресса
     *           $reached = $client->waitUntil(
     *               condition: static fn(PrinterState $state): bool =>
     *                   ($state->progress() ?? 0) >= 50,
     *               timeoutSeconds: 3600,
     *           );
     *           if (!$reached) {
     *               throw new RuntimeException('Прогресс печати не достиг 50%.');
     *           }
     *
     *           // Ожидание выключения света
     *           $client->light()->turnOff();
     *           $client->waitUntil(
     *               condition: static fn(PrinterState $state): bool =>
     *                   $state->lightState() === LightState::OFF,
     *               timeoutSeconds: 10,
     *           );
     */
    public function waitUntil(
        Closure $condition,
        int $timeoutSeconds = 10,
        bool $allowSleep = true,
    ): bool {
        if ($timeoutSeconds <= 0) {
            throw new InvalidArgumentException(
                'Timeout must be greater than zero.',
            );
        }

        $this->ensureConnected();

        if ($condition($this->state)) {
            return true;
        }

        $startedAt = microtime(true);

        while (microtime(true) - $startedAt < $timeoutSeconds) {
            $this->transport->tick($allowSleep);

            if ($condition($this->state)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ожидает получения полного базового состояния принтера.
     *
     * @param int $timeoutSeconds Максимальное время ожидания в секундах.
     *
     * @return bool true, если состояние синхронизировано;
     *              false, если время ожидания истекло.
     *
     * @throws InvalidArgumentException Если таймаут меньше или равен нулю.
     * @throws TransportNotConnectedException Если клиент не подключён.
     */
    public function waitUntilReady(int $timeoutSeconds = 10): bool
    {
        return $this->waitUntil(
            condition: static fn(PrinterState $state): bool => $state->isSynchronized(),
            timeoutSeconds: $timeoutSeconds,
        );
    }

    /**
     * Останавливает активный цикл обработки сообщений.
     *
     * Метод останавливает как обычный run(), так и runWithReconnect().
     * Соединение с принтером при этом не закрывается.
     */
    public function stop(): void
    {
        $this->reconnectLoopStopRequested = true;

        $this->transport->stop();
    }

    /**
     * Возвращает API работы с файлами принтера.
     *
     * @return FilesApi
     */
    public function files(): FilesApi
    {
        return $this->files;
    }

    /**
     * Возвращает API управления подсветкой принтера.
     *
     * @return LightApi API управления подсветкой.
     */
    public function light(): LightApi
    {
        return $this->light;
    }

    /**
     * Возвращает API управления температурой.
     *
     * @return TemperatureApi API управления температурой.
     */
    public function temperature(): TemperatureApi
    {
        return $this->temperature;
    }

    /**
     * Возвращает API управления вентиляцией.
     *
     * @return FanApi API управления вентиляцией.
     */
    public function fans(): FanApi
    {
        return $this->fans;
    }

    /**
     * Запускает блокирующий цикл обработки сообщений с автоматическим
     * восстановлением MQTT-соединения.
     *
     * После сетевой ошибки клиент выполняет переподключение, повторно
     * активирует подписку и запрашивает состояние принтера.
     *
     * Цикл завершается после вызова stop(), если транспортный цикл
     * завершился без потери соединения, либо если переподключение
     * завершилось ошибкой.
     *
     * @param ReconnectPolicy|null $policy Политика переподключения.
     *
     * @throws ConnectionException Если автоматическое переподключение отключено.
     * @throws ReconnectException Если соединение восстановить не удалось.
     */
    public function runWithReconnect(
        ?ReconnectPolicy $policy = null,
    ): void {
        $policy ??= new ReconnectPolicy();

        $this->reconnectLoopStopRequested = false;

        while (!$this->reconnectLoopStopRequested) {
            try {
                $this->ensureConnected();

                $this->transport->run();

                /*
                 * Если run() завершился после обычного stop(), соединение
                 * остаётся активным и переподключение не требуется.
                 */
                if (
                    $this->reconnectLoopStopRequested
                    || $this->isConnected()
                ) {
                    return;
                }
            } catch (ConnectionException $exception) {
                if (!$policy->enabled) {
                    throw $exception;
                }
            }

            if ($this->reconnectLoopStopRequested) {
                return;
            }

            $this->reconnect($policy);
        }
    }

    /**
     * Запускает постоянный блокирующий цикл обработки сообщений.
     *
     * Метод удерживает текущий процесс до вызова stop(), отключения
     * транспорта или возникновения ошибки.
     *
     * Обычно используется в CLI-приложениях, демонах и worker-процессах.
     *
     * @throws TransportNotConnectedException Если клиент не подключён.
     */
    public function run(): void
    {
        $this->ensureConnected();

        $this->transport->run();
    }

    /**
     * Возвращает API отправки G-code команд.
     *
     * @return GcodeApi
     */
    public function gcode(): GcodeApi
    {
        return $this->gcode;
    }

    /**
     * Возвращает API управления процессом печати.
     *
     * @return PrinterApi API управления печатью.
     */
    public function printer(): PrinterApi
    {
        return $this->printer;
    }

    /**
     * Возвращает текущее накопленное состояние принтера.
     *
     * Объект PrinterState обновляется автоматически при получении
     * входящих сообщений от транспорта.
     *
     * @return PrinterState Текущее состояние принтера.
     */
    public function state(): PrinterState
    {
        return $this->state;
    }

    /**
     * Возвращает учётные данные текущего принтера.
     *
     * @return PrinterCredentials Учётные данные подключения.
     */
    public function credentials(): PrinterCredentials
    {
        return $this->credentials;
    }
}