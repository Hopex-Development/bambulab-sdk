<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Camera;

use Closure;
use Hopex\BambuLab\Camera\Contracts\CameraTransportContract;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Printer\Exceptions\UnsupportedCapabilityException;

/**
 * Предоставляет API получения изображений с камеры принтера.
 *
 * Первая версия API поддерживает получение одного JPEG-кадра.
 * Постоянный видеопоток будет добавлен отдельно.
 */
final readonly class CameraApi
{
    /**
     * Создаёт API камеры.
     *
     * @param PrinterCredentials      $credentials       Учётные данные принтера.
     * @param CameraTransportContract $transport         Транспорт камеры.
     * @param Closure(): ?bool        $availableResolver Проверка наличия камеры.
     */
    public function __construct(
        private PrinterCredentials $credentials,
        private CameraTransportContract $transport,
        private Closure $availableResolver,
    ) {
    }

    /**
     * Получает один JPEG-кадр камеры.
     *
     * @return CameraFrame
     *
     * @throws UnsupportedCapabilityException Если камера отсутствует.
     */
    public function snapshot(): CameraFrame
    {
        if (($this->availableResolver)() === false) {
            throw UnsupportedCapabilityException::camera();
        }

        return $this->transport->snapshot(
            $this->credentials,
        );
    }
}