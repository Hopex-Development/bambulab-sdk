<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Transport;

use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Transport\Contracts\TransportContract;
use Hopex\BambuLab\Transport\Exceptions\ConnectionException;
use Hopex\BambuLab\Transport\Exceptions\SerializationException;
use JsonException;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\Exceptions\ProtocolNotSupportedException;
use PhpMqtt\Client\MqttClient;
use Throwable;

final class MqttTransport implements TransportContract
{
    /**
     * Стандартный порт локального MQTT-сервера принтера.
     */
    private const int DEFAULT_PORT = 8883;

    /**
     * Стандартное имя пользователя для локального подключения к принтеру.
     */
    private const string DEFAULT_USERNAME = 'bblp';

    /**
     * Активный MQTT-клиент.
     */
    private ?MqttClient $client = null;

    /**
     * Учётные данные подключённого принтера.
     */
    private ?PrinterCredentials $credentials = null;

    /**
     * Признак установленного MQTT-соединения.
     */
    public bool $connected = false;

    /**
     * Признак запущенного блокирующего цикла обработки сообщений.
     */
    private bool $running = false;

    /**
     * Обработчики входящих сообщений от принтера.
     *
     * @var list<callable(array<string, mixed>): void>
     */
    private array $messageHandlers = [];

    /**
     * Время запуска текущего цикла обработки MQTT-сообщений.
     */
    private ?float $loopStartedAt = null;

    /**
     * Создаёт MQTT-транспорт с указанными параметрами подключения.
     *
     * @param int    $port              Порт MQTT-сервера принтера.
     * @param int    $keepAlive         Интервал MQTT keep-alive в секундах.
     * @param int    $connectionTimeout Таймаут подключения в секундах.
     * @param string $username          Имя пользователя MQTT.
     */
    public function __construct(
        private readonly int $port = self::DEFAULT_PORT,
        private readonly int $keepAlive = 60,
        private readonly int $connectionTimeout = 10,
        private readonly string $username = self::DEFAULT_USERNAME,
    ) {
        //
    }

    /**
     * Устанавливает MQTT-соединение с принтером.
     *
     * После успешного подключения транспорт подписывается на MQTT-топик
     * отчётов принтера. Если соединение уже установлено, метод ничего
     * не делает.
     *
     * Принтер использует TLS с самоподписанным сертификатом, поэтому
     * проверка сертификата и имени узла отключена.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     *
     * @throws ProtocolNotSupportedException Если MQTT-протокол не поддерживается.
     * @throws ConnectionException Если подключение или подписка завершились ошибкой.
     */
    public function connect(PrinterCredentials $credentials): void
    {
        if ($this->isConnected()) {
            return;
        }

        if ($this->client !== null) {
            $this->disconnect();
        }

        $this->credentials = $credentials;

        $client = new MqttClient(
            host: $credentials->host,
            port: $this->port,
            clientId: $this->createClientId(),
            protocol: MqttClient::MQTT_3_1_1,
        );

        $settings = new ConnectionSettings()
            ->setUsername($this->username)
            ->setPassword($credentials->accessCode)
            ->setKeepAliveInterval($this->keepAlive)
            ->setConnectTimeout($this->connectionTimeout)
            ->setUseTls(true)
            ->setTlsSelfSignedAllowed(true)
            ->setTlsVerifyPeer(false)
            ->setTlsVerifyPeerName(false);

        try {
            $client->connect(
                settings: $settings,
                useCleanSession: true,
            );

            $client->subscribe(
                topicFilter: $this->reportTopic(),
                callback: function (
                    string $topic,
                    string $message,
                ): void {
                    $this->handleMessage($message);
                },
            );
        } catch (Throwable $exception) {
            throw new ConnectionException(
                message: sprintf(
                    'Unable to connect to Bambu Lab printer at %s:%d.',
                    $credentials->host,
                    $this->port,
                ),
                previous: $exception,
            );
        }

        $this->client = $client;
        $this->connected = true;
        $this->loopStartedAt = microtime(true);
    }

