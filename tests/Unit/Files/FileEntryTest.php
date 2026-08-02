<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Files;

use DateTimeImmutable;
use Hopex\BambuLab\Files\DTO\FileEntry;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет вспомогательные методы элемента файловой системы принтера.
 */
final class FileEntryTest extends TestCase
{
    /**
     * Проверяет определение обычного файла.
     */
    public function testItDetectsFile(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
            directory: false,
        );

        self::assertTrue($entry->isFile());
        self::assertFalse($entry->isDirectory());
    }

    /**
     * Проверяет определение директории.
     */
    public function testItDetectsDirectory(): void
    {
        $entry = $this->createEntry(
            name: 'cache',
            directory: true,
        );

        self::assertTrue($entry->isDirectory());
        self::assertFalse($entry->isFile());
    }

    /**
     * Проверяет получение расширения файла.
     */
    public function testItReturnsFileExtension(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
        );

        self::assertSame(
            '3mf',
            $entry->extension(),
        );
    }

    /**
     * Проверяет преобразование расширения в нижний регистр.
     */
    public function testItNormalizesExtensionCase(): void
    {
        $entry = $this->createEntry(
            name: 'MODEL.3MF',
        );

        self::assertSame(
            '3mf',
            $entry->extension(),
        );
    }

    /**
     * Проверяет файл с несколькими точками в имени.
     */
    public function testItReturnsLastExtension(): void
    {
        $entry = $this->createEntry(
            name: 'model.backup.final.3mf',
        );

        self::assertSame(
            '3mf',
            $entry->extension(),
        );
    }

    /**
     * Проверяет отсутствие расширения у файла без точки.
     */
    public function testItReturnsNullForFileWithoutExtension(): void
    {
        $entry = $this->createEntry(
            name: 'README',
        );

        self::assertNull(
            $entry->extension(),
        );
    }

    /**
     * Проверяет отсутствие расширения у директории.
     *
     * Даже если имя директории содержит точку, она не должна
     * рассматриваться как файл с расширением.
     */
    public function testItReturnsNullForDirectory(): void
    {
        $entry = $this->createEntry(
            name: 'models.3mf',
            directory: true,
        );

        self::assertNull(
            $entry->extension(),
        );
    }

    /**
     * Проверяет совпадение расширения.
     */
    public function testItMatchesExtension(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
        );

        self::assertTrue(
            $entry->hasExtension('3mf'),
        );
    }

    /**
     * Проверяет расширение, переданное с точкой.
     */
    public function testItMatchesExtensionWithLeadingDot(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
        );

        self::assertTrue(
            $entry->hasExtension('.3mf'),
        );
    }

    /**
     * Проверяет регистронезависимое сравнение расширений.
     */
    public function testItMatchesExtensionCaseInsensitively(): void
    {
        $entry = $this->createEntry(
            name: 'MODEL.3MF',
        );

        self::assertTrue(
            $entry->hasExtension('3Mf'),
        );
    }

    /**
     * Проверяет несовпадающее расширение.
     */
    public function testItRejectsDifferentExtension(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
        );

        self::assertFalse(
            $entry->hasExtension('gcode'),
        );
    }

    /**
     * Проверяет пустое расширение.
     */
    public function testItRejectsEmptyExtension(): void
    {
        $entry = $this->createEntry(
            name: 'model.3mf',
        );

        self::assertFalse(
            $entry->hasExtension(''),
        );

        self::assertFalse(
            $entry->hasExtension('.'),
        );

        self::assertFalse(
            $entry->hasExtension('   '),
        );
    }

    /**
     * Проверяет, что директория не совпадает по расширению.
     */
    public function testDirectoryNeverMatchesExtension(): void
    {
        $entry = $this->createEntry(
            name: 'models.3mf',
            directory: true,
        );

        self::assertFalse(
            $entry->hasExtension('3mf'),
        );
    }

    /**
     * Проверяет сохранение метаданных элемента.
     */
    public function testItStoresMetadata(): void
    {
        $modifiedAt = new DateTimeImmutable(
            '2026-08-01 12:30:00',
        );

        $entry = new FileEntry(
            name: 'model.3mf',
            path: 'cache/model.3mf',
            directory: false,
            size: 123456,
            modifiedAt: $modifiedAt,
            permissions: '-rw-rw-rw-',
            owner: 'root',
            group: 'root',
            raw: '-rw-rw-rw- 1 root root 123456 Aug 01 12:30 model.3mf',
        );

        self::assertSame('model.3mf', $entry->name);
        self::assertSame('cache/model.3mf', $entry->path);
        self::assertFalse($entry->directory);
        self::assertSame(123456, $entry->size);
        self::assertSame($modifiedAt, $entry->modifiedAt);
        self::assertSame('-rw-rw-rw-', $entry->permissions);
        self::assertSame('root', $entry->owner);
        self::assertSame('root', $entry->group);
        self::assertSame(
            '-rw-rw-rw- 1 root root 123456 Aug 01 12:30 model.3mf',
            $entry->raw,
        );
    }

    /**
     * Создаёт тестовый элемент файловой системы.
     *
     * @param string $name Имя элемента.
     * @param bool $directory Является ли элемент директорией.
     *
     * @return FileEntry
     */
    private function createEntry(
        string $name,
        bool $directory = false,
    ): FileEntry {
        return new FileEntry(
            name: $name,
            path: $name,
            directory: $directory,
            size: $directory ? null : 1024,
            modifiedAt: null,
            permissions: null,
            owner: null,
            group: null,
            raw: '',
        );
    }
}