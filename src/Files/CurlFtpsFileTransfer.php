<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Files;

use CurlHandle;
use DateInvalidTimeZoneException;
use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Hopex\BambuLab\Files\Contracts\FileTransferContract;
use Hopex\BambuLab\Files\DTO\FileEntry;
use Hopex\BambuLab\Files\Exceptions\FileTransferException;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Throwable;

/**
 * Выполняет файловые операции через локальный FTPS-сервер принтера.
 *
 * Принтеры Bambu Lab используют implicit FTPS на порту 990. Access code
 * используется как пароль, а стандартным именем пользователя является bblp.
 *
 * Каждая операция создаёт отдельный cURL-запрос. Постоянное FTPS-соединение
 * между вызовами методов не хранится.
 */
final class CurlFtpsFileTransfer implements FileTransferContract
{
    /**
     * Стандартный порт implicit FTPS.
     */
    private const int DEFAULT_PORT = 990;

    /**
     * Стандартное имя пользователя локального FTPS-сервера.
     */
    private const string DEFAULT_USERNAME = 'bblp';

    /**
     * Учётные данные текущего принтера.
     */
    private ?PrinterCredentials $credentials = null;

    /**
     * Создаёт файловый транспорт.
     *
     * @param int    $port                 Порт FTPS-сервера.
     * @param string $username             Имя пользователя FTPS.
     * @param int    $connectionTimeout    Таймаут подключения в секундах.
     * @param int    $operationTimeout     Общий таймаут операции в секундах.
     * @param bool   $verifyTlsCertificate Проверять сертификат принтера.
     */
    public function __construct(
        private readonly int $port = self::DEFAULT_PORT,
        private readonly string $username = self::DEFAULT_USERNAME,
        private readonly int $connectionTimeout = 10,
        private readonly int $operationTimeout = 300,
        private readonly bool $verifyTlsCertificate = false,
        private readonly ?DateTimeZone $timezone = null,
    ) {
    }

    /**
     * Инициализирует транспорт учётными данными принтера.
     *
     * Фактическое FTPS-соединение будет установлено при выполнении
     * конкретной файловой операции.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     */
    public function connect(PrinterCredentials $credentials): void
    {
        $this->credentials = $credentials;
    }

    /**
     * Очищает учётные данные файлового транспорта.
     */
    public function disconnect(): void
    {
        $this->credentials = null;
    }

    /**
     * Проверяет, инициализирован ли транспорт.
     *
     * @return bool true, если установлены учётные данные принтера.
     */
    public function isConnected(): bool
    {
        return $this->credentials !== null;
    }

    /**
     * Загружает локальный файл на принтер.
     *
     * Файл передаётся в бинарном режиме. Удалённый путь нормализуется
     * относительно корневой директории файлового сервера принтера.
     *
     * @param string $localPath  Путь к локальному файлу.
     * @param string $remotePath Путь файла на принтере.
     *
     * @throws FileTransferException Если файл отсутствует, недоступен
     *                               или загрузка завершилась ошибкой.
     */
    public function upload(
        string $localPath,
        string $remotePath,
    ): void {
        if (!is_file($localPath)) {
            throw FileTransferException::localFileNotFound($localPath);
        }

        if (!is_readable($localPath)) {
            throw FileTransferException::localFileNotReadable($localPath);
        }

        $stream = fopen($localPath, 'rb');

        if ($stream === false) {
            throw FileTransferException::unableToOpenLocalFile($localPath);
        }

        $size = filesize($localPath);

        try {
            $curl = $this->createCurl(
                $this->fileUrl($remotePath),
            );

            curl_setopt_array($curl, [
                CURLOPT_UPLOAD       => true,
                CURLOPT_INFILE       => $stream,
                CURLOPT_INFILESIZE   => $size === false ? -1 : $size,
                CURLOPT_TRANSFERTEXT => false,
            ]);

            $this->execute(
                curl: $curl,
                operation: 'upload',
            );
        } finally {
            fclose($stream);
        }
    }

