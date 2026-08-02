<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Files\Exceptions;

use Hopex\BambuLab\Exceptions\BambuException;

/**
 * Возникает при ошибках загрузки, скачивания или удаления файлов.
 */
final class FileTransferException extends BambuException
{
    /**
     * Создаёт исключение для отсутствующего локального файла.
     *
     * @param string $path Путь к файлу.
     *
     * @return self
     */
    public static function localFileNotFound(string $path): self
    {
        return new self(
            sprintf(
                'Local file does not exist: %s',
                $path,
            ),
        );
    }

    /**
     * Создаёт исключение для недоступного локального файла.
     *
     * @param string $path Путь к файлу.
     *
     * @return self
     */
    public static function localFileNotReadable(string $path): self
    {
        return new self(
            sprintf(
                'Local file is not readable: %s',
                $path,
            ),
        );
    }

    /**
     * Создаёт исключение для невозможности открыть локальный файл.
     *
     * @param string $path Путь к файлу.
     *
     * @return self
     */
    public static function unableToOpenLocalFile(string $path): self
    {
        return new self(
            sprintf(
                'Unable to open local file: %s',
                $path,
            ),
        );
    }

    /**
     * Создаёт исключение для ошибки cURL.
     *
     * @param string $operation Выполняемая операция.
     * @param string $message   Сообщение cURL.
     * @param int    $code      Код ошибки cURL.
     *
     * @return self
     */
    public static function curlError(
        string $operation,
        string $message,
        int $code,
    ): self {
        return new self(
            sprintf(
                'File transfer operation "%s" failed: [%d] %s',
                $operation,
                $code,
                $message,
            ),
        );
    }

    /**
     * Создаёт исключение при использовании неподключённого транспорта.
     *
     * @return self
     */
    public static function notConnected(): self
    {
        return new self(
            'File transfer is not connected.',
        );
    }

    /**
     * Создаёт исключение для некорректного удалённого пути.
     *
     * @param string $path Путь на принтере.
     *
     * @return self
     */
    public static function invalidRemotePath(string $path): self
    {
        return new self(
            sprintf(
                'Invalid remote file path: %s',
                $path,
            ),
        );
    }
}