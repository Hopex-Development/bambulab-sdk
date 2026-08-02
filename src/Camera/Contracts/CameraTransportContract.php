<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Camera\Contracts;

use Hopex\BambuLab\Camera\CameraFrame;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

/**
 * Определяет транспорт для получения кадров камеры принтера.
 *
 * Камера использует отдельное соединение и не связана с MQTT-транспортом.
 */
interface CameraTransportContract
{
    /**
     * Получает один кадр камеры.
     *
     * @param PrinterCredentials $credentials Учётные данные принтера.
     *
     * @return CameraFrame Полученный JPEG-кадр.
     */
    public function snapshot(
        PrinterCredentials $credentials,
    ): CameraFrame;
}