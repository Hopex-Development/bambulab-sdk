<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Files\DTO;

use DateTimeImmutable;

/**
 * Описывает файл или директорию на файловом сервере принтера.
 */
final readonly class FileEntry
{
    /**
     * Создаёт описание элемента файловой системы.
     *
     * @param string                 $name        Имя файла или директории.
     * @param string                 $path        Полный путь относительно корня файлового сервера.
     * @param bool                   $directory   Является ли элемент директорией.
     * @param int|null               $size        Размер файла в байтах.
     * @param DateTimeImmutable|null $modifiedAt  Дата последнего изменения.
     * @param string|null            $permissions Права доступа из ответа FTPS.
     * @param string|null            $owner       Владелец элемента.
     * @param string|null            $group       Группа элемента.
     * @param string                 $raw         Исходная строка ответа FTPS.
     */
    public function __construct(
        public string $name,
        public string $path,
        public bool $directory,
        public ?int $size,
        public ?DateTimeImmutable $modifiedAt,
        public ?string $permissions,
        public ?string $owner,
        public ?string $group,
        public string $raw,
    ) {
    }

    /**
     * Проверяет, является ли элемент директорией.
     *
     * @return bool
     */
    public function isDirectory(): bool
    {
        return $this->directory;
    }

    /**
     * Проверяет, является ли элемент обычным файлом.
     *
     * @return bool
     */
    public function isFile(): bool
    {
        return !$this->directory;
    }

    /**
     * Проверяет расширение файла.
     *
     * Сравнение выполняется без учёта регистра и допускает точку
     * в начале переданного расширения.
     *
     * @param string $extension Проверяемое расширение.
     *
     * @return bool
     */
    public function hasExtension(string $extension): bool
    {
        $extension = strtolower(
            ltrim(trim($extension), '.'),
        );

        return $extension !== ''
            && $this->extension() === $extension;
    }

    /**
     * Возвращает расширение файла без точки.
     *
     * Для директорий и файлов без расширения возвращается null.
     *
     * @return string|null
     */
    public function extension(): ?string
    {
        if ($this->directory) {
            return null;
        }

        $extension = pathinfo(
            path: $this->name,
            flags: PATHINFO_EXTENSION,
        );

        return $extension !== ''
            ? strtolower($extension)
            : null;
    }
}