    /**
     * Создаёт базовый cURL-клиент для FTPS-операции.
     *
     * @param string $url Полный FTPS URL.
     *
     * @return CurlHandle Настроенный cURL-клиент.
     *
     * @throws FileTransferException Если транспорт не инициализирован.
     */
    private function createCurl(string $url): CurlHandle
    {
        $credentials = $this->requireCredentials();

        $curl = curl_init();

        curl_setopt_array($curl, [
            CURLOPT_URL            => $url,
            CURLOPT_PORT           => $this->port,
            CURLOPT_USERPWD        => sprintf(
                '%s:%s',
                $this->username,
                $credentials->accessCode,
            ),
            CURLOPT_USE_SSL        => CURLUSESSL_ALL,
            CURLOPT_FTPSSLAUTH     => CURLFTPAUTH_TLS,
            CURLOPT_SSL_VERIFYPEER => $this->verifyTlsCertificate,
            CURLOPT_SSL_VERIFYHOST => $this->verifyTlsCertificate ? 2 : 0,
            CURLOPT_CONNECTTIMEOUT => $this->connectionTimeout,
            CURLOPT_TIMEOUT        => $this->operationTimeout,
            CURLOPT_FTP_USE_EPSV   => true,
            CURLOPT_FAILONERROR    => true,
            CURLOPT_NOSIGNAL       => true,
        ]);

        return $curl;
    }

    /**
     * Возвращает учётные данные текущего принтера.
     *
     * @return PrinterCredentials Учётные данные принтера.
     *
     * @throws FileTransferException Если connect() ещё не был вызван.
     */
    private function requireCredentials(): PrinterCredentials
    {
        if ($this->credentials === null) {
            throw FileTransferException::notConnected();
        }

        return $this->credentials;
    }

    /**
     * Формирует URL удалённого файла.
     *
     * @param string $remotePath Путь файла на принтере.
     *
     * @return string Полный FTPS URL.
     */
    private function fileUrl(string $remotePath): string
    {
        return $this->baseUrl()
            . '/'
            . $this->encodePath(
                $this->normalizeRemotePath($remotePath),
            );
    }

    /**
     * Формирует базовый FTPS URL принтера.
     *
     * @return string Базовый URL.
     */
    private function baseUrl(): string
    {
        return sprintf(
            'ftps://%s:%d',
            $this->requireCredentials()->host,
            $this->port,
        );
    }

    /**
     * Кодирует отдельные сегменты удалённого пути.
     *
     * Разделители директорий сохраняются.
     *
     * @param string $path Удалённый путь.
     *
     * @return string Закодированный путь.
     */
    private function encodePath(string $path): string
    {
        return implode(
            '/',
            array_map(
                rawurlencode(...),
                explode('/', $path),
            ),
        );
    }

    /**
     * Нормализует удалённый путь.
     *
     * Запрещает пустой путь, переход к родительской директории
     * и управляющие символы.
     *
     * @param string $path Исходный путь.
     *
     * @return string Нормализованный путь.
     *
     * @throws FileTransferException Если путь некорректен.
     */
    private function normalizeRemotePath(string $path): string
    {
        $path = trim(
            str_replace('\\', DIRECTORY_SEPARATOR, $path),
            DIRECTORY_SEPARATOR,
        );

        if (
            $path === ''
            || str_contains($path, '..')
            || preg_match('/[\x00-\x1F\x7F]/', $path) === 1
        ) {
            throw FileTransferException::invalidRemotePath($path);
        }

        return $path;
    }

    /**
     * Выполняет cURL-операцию и обрабатывает ошибку.
     *
     * @param CurlHandle $curl         Настроенный cURL-клиент.
     * @param string     $operation    Название выполняемой операции.
     * @param bool       $returnResult Вернуть результат выполнения.
     *
     * @return string|bool|null Результат cURL либо null.
     *
     * @throws FileTransferException Если операция завершилась ошибкой.
     */
    private function execute(
        CurlHandle $curl,
        string $operation,
        bool $returnResult = false,
    ): string | bool | null {
        try {
            $result = curl_exec($curl);

            if ($result === false) {
                throw FileTransferException::curlError(
                    operation: $operation,
                    message: curl_error($curl),
                    code: curl_errno($curl),
                );
            }

            return $returnResult ? $result : null;
        } finally {
            curl_close($curl);
        }
    }

