<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Camera;

use Hopex\BambuLab\Camera\CameraFrame;
use PHPUnit\Framework\TestCase;
use Random\RandomException;

/**
 * Проверяет представление и сохранение кадра камеры.
 */
final class CameraFrameTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $temporaryPaths = [];

    /**
     * Удаляет созданные тестами временные файлы и директории.
     */
    protected function tearDown(): void
    {
        foreach (array_unique($this->temporaryPaths) as $path) {
            if (!file_exists($path)) {
                continue;
            }

            $this->removePath($path);
        }

        parent::tearDown();
    }

    /**
     * Рекурсивно удаляет файл или директорию.
     *
     * @param string $path Удаляемый путь.
     */
    private function removePath(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            unlink($path);

            return;
        }

        $items = scandir($path);

        if ($items === false) {
            self::fail(
                sprintf(
                    'Не удалось прочитать временную директорию: %s',
                    $path,
                ),
            );
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $this->removePath(
                $path . DIRECTORY_SEPARATOR . $item,
            );
        }

        rmdir($path);
    }

    /**
     * Проверяет сохранение основных данных кадра.
     */
    public function testItStoresFrameData(): void
    {
        $contents = $this->jpegContents();
        $capturedAt = 1_754_000_000.123;

        $frame = new CameraFrame(
            contents: $contents,
            size: strlen($contents),
            capturedAt: $capturedAt,
        );

        self::assertSame($contents, $frame->contents);
        self::assertSame(strlen($contents), $frame->size);
        self::assertSame($capturedAt, $frame->capturedAt);
    }

    /**
     * Проверяет MIME-тип кадра.
     */
    public function testItReturnsJpegMimeType(): void
    {
        $frame = $this->createFrame();

        self::assertSame(
            'image/jpeg',
            $frame->mimeType(),
        );
    }

    /**
     * Проверяет преобразование содержимого в Base64.
     */
    public function testItReturnsBase64Contents(): void
    {
        $frame = $this->createFrame();

        self::assertSame(
            base64_encode($frame->contents),
            $frame->base64(),
        );
    }

    /**
     * Проверяет формирование Data URI.
     */
    public function testItReturnsDataUri(): void
    {
        $frame = $this->createFrame();

        self::assertSame(
            'data:image/jpeg;base64,' . base64_encode($frame->contents),
            $frame->dataUri(),
        );
    }

    /**
     * Проверяет сохранение кадра в существующую директорию.
     *
     * @throws RandomException
     */
    public function testItSavesFrameToFile(): void
    {
        $directory = $this->temporaryDirectory();
        $path = $directory . DIRECTORY_SEPARATOR . 'snapshot.jpg';

        $this->temporaryPaths[] = $path;

        $frame = $this->createFrame();

        $frame->saveAs($path);

        self::assertFileExists($path);

        self::assertSame(
            $frame->contents,
            file_get_contents($path),
        );

        self::assertSame(
            $frame->size,
            filesize($path),
        );
    }

    /**
     * Проверяет автоматическое создание родительской директории.
     *
     * @throws RandomException
     */
    public function testItCreatesMissingDirectory(): void
    {
        $root = $this->temporaryDirectory();
        $directory = $root
            . DIRECTORY_SEPARATOR
            . 'camera'
            . DIRECTORY_SEPARATOR
            . 'snapshots';

        $path = $directory
            . DIRECTORY_SEPARATOR
            . 'snapshot.jpg';

        $this->temporaryPaths[] = dirname($directory);
        $this->temporaryPaths[] = $directory;
        $this->temporaryPaths[] = $path;

        $frame = $this->createFrame();

        $frame->saveAs($path);

        self::assertDirectoryExists($directory);
        self::assertFileExists($path);

        self::assertSame(
            $frame->contents,
            file_get_contents($path),
        );
    }

    /**
     * Проверяет перезапись существующего файла.
     *
     * @throws RandomException
     */
    public function testItOverwritesExistingFile(): void
    {
        $directory = $this->temporaryDirectory();
        $path = $directory . DIRECTORY_SEPARATOR . 'snapshot.jpg';

        $this->temporaryPaths[] = $path;

        file_put_contents(
            filename: $path,
            data: 'old contents',
        );

        $frame = $this->createFrame();

        $frame->saveAs($path);

        self::assertSame(
            $frame->contents,
            file_get_contents($path),
        );
    }

    /**
     * Создаёт тестовый кадр камеры.
     */
    private function createFrame(): CameraFrame
    {
        $contents = $this->jpegContents();

        return new CameraFrame(
            contents: $contents,
            size: strlen($contents),
            capturedAt: 1_754_000_000.123,
        );
    }

    /**
     * Возвращает минимальное бинарное содержимое с JPEG-сигнатурой.
     */
    private function jpegContents(): string
    {
        return "\xFF\xD8"
            . 'test jpeg contents'
            . "\xFF\xD9";
    }

    /**
     * Создаёт временную директорию для теста.
     *
     * @throws RandomException
     */
    private function temporaryDirectory(): string
    {
        $path = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'bambulabs-sdk-'
            . bin2hex(random_bytes(8));

        if (!mkdir($path, 0777, true) && !is_dir($path)) {
            self::fail(
                sprintf(
                    'Не удалось создать временную директорию: %s',
                    $path,
                ),
            );
        }

        $this->temporaryPaths[] = $path;

        return $path;
    }
}