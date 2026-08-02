<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Camera;

use Hopex\BambuLab\Camera\CameraApi;
use Hopex\BambuLab\Camera\CameraFrame;
use Hopex\BambuLab\Camera\Contracts\CameraTransportContract;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use Hopex\BambuLab\Printer\Exceptions\UnsupportedCapabilityException;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет API камеры принтера.
 */
final class CameraApiTest extends TestCase
{
    /**
     * Проверяет получение JPEG-кадра.
     */
    public function testItReturnsSnapshot(): void
    {
        $frame = $this->frame();
        $credentials = $this->credentials();

        $transport = new FakeCameraTransport(
            frame: $frame,
        );

        $api = new CameraApi(
            credentials: $credentials,
            transport: $transport,
            availableResolver: static fn(): ?bool => true,
        );

        self::assertSame(
            $frame,
            $api->snapshot(),
        );

        self::assertSame(
            1,
            $transport->snapshotRequests,
        );

        self::assertSame(
            $credentials,
            $transport->lastCredentials,
        );
    }

    /**
     * Проверяет исключение при отсутствии камеры.
     */
    public function testItRejectsSnapshotWhenCameraIsUnavailable(): void
    {
        $transport = new FakeCameraTransport(
            frame: $this->frame(),
        );

        $api = $this->createApi(
            transport: $transport,
            available: false,
        );

        $this->expectException(
            UnsupportedCapabilityException::class,
        );

        $api->snapshot();
    }

    /**
     * Проверяет, что транспорт не вызывается,
     * если камера отсутствует.
     */
    public function testItDoesNotCallTransportWhenCameraIsUnavailable(): void
    {
        $transport = new FakeCameraTransport(
            frame: $this->frame(),
        );

        $api = $this->createApi(
            transport: $transport,
            available: false,
        );

        try {
            $api->snapshot();

            self::fail();
        } catch (UnsupportedCapabilityException) {
        }

        self::assertSame(
            0,
            $transport->snapshotRequests,
        );
    }

    /**
     * Проверяет, что неизвестная доступность камеры
     * не запрещает получение кадра.
     */
    public function testItAllowsSnapshotWhenAvailabilityIsUnknown(): void
    {
        $transport = new FakeCameraTransport(
            frame: $this->frame(),
        );

        $api = new CameraApi(
            credentials: $this->credentials(),
            transport: $transport,
            availableResolver: static fn(): ?bool => null,
        );

        self::assertSame(
            $transport->frame,
            $api->snapshot(),
        );

        self::assertSame(
            1,
            $transport->snapshotRequests,
        );
    }

    /**
     * Создаёт тестовый CameraApi.
     */
    private function createApi(
        FakeCameraTransport $transport,
        ?bool $available = true,
    ): CameraApi {
        return new CameraApi(
            credentials: $this->credentials(),
            transport: $transport,
            availableResolver: static fn(): ?bool => $available,
        );
    }

    /**
     * Создаёт тестовые учётные данные.
     */
    private function credentials(): PrinterCredentials
    {
        return new PrinterCredentials(
            host: '192.168.50.104',
            accessCode: 'test-access-code',
            serialNumber: '01P00C510900280',
        );
    }

    /**
     * Создаёт тестовый кадр.
     */
    private function frame(): CameraFrame
    {
        return new CameraFrame(
            contents: 'jpeg-data',
            size: 9,
            capturedAt: 1234567890.123,
        );
    }
}

/**
 * Тестовый транспорт камеры.
 */
final class FakeCameraTransport implements CameraTransportContract
{
    public int $snapshotRequests = 0;

    public ?PrinterCredentials $lastCredentials = null;

    public function __construct(
        public CameraFrame $frame,
    ) {
    }

    public function snapshot(
        PrinterCredentials $credentials,
    ): CameraFrame {
        $this->snapshotRequests++;
        $this->lastCredentials = $credentials;

        return $this->frame;
    }
}