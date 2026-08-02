<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Transport\Contracts;

use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

interface TransportContract
{
    public bool $connected {
        get;
    }

    /**
     * Устанавливает соединение с принтером.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     */
    public function connect(PrinterCredentials $credentials): void;

    /**
     * Закрывает соединение с принтером.
     */
    public function disconnect(): void;

    /**
     * Выполняет одну итерацию обработки входящих MQTT-сообщений.
     *
     * Используется в неблокирующих сценариях, где полный цикл run()
     * не подходит.
     *
     * @param bool $allowSleep Разрешить клиенту приостанавливать выполнение
     *                         между операциями обработки сети.
     */
    public function tick(bool $allowSleep = true): void;

    /**
     * Запускает блокирующий цикл обработки входящих сообщений.
     */
    public function run(): void;

    /**
     * Останавливает цикл обработки входящих сообщений.
     */
    public function stop(): void;

    /**
     * Отправляет сообщение принтеру.
     *
     * Возвращаемое значение означает успешную передачу сообщения
     * транспорту, но не подтверждает выполнение команды принтером.
     *
     * @param array<string, mixed> $payload Данные сообщения.
     *
     * @return bool true, если сообщение успешно отправлено.
     */
    public function send(array $payload): bool;

    /**
     * Регистрирует обработчик входящих сообщений.
     *
     * @param callable(array<string, mixed>): void $handler Обработчик,
     *                                                      вызываемый после получения сообщения от принтера.
     */
    public function onMessage(callable $handler): void;
}