    /**
     * Проверяет, установлено ли MQTT-соединение.
     *
     * @return bool true, если транспорт подключён и MQTT-клиент инициализирован.
     */
    public function isConnected(): bool
    {
        return $this->connected && $this->client !== null;
    }

    /**
     * Закрывает MQTT-соединение и очищает состояние транспорта.
     *
     * Очистка выполняется даже в том случае, если транспорт уже помечен
     * как отключённый после сетевой ошибки. Это необходимо перед повторным
     * подключением, чтобы старый экземпляр MQTT-клиента не сохранялся.
     */
    public function disconnect(): void
    {
        $client = $this->client;

        if ($client === null) {
            $this->credentials = null;
            $this->connected = false;
            $this->running = false;
            $this->loopStartedAt = null;

            return;
        }

        $this->stop();

        try {
            $client->disconnect();
        } catch (MqttClientException) {
            /*
             * Соединение могло быть уже закрыто принтером
             * или потеряно из-за сетевой ошибки.
             */
        } finally {
            $this->client = null;
            $this->credentials = null;
            $this->connected = false;
            $this->running = false;
            $this->loopStartedAt = null;
        }
    }

    /**
     * Останавливает блокирующий цикл обработки MQTT-сообщений.
     *
     * Метод отправляет MQTT-клиенту сигнал прерывания. Само соединение
     * при этом не закрывается.
     *
     * Если цикл не запущен, метод ничего не делает.
     */
    public function stop(): void
    {
        if (!$this->running || $this->client === null) {
            return;
        }

        $this->client->interrupt();
    }

    /**
     * Создаёт уникальный идентификатор MQTT-клиента.
     *
     * Основной вариант использует криптографически безопасные случайные байты.
     * Если их генерация недоступна, используется uniqid().
     *
     * @return string Идентификатор клиента с префиксом bambu-.
     */
    private function createClientId(): string
    {
        try {
            return sprintf(
                'bambu-%s',
                bin2hex(random_bytes(8)),
            );
        } catch (Throwable) {
            return sprintf(
                'bambu-%s',
                uniqid(),
            );
        }
    }

    /**
     * Формирует MQTT-топик для получения отчётов принтера.
     *
     * @return string Топик вида device/{serialNumber}/report.
     *
     * @throws ConnectionException Если учётные данные принтера не установлены.
     */
    private function reportTopic(): string
    {
        return sprintf(
            'device/%s/report',
            $this->serialNumber(),
        );
    }

    /**
     * Возвращает серийный номер подключаемого принтера.
     *
     * @return string Серийный номер принтера.
     *
     * @throws ConnectionException Если учётные данные ещё не установлены.
     */
    private function serialNumber(): string
    {
        if ($this->credentials === null) {
            throw new ConnectionException(
                'Printer credentials are not initialized.',
            );
        }

        return $this->credentials->serialNumber;
    }