    /**
     * Загружает файл с принтера на локальный диск.
     *
     * Если локальный файл уже существует, он будет перезаписан.
     *
     * @param string $remotePath Путь файла на принтере.
     * @param string $localPath  Путь для сохранения файла.
     *
     * @throws FileTransferException|Throwable Если локальный файл невозможно открыть
     *                               или загрузка завершилась ошибкой.
     */
    public function download(
        string $remotePath,
        string $localPath,
    ): void {
        $directory = dirname($localPath);

        if (
            $directory !== '.'
            && !is_dir($directory)
            && !mkdir($directory, 0777, true)
            && !is_dir($directory)
        ) {
            throw FileTransferException::unableToOpenLocalFile($localPath);
        }

        $stream = fopen($localPath, 'wb');

        if ($stream === false) {
            throw FileTransferException::unableToOpenLocalFile($localPath);
        }

        try {
            $curl = $this->createCurl(
                $this->fileUrl($remotePath),
            );

            curl_setopt($curl, CURLOPT_FILE, $stream);

            $this->execute(
                curl: $curl,
                operation: 'download',
            );
        } catch (Throwable $exception) {
            if (is_file($localPath)) {
                @unlink($localPath);
            }

            throw $exception;
        } finally {
            fclose($stream);
        }
    }

    /**
     * Удаляет файл с принтера.
     *
     * Для удаления используется FTPS-команда DELE.
     *
     * @param string $remotePath Путь удаляемого файла.
     *
     * @throws FileTransferException Если удаление завершилось ошибкой.
     */
    public function delete(string $remotePath): void
    {
        $remotePath = $this->normalizeRemotePath($remotePath);

        $curl = $this->createCurl(
            $this->directoryUrl('/'),
        );

        curl_setopt_array($curl, [
            CURLOPT_QUOTE  => [
                sprintf('DELE %s', $remotePath),
            ],
            CURLOPT_NOBODY => true,
        ]);

        $this->execute(
            curl: $curl,
            operation: 'delete',
        );
    }

    /**
     * Формирует URL удалённой директории.
     *
     * @param string $directory Путь директории.
     *
     * @return string Полный FTPS URL с завершающим слешем.
     */
    private function directoryUrl(string $directory): string
    {
        $directory = trim(
            str_replace('\\', DIRECTORY_SEPARATOR, $directory),
            DIRECTORY_SEPARATOR,
        );

        if ($directory === '') {
            return $this->baseUrl() . '/';
        }

        return $this->baseUrl()
            . '/'
            . $this->encodePath($directory)
            . '/';
    }

    /**
     * Возвращает только имена файлов и директорий.
     *
     * Метод сохраняется для обратной совместимости.
     *
     * @param string $directory Путь директории.
     *
     * @return list<string>
     */
    public function files(string $directory = '/'): array
    {
        return array_map(
            static fn(FileEntry $entry): string => $entry->name,
            $this->entries($directory),
        );
    }

