<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Camera\Exceptions;

use Hopex\BambuLab\Exceptions\BambuException;

/**
 * Возникает при ошибках подключения к камере, авторизации
 * или чтения изображения.
 */
final class CameraException extends BambuException
{
    /**
     * Создаёт исключение при невозможности подключиться к камере.
     *
     * @param string $host   Адрес принтера.
     * @param int    $port   Порт камеры.
     * @param string $reason Причина ошибки.
     *
     * @return self
     */
    public static function connectionFailed(
        string $host,
        int $port,
        string $reason,
    ): self {
        return new self(
            sprintf(
                'Unable to connect to camera at %s:%d: %s',
                $host,
                $port,
                $reason,
            ),
        );
    }

    /**
     * Создаёт исключение при невозможности отправить пакет авторизации.
     *
     * @return self
     */
    public static function authenticationFailed(): self
    {
        return new self(
            'Unable to send camera authentication packet.',
        );
    }

    /**
     * Создаёт исключение при преждевременном закрытии соединения.
     *
     * @param int $expected Ожидаемое количество байтов.
     * @param int $received Полученное количество байтов.
     *
     * @return self
     */
    public static function unexpectedEndOfStream(
        int $expected,
        int $received,
    ): self {
        return new self(
            sprintf(
                'Camera stream ended unexpectedly: expected %d bytes, received %d.',
                $expected,
                $received,
            ),
        );
    }

    /**
     * Создаёт исключение для некорректного заголовка кадра.
     *
     * @return self
     */
    public static function invalidFrameHeader(): self
    {
        return new self(
            'Camera returned an invalid frame header.',
        );
    }

    /**
     * Создаёт исключение для некорректного JPEG-изображения.
     *
     * @return self
     */
    public static function invalidJpeg(): self
    {
        return new self(
            'Camera returned an invalid JPEG frame.',
        );
    }

    /**
     * Создаёт исключение при невозможности сохранить снимок.
     *
     * @param string $path Путь сохранения.
     *
     * @return self
     */
    public static function unableToSave(string $path): self
    {
        return new self(
            sprintf(
                'Unable to save camera snapshot: %s',
                $path,
            ),
        );
    }
}