    /**
     * Декодирует входящее MQTT-сообщение и передаёт его обработчикам.
     *
     * Сообщение должно содержать JSON-объект. После декодирования каждый
     * зарегистрированный обработчик получает один и тот же массив данных.
     *
     * @param string $message JSON-сообщение от принтера.
     *
     * @throws SerializationException Если сообщение содержит некорректный JSON
     *                                или декодированное значение не является массивом.
     */
    private function handleMessage(string $message): void
    {
        try {
            $payload = json_decode(
                json: $message,
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new SerializationException(
                message: 'Unable to decode MQTT message.',
                previous: $exception,
            );
        }

        if (!is_array($payload)) {
            throw new SerializationException(
                message: 'MQTT message must contain a JSON object.',
            );
        }

        foreach ($this->messageHandlers as $handler) {
            $handler($payload);
        }
    }

    /**
     * Запускает блокирующий цикл обработки MQTT-сообщений.
     *
     * Метод удерживает текущий процесс и обрабатывает сообщения до вызова
     * stop(), отключения клиента или возникновения ошибки.
     *
     * Если цикл уже запущен, повторный вызов ничего не делает.
     *
     * @throws ConnectionException Если транспорт не подключён или цикл
     *                             завершился с ошибкой.
     */
    public function run(): void
    {
        $client = $this->requireClient();

        if ($this->running) {
            return;
        }

        $this->running = true;

        try {
            $client->loop(
            // allowSleep: true,
            );
        } catch (Throwable $exception) {
            $this->connected = false;

            throw new ConnectionException(
                message: 'MQTT connection loop terminated unexpectedly.',
                previous: $exception,
            );
        } finally {
            $this->running = false;
        }
    }

    /**
     * Возвращает активный MQTT-клиент.
     *
     * Метод используется внутренними операциями, которым требуется
     * установленное соединение.
     *
     * @return MqttClient Подключённый MQTT-клиент.
     *
     * @throws ConnectionException Если транспорт не подключён.
     */
    private function requireClient(): MqttClient
    {
        if (!$this->isConnected() || $this->client === null) {
            throw new ConnectionException(
                'MQTT transport is not connected.',
            );
        }

        return $this->client;
    }

    /**
     * Отправляет команду принтеру через MQTT.
     *
     * Перед отправкой массив преобразуется в JSON и публикуется в топик
     * команд текущего принтера.
     *
     * Возвращаемое значение подтверждает только успешную передачу сообщения
     * MQTT-клиенту. Оно не подтверждает выполнение команды принтером.
     *
     * @param array<string, mixed> $payload Данные команды.
     *
     * @return bool true, если сообщение успешно опубликовано.
     *
     * @throws ConnectionException Если транспорт не подключён или публикация
     *                             завершилась ошибкой.
     * @throws SerializationException Если данные не удалось преобразовать в JSON.
     */
    public function send(array $payload): bool
    {
        $client = $this->requireClient();

        try {
            $message = json_encode(
                value: $payload,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new SerializationException(
                message: 'Unable to encode MQTT payload.',
                previous: $exception,
            );
        }

        try {
            $client->publish(
                topic: $this->commandTopic(),
                message: $message,
                qualityOfService: MqttClient::QOS_AT_MOST_ONCE,
            // retain: false,
            );
        } catch (Throwable $exception) {
            throw new ConnectionException(
                message: 'Unable to publish MQTT message.',
                previous: $exception,
            );
        }

        return true;
    }

    /**
     * Формирует MQTT-топик для отправки команд принтеру.
     *
     * @return string Топик вида device/{serialNumber}/request.
     *
     * @throws ConnectionException Если учётные данные принтера не установлены.
     */
    private function commandTopic(): string
    {
        return sprintf(
            'device/%s/request',
            $this->serialNumber(),
        );
    }

    /**
     * Регистрирует обработчик входящих сообщений от принтера.
     *
     * Обработчик будет вызван после получения и успешного декодирования
     * каждого MQTT-сообщения.
     *
     * Можно зарегистрировать несколько обработчиков. Они будут вызваны
     * в порядке добавления.
     *
     * @param callable(array<string, mixed>): void $handler Обработчик сообщения.
     */
    public function onMessage(callable $handler): void
    {
        $this->messageHandlers[] = $handler;
    }

    /**
     * Выполняет одну итерацию обработки MQTT-сообщений.
     *
     * Метод используется в сценариях, где постоянный блокирующий цикл run()
     * не подходит. Например, при ожидании первичной синхронизации состояния.
     *
     * @param bool $allowSleep Разрешить клиенту приостановить выполнение
     *                         между операциями обработки сети.
     *
     * @throws ConnectionException Если транспорт не подключён или обработка
     *                             сообщений завершилась ошибкой.
     */
    public function tick(bool $allowSleep = true): void
    {
        $client = $this->requireClient();

        try {
            $client->loopOnce(
                loopStartedAt: $this->loopStartedAt,
                allowSleep: $allowSleep,
                sleepMicroseconds: 100_000,
            );
        } catch (Throwable $exception) {
            $this->connected = false;

            throw new ConnectionException(
                message: 'Unable to process MQTT messages.',
                previous: $exception,
            );
        }
    }
}