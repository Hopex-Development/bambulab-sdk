<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Camera;

use Hopex\BambuLab\Camera\Contracts\CameraTransportContract;
use Hopex\BambuLab\Camera\Exceptions\CameraException;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

/**
 * Получает JPEG-кадры через локальный TLS-сервер камеры P1/A1.
 *
 * Протокол использует:
 *
 * - TLS-соединение на порту 6000;
 * - 80-байтовый пакет авторизации;
 * - 16-байтовый заголовок для каждого JPEG-кадра;
 * - little-endian порядок байтов.
 */
final readonly class TcpCameraTransport implements CameraTransportContract
{
    /**
     * Стандартный порт камеры P1/A1.
     */
    private const int DEFAULT_PORT = 6000;

    /**
     * Стандартное имя пользователя камеры.
     */
    private const string DEFAULT_USERNAME = 'bblp';

    /**
     * Размер пакета авторизации.
     */
    private const int AUTH_PACKET_SIZE = 80;

    /**
     * Размер заголовка кадра.
     */
    private const int FRAME_HEADER_SIZE = 16;

    /**
     * Максимально допустимый размер JPEG-кадра.
     *
     * Ограничение защищает от повреждённого заголовка, который мог бы
     * заставить клиент попытаться прочитать чрезмерно большой объём данных.
     */
    private const int MAX_FRAME_SIZE = 20_000_000;

    /**
     * Создаёт TCP-транспорт камеры.
     *
     * @param int    $port                 Порт камеры.
     * @param string $username             Имя пользователя камеры.
     * @param int    $connectionTimeout    Таймаут подключения в секундах.
     * @param int    $readTimeout          Таймаут чтения кадра в секундах.
     * @param bool   $verifyTlsCertificate Проверять сертификат принтера.
     */
    public function __construct(
        private int $port = self::DEFAULT_PORT,
        private string $username = self::DEFAULT_USERNAME,
        private int $connectionTimeout = 10,
        private int $readTimeout = 10,
        private bool $verifyTlsCertificate = false,
    ) {
    }

    /**
     * Подключается к камере и получает первый полный JPEG-кадр.
     *
     * Соединение создаётся только на время получения одного изображения
     * и закрывается после завершения операции.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     *
     * @return CameraFrame Полученный кадр.
     *
     * @throws CameraException Если подключение, авторизация или чтение
     *                         кадра завершились ошибкой.
     */
    public function snapshot(
        PrinterCredentials $credentials,
    ): CameraFrame {
        $socket = $this->connect($credentials);

        try {
            $this->authenticate(
                socket: $socket,
                accessCode: $credentials->accessCode,
            );

            return $this->readFrame($socket);
        } finally {
            fclose($socket);
        }
    }

    /**
     * Устанавливает TLS-соединение с камерой.
     *
     * Принтер использует локальный сертификат, поэтому проверка TLS
     * по умолчанию отключена.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     *
     * @return resource Активное TLS-соединение.
     *
     * @throws CameraException Если подключение не удалось.
     */
    private function connect(
        PrinterCredentials $credentials,
    ) {
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => $this->verifyTlsCertificate,
                'verify_peer_name'  => $this->verifyTlsCertificate,
                'allow_self_signed' => !$this->verifyTlsCertificate,
                'SNI_enabled'       => true,
                'peer_name'         => $credentials->host,
            ],
        ]);

        $errorCode = 0;
        $errorMessage = '';

        $socket = @stream_socket_client(
            address: sprintf(
                'tls://%s:%d',
                $credentials->host,
                $this->port,
            ),
            error_code: $errorCode,
            error_message: $errorMessage,
            timeout: $this->connectionTimeout,
            flags: STREAM_CLIENT_CONNECT,
            context: $context,
        );

        if ($socket === false) {
            throw CameraException::connectionFailed(
                host: $credentials->host,
                port: $this->port,
                reason: $errorMessage !== ''
                    ? $errorMessage
                    : sprintf('socket error %d', $errorCode),
            );
        }

        stream_set_timeout(
            stream: $socket,
            seconds: $this->readTimeout,
        );

        return $socket;
    }

    /**
     * Отправляет пакет авторизации камеры.
     *
     * Структура пакета:
     *
     * - payload size: 0x40;
     * - type: 0x3000;
     * - flags: 0;
     * - reserved: 0;
     * - username: 32 байта;
     * - password: 32 байта.
     *
     * @param resource $socket     Активное TLS-соединение.
     * @param string   $accessCode LAN access code принтера.
     *
     * @throws CameraException Если пакет не удалось отправить полностью.
     */
    private function authenticate(
        $socket,
        string $accessCode,
    ): void {
        $packet = pack(
            'V4',
            0x40,
            0x3000,
            0,
            0,
        );

        $packet .= $this->fixedString(
            value: $this->username,
            length: 32,
        );

        $packet .= $this->fixedString(
            value: $accessCode,
            length: 32,
        );

        if (strlen($packet) !== self::AUTH_PACKET_SIZE) {
            throw CameraException::authenticationFailed();
        }

        $written = $this->writeAll(
            socket: $socket,
            data: $packet,
        );

        if ($written !== self::AUTH_PACKET_SIZE) {
            throw CameraException::authenticationFailed();
        }
    }

    /**
     * Формирует строковое поле фиксированной длины.
     *
     * Значение обрезается до допустимой длины и дополняется
     * нулевыми байтами справа.
     *
     * @param string $value  Исходное значение.
     * @param int    $length Требуемая длина поля.
     *
     * @return string
     */
    private function fixedString(
        string $value,
        int $length,
    ): string {
        return str_pad(
            string: substr($value, 0, $length),
            length: $length,
            pad_string: "\0",
            pad_type: STR_PAD_RIGHT,
        );
    }

    /**
     * Полностью записывает данные в поток.
     *
     * fwrite() может записать только часть буфера, поэтому операция
     * повторяется до завершения или ошибки.
     *
     * @param resource $socket Активное соединение.
     * @param string   $data   Отправляемые данные.
     *
     * @return int Количество записанных байтов.
     */
    private function writeAll(
        $socket,
        string $data,
    ): int {
        $writtenTotal = 0;
        $length = strlen($data);

        while ($writtenTotal < $length) {
            $written = fwrite(
                stream: $socket,
                data: substr($data, $writtenTotal),
            );

            if ($written === false || $written === 0) {
                break;
            }

            $writtenTotal += $written;
        }

        return $writtenTotal;
    }

    /**
     * Читает заголовок и содержимое одного JPEG-кадра.
     *
     * Заголовок содержит четыре 32-битных little-endian значения:
     *
     * - размер изображения;
     * - номер трека;
     * - флаги;
     * - зарезервированное значение.
     *
     * @param resource $socket Активное TLS-соединение.
     *
     * @return CameraFrame
     *
     * @throws CameraException Если заголовок или JPEG некорректны.
     */
    private function readFrame($socket): CameraFrame
    {
        $header = $this->readExact(
            socket: $socket,
            length: self::FRAME_HEADER_SIZE,
        );

        $values = unpack(
            'VpayloadSize/Vtrack/Vflags/Vreserved',
            $header,
        );

        if (
            !is_array($values)
            || !isset($values['payloadSize'])
        ) {
            throw CameraException::invalidFrameHeader();
        }

        $payloadSize = $values['payloadSize'];

        if (
            !is_int($payloadSize)
            || $payloadSize <= 0
            || $payloadSize > self::MAX_FRAME_SIZE
        ) {
            throw CameraException::invalidFrameHeader();
        }

        $contents = $this->readExact(
            socket: $socket,
            length: $payloadSize,
        );

        if (!$this->isJpeg($contents)) {
            throw CameraException::invalidJpeg();
        }

        return new CameraFrame(
            contents: $contents,
            size: $payloadSize,
            capturedAt: microtime(true),
        );
    }

    /**
     * Читает из потока точное количество байтов.
     *
     * TCP и TLS могут возвращать данные частями, поэтому чтение
     * выполняется в цикле до получения полного блока.
     *
     * @param resource $socket Активное соединение.
     * @param int      $length Требуемое количество байтов.
     *
     * @return string Полученные данные.
     *
     * @throws CameraException Если соединение закрылось раньше времени.
     */
    private function readExact(
        $socket,
        int $length,
    ): string {
        $buffer = '';

        while (strlen($buffer) < $length) {
            $chunk = fread(
                stream: $socket,
                length: $length - strlen($buffer),
            );

            if ($chunk === false || $chunk === '') {
                $metadata = stream_get_meta_data($socket);

                if (($metadata['timed_out'] ?? false) === true) {
                    throw CameraException::connectionFailed(
                        host: 'camera',
                        port: $this->port,
                        reason: 'read timeout',
                    );
                }

                throw CameraException::unexpectedEndOfStream(
                    expected: $length,
                    received: strlen($buffer),
                );
            }

            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * Проверяет сигнатуру JPEG-изображения.
     *
     * Корректный JPEG начинается байтами FF D8 и заканчивается FF D9.
     *
     * @param string $contents Бинарное содержимое изображения.
     *
     * @return bool
     */
    private function isJpeg(string $contents): bool
    {
        return strlen($contents) >= 4
            && str_starts_with($contents, "\xFF\xD8")
            && str_ends_with($contents, "\xFF\xD9");
    }
}