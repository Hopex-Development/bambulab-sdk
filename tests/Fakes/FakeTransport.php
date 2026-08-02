<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Fakes;

use Closure;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Transport\Contracts\TransportContract;
use Throwable;

/**
 * Тестовая реализация транспорта.
 *
 * Не выполняет сетевых операций и используется для unit-тестирования
 * API-классов, клиента, обработки входящих сообщений и реакции SDK
 * на успешную или неуспешную отправку команды.
 */
final class FakeTransport implements TransportContract
{
    /**
     * Все сообщения, переданные транспорту через send().
     *
     * @var list<array<string, mixed>>
     */
    public array $sentMessages = [];

    /**
     * Результат следующего вызова send().
     *
     * Значение сохраняется между вызовами до явного изменения.
     * По умолчанию транспорт считает отправку успешной.
     */
    public bool $nextSendResult = true;

    /**
     * Зарегистрированные обработчики входящих сообщений.
     *
     * @var list<callable(array<string, mixed>): void>
     */
    private array $handlers = [];

    /**
     * Учётные данные последнего подключения.
     */
    private ?PrinterCredentials $credentials = null;

    /**
     * Признак установленного соединения.
     */
    public bool $connected = false;

    /**
     * Признак запуска блокирующего цикла.
     */
    private bool $running = false {
        get {
            return $this->running;
        }
    }

    /**
     * Количество вызовов tick().
     */
    private int $tickCount = 0;

    /**
     * Исключение следующего вызова connect().
     */
    public ?Throwable $connectException = null;

    /**
     * Исключение следующего вызова tick().
     */
    public ?Throwable $tickException = null;

    /**
     * Исключение следующего вызова run().
     */
    public ?Throwable $runException = null;

    /**
     * Количество вызовов connect().
     */
    private int $connectCount = 0;

    /**
     * Количество вызовов disconnect().
     */
    private int $disconnectCount = 0;

    /**
     * Обработчик следующего вызова tick().
     *
     * Используется для имитации входящего сообщения во время ожидания.
     *
     * @var Closure(self): void|null
     */
    public ?Closure $tickCallback = null;

    /**
     * Устанавливает тестовое соединение.
     *
     * Метод не выполняет сетевых операций. Он сохраняет учётные данные
     * и переводит транспорт в состояние подключённого.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     *
     * @throws Throwable
     */
    public function connect(PrinterCredentials $credentials): void
    {
        $this->connectCount++;

        if ($this->connectException !== null) {
            $exception = $this->connectException;
            $this->connectException = null;

            throw $exception;
        }

        $this->credentials = $credentials;
        $this->connected = true;
    }

    /**
     * Закрывает тестовое соединение.
     *
     * Метод очищает состояние подключения и останавливает цикл.
     */
    public function disconnect(): void
    {
        $this->disconnectCount++;
        $this->connected = false;
        $this->running = false;
    }

    /**
     * Выполняет одну тестовую итерацию обработки сообщений.
     *
     * Сетевые операции не выполняются. Метод только увеличивает
     * внутренний счётчик вызовов.
     *
     * @param bool $allowSleep Параметр сохраняется для соответствия
     *                         транспортному контракту.
     *
     * @throws Throwable
     */
    public function tick(bool $allowSleep = true): void
    {
        $this->tickCount++;

        if ($this->tickException !== null) {
            $exception = $this->tickException;
            $this->tickException = null;

            throw $exception;
        }

        if ($this->tickCallback !== null) {
            $callback = $this->tickCallback;
            $this->tickCallback = null;

            $callback($this);
        }
    }

    /**
     * Запускает тестовый блокирующий цикл.
     *
     * Фактический цикл не создаётся, чтобы unit-тест не блокировался.
     * Метод только отмечает транспорт как запущенный.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        if ($this->runException !== null) {
            $exception = $this->runException;
            $this->runException = null;

            throw $exception;
        }

        $this->running = true;
    }

    /**
     * Возвращает количество вызовов connect().
     *
     * @return int
     */
    public function connectCount(): int
    {
        return $this->connectCount;
    }

