<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Camera;

use Hopex\BambuLab\Camera\Exceptions\CameraException;

/**
 * Представляет один JPEG-кадр камеры принтера.
 */
final readonly class CameraFrame
{
    /**
     * Создаёт объект кадра камеры.
     *
     * @param string $contents   Бинарное содержимое JPEG.
     * @param int    $size       Размер кадра в байтах.
     * @param float  $capturedAt Время получения кадра.
     */
    public function __construct(
        public string $contents,
        public int $size,
        public float $capturedAt,
    ) {
    }

    /**
     * Возвращает Data URI изображения.
     *
     * @return string
     */
    public function dataUri(): string
    {
        return sprintf(
            'data:%s;base64,%s',
            $this->mimeType(),
            $this->base64(),
        );
    }

    /**
     * Возвращает MIME-тип изображения.
     *
     * @return string
     */
    public function mimeType(): string
    {
        return 'image/jpeg';
    }

    /**
     * Возвращает содержимое изображения в Base64.
     *
     * @return string
     */
    public function base64(): string
    {
        return base64_encode($this->contents);
    }

    /**
     * Сохраняет кадр в JPEG-файл.
     *
     * Если родительская директория отсутствует, она будет создана
     * автоматически. Существующий файл будет перезаписан.
     *
     * @param string $path Путь сохранения JPEG-файла.
     *
     * @return void
     *
     * @throws CameraException Если директорию невозможно создать
     *                         или файл не удалось сохранить.
     */
    public function saveAs(string $path): void
    {
        $directory = dirname($path);

        if (
            $directory !== '.'
            && !is_dir($directory)
            && !mkdir($directory, 0777, true)
            && !is_dir($directory)
        ) {
            throw CameraException::unableToSave($path);
        }

        $written = file_put_contents(
            filename: $path,
            data: $this->contents,
            flags: LOCK_EX,
        );

        if ($written === false || $written !== $this->size) {
            throw CameraException::unableToSave($path);
        }
    }
}