    /**
     * Возвращает типизированное содержимое директории.
     *
     * Сервер принтера возвращает список в Unix-подобном формате:
     *
     * drw-rw-rw- 1 root root 0 Jul 30 17:46 cache
     * -rw-rw-rw- 1 root root 32408 Aug 01 05:21 model.3mf
     *
     * Строки, формат которых не удалось распознать, исключаются.
     *
     * @param string $directory Путь директории.
     *
     * @return list<FileEntry>
     *
     * @throws FileTransferException Если получение списка завершилось ошибкой.
     */
    public function entries(string $directory = '/'): array
    {
        $curl = $this->createCurl(
            $this->directoryUrl($directory),
        );

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => 'LIST',
        ]);

        $result = $this->execute(
            curl: $curl,
            operation: 'list',
            returnResult: true,
        );

        if (!is_string($result) || trim($result) === '') {
            return [];
        }

        $lines = preg_split('/\R/', trim($result));

        if ($lines === false) {
            return [];
        }

        $entries = [];

        foreach ($lines as $line) {
            $entry = $this->parseListEntry(
                line: trim($line),
                directory: $directory,
            );

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * Преобразует одну строку Unix LIST в типизированный объект.
     *
     * @param string $line      Исходная строка FTPS.
     * @param string $directory Родительская директория.
     *
     * @return FileEntry|null
     */
    private function parseListEntry(
        string $line,
        string $directory,
    ): ?FileEntry {
        if ($line === '') {
            return null;
        }

        $matched = preg_match(
            '/^(?<type>[bcdlps-])'
            . '(?<permissions>[rwxStTs-]{9})\s+'
            . '(?<links>\d+)\s+'
            . '(?<owner>\S+)\s+'
            . '(?<group>\S+)\s+'
            . '(?<size>\d+)\s+'
            . '(?<month>[A-Za-z]{3})\s+'
            . '(?<day>\d{1,2})\s+'
            . '(?<timeOrYear>\d{1,2}:\d{2}|\d{4})\s+'
            . '(?<name>.+)$/',
            $line,
            $matches,
        );

        if ($matched !== 1) {
            return null;
        }

        $name = trim($matches['name']);

        if ($name === '' || $name === '.' || $name === '..') {
            return null;
        }

        /*
         * Для символических ссылок LIST может вернуть:
         * name -> target
         */
        if ($matches['type'] === 'l' && str_contains($name, ' -> ')) {
            $name = explode(' -> ', $name, 2)[0];
        }

        try {
            return new FileEntry(
                name: $name,
                path: $this->joinRemotePath(
                    directory: $directory,
                    name: $name,
                ),
                directory: $matches['type'] === 'd',
                size: $matches['type'] === 'd'
                    ? null
                    : (int)$matches['size'],
                modifiedAt: $this->parseModifiedAt(
                    month: $matches['month'],
                    day: $matches['day'],
                    timeOrYear: $matches['timeOrYear'],
                ),
                permissions: $matches['type'] . $matches['permissions'],
                owner: $matches['owner'],
                group: $matches['group'],
                raw: $line,
            );
        } catch (DateInvalidTimeZoneException | DateMalformedStringException $e) {
            throw new FileTransferException(
                message: $e->getMessage(),
                previous: $e,
            );
        }
    }

    /**
     * Объединяет путь директории и имя элемента.
     *
     * @param string $directory Родительская директория.
     * @param string $name      Имя файла или директории.
     *
     * @return string
     */
    private function joinRemotePath(
        string $directory,
        string $name,
    ): string {
        $directory = trim(
            str_replace('\\', '/', $directory),
            '/',
        );

        if ($directory === '') {
            return $name;
        }

        return $directory . '/' . $name;
    }

    /**
     * Преобразует дату из Unix LIST в DateTimeImmutable.
     *
     * Для недавних файлов сервер передаёт время вместо года. В таком случае
     * используется текущий год. Если получившаяся дата находится в будущем,
     * используется предыдущий год.
     *
     * @param string $month      Сокращённое название месяца.
     * @param string $day        День месяца.
     * @param string $timeOrYear Время либо год.
     *
     * @return DateTimeImmutable|null
     *
     * @throws DateMalformedStringException
     * @throws DateInvalidTimeZoneException
     */
    private function parseModifiedAt(
        string $month,
        string $day,
        string $timeOrYear,
    ): ?DateTimeImmutable {
        $timezone = $this->timezone
            ?? new DateTimeZone(date_default_timezone_get());

        if (str_contains($timeOrYear, ':')) {
            $now = new DateTimeImmutable(
                datetime: 'now',
                timezone: $timezone,
            );

            $date = DateTimeImmutable::createFromFormat(
                format: '!M j Y H:i',
                datetime: sprintf(
                    '%s %s %d %s',
                    $month,
                    $day,
                    (int)$now->format('Y'),
                    $timeOrYear,
                ),
                timezone: $timezone,
            );

            if ($date === false) {
                return null;
            }

            /*
             * FTP LIST не передаёт год для недавних файлов.
             * Например, в январе дата "Dec 30 15:00" относится
             * к предыдущему году.
             */
            if ($date > $now->modify('+1 day')) {
                $date = $date->modify('-1 year');
            }

            return $date;
        }

        $date = DateTimeImmutable::createFromFormat(
            format: '!M j Y',
            datetime: sprintf(
                '%s %s %s',
                $month,
                $day,
                $timeOrYear,
            ),
            timezone: $timezone,
        );

        return $date !== false
            ? $date
            : null;
    }
}