    /**
     * Возвращает количество вызовов disconnect().
     *
     * @return int
     */
    public function disconnectCount(): int
    {
        return $this->disconnectCount;
    }

    /**
     * Останавливает тестовый цикл обработки сообщений.
     */
    public function stop(): void
    {
        $this->running = false;
    }

    /**
     * Сохраняет сообщение, которое SDK попытался отправить принтеру.
     *
     * Метод всегда записывает payload в sentMessages, даже если
     * nextSendResult равен false. Это позволяет проверить не только
     * результат отправки, но и точное содержимое сформированной команды.
     *
     * @param array<string, mixed> $payload Данные сообщения.
     *
     * @return bool Значение nextSendResult.
     */
    public function send(array $payload): bool
    {
        $this->sentMessages[] = $payload;

        return $this->nextSendResult;
    }

    /**
     * Регистрирует обработчик входящих сообщений.
     *
     * Обработчик будет вызван при ручном вызове receive().
     *
     * @param callable(array<string, mixed>): void $handler Обработчик сообщения.
     */
    public function onMessage(callable $handler): void
    {
        $this->handlers[] = $handler;
    }

    /**
     * Имитирует получение сообщения от принтера.
     *
     * Переданный payload последовательно отправляется всем обработчикам,
     * зарегистрированным через onMessage().
     *
     * @param array<string, mixed> $payload Входящее сообщение принтера.
     */
    public function receive(array $payload): void
    {
        foreach ($this->handlers as $handler) {
            $handler($payload);
        }
    }

    /**
     * Возвращает последнее отправленное сообщение.
     *
     * @return array<string, mixed>|null Последний payload или null,
     *                                   если отправок ещё не было.
     */
    public function lastMessage(): ?array
    {
        if ($this->sentMessages === []) {
            return null;
        }

        return $this->sentMessages[
        array_key_last($this->sentMessages)
        ];
    }

    /**
     * Возвращает учётные данные последнего подключения.
     *
     * @return PrinterCredentials|null
     */
    public function credentials(): ?PrinterCredentials
    {
        return $this->credentials;
    }

    /**
     * Возвращает количество вызовов tick().
     *
     * @return int
     */
    public function tickCount(): int
    {
        return $this->tickCount;
    }

    /**
     * Возвращает количество зарегистрированных обработчиков сообщений.
     *
     * @return int
     */
    public function handlersCount(): int
    {
        return count($this->handlers);
    }

    /**
     * Очищает историю отправленных сообщений.
     *
     * Метод не меняет состояние подключения, зарегистрированные
     * обработчики и значение nextSendResult.
     */
    public function clearSentMessages(): void
    {
        $this->sentMessages = [];
    }

    /**
     * Полностью сбрасывает состояние тестового транспорта.
     *
     * После вызова транспорт становится отключённым, история сообщений
     * и обработчики очищаются, счётчик tick() обнуляется, а результат
     * send() возвращается к значению true.
     */
    public function reset(): void
    {
        $this->sentMessages = [];
        $this->handlers = [];
        $this->credentials = null;
        $this->connected = false;
        $this->running = false;
        $this->tickCount = 0;
        $this->connectCount = 0;
        $this->disconnectCount = 0;
        $this->nextSendResult = true;
        $this->connectException = null;
        $this->tickException = null;
        $this->runException = null;
        $this->tickCallback = null;
    }

    /**
     * Проверяет, был ли запущен тестовый транспортный цикл.
     *
     * @return bool true, если run() был вызван и цикл
     *              не был остановлен через stop() или disconnect().
     */
    public function isRunning(): bool
    {
        return $this->running;
    }

    /**
     * Проверяет состояние тестового соединения.
     *
     * @return bool true, если транспорт подключён.
     */
    public function isConnected(): bool
    {
        return $this->connected;
    }
}