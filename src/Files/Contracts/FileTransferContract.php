<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Files\Contracts;

use Hopex\BambuLab\Files\DTO\FileEntry;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

/**
 * Определяет транспорт для работы с файлами принтера.
 *
 * Файловый транспорт отделён от основного TransportContract, поскольку
 * передача файлов и обмен MQTT-сообщениями являются разными каналами связи.
 */
interface FileTransferContract
{
    /**
     * Устанавливает соединение с файловым сервером принтера.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     */
    public function connect(PrinterCredentials $credentials): void;

    /**
     * Закрывает соединение с файловым сервером принтера.
     */
    public function disconnect(): void;

    /**
     * Проверяет состояние соединения файлового транспорта.
     *
     * @return bool true, если транспорт подключён.
     */
    public function isConnected(): bool;

    /**
     * Загружает локальный файл на принтер.
     *
     * @param string $localPath  Путь к локальному файлу.
     * @param string $remotePath Путь файла на принтере.
     */
    public function upload(
        string $localPath,
        string $remotePath,
    ): void;

    /**
     * Загружает файл с принтера на локальный диск.
     *
     * @param string $remotePath Путь файла на принтере.
     * @param string $localPath  Путь для сохранения локального файла.
     */
    public function download(
        string $remotePath,
        string $localPath,
    ): void;

    /**
     * Удаляет файл с принтера.
     *
     * @param string $remotePath Путь удаляемого файла.
     */
    public function delete(string $remotePath): void;

    /**
     * Возвращает типизированное содержимое директории.
     *
     * @param string $directory Путь директории на принтере.
     *
     * @return list<FileEntry>
     */
    public function entries(string $directory = DIRECTORY_SEPARATOR): array;

    /**
     * Возвращает только имена файлов и директорий.
     *
     * Метод сохраняется для обратной совместимости. Для получения
     * метаданных следует использовать entries().
     *
     * @param string $directory Путь директории на принтере.
     *
     * @return list<string>
     */
    public function files(string $directory = DIRECTORY_SEPARATOR): array;
}