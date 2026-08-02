<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Files;

use Closure;
use Hopex\BambuLab\Files\Contracts\FileTransferContract;
use Hopex\BambuLab\Files\DTO\FileEntry;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;

/**
 * Предоставляет публичный API для работы с файлами принтера.
 */
final readonly class FilesApi
{
    /**
     * Создаёт API файловых операций.
     *
     * @param PrinterCredentials   $credentials Учётные данные принтера.
     * @param FileTransferContract $transfer    Файловый транспорт.
     */
    public function __construct(
        private PrinterCredentials $credentials,
        private FileTransferContract $transfer,
    ) {
    }

    /**
     * Загружает локальный файл на принтер и возвращает его описание.
     *
     * Если удалённое имя не указано, используется имя локального файла.
     * После загрузки API повторно запрашивает содержимое целевой директории
     * и пытается найти созданный файл.
     *
     * Метод возвращает null, если загрузка была выполнена, но принтер
     * ещё не отобразил файл в списке FTPS или определить запись не удалось.
     *
     * @param string      $localPath  Путь к локальному файлу.
     * @param string|null $remoteName Имя или путь файла на принтере.
     *
     * @return FileEntry|null Описание загруженного файла или null.
     *
     * @example
     *          $entry = $client->files()->uploadEntry(
     *              localPath: '/path/to/model.3mf',
     *          );
     *          if ($entry !== null) {
     *              echo $entry->name;
     *              echo $entry->size;
     *          }
     *
     *          // С загрузкой во вложенную директорию
     *          $entry = $client->files()->uploadEntry(
     *              localPath: '/path/to/model.3mf',
     *              remoteName: 'cache/model.3mf',
     *          );
     */
    public function uploadEntry(
        string $localPath,
        ?string $remoteName = null,
    ): ?FileEntry {
        $remotePath = $this->upload(
            localPath: $localPath,
            remoteName: $remoteName,
        );

        $normalizedPath = str_replace(
            '\\',
            '/',
            $remotePath,
        );

        $directory = dirname($normalizedPath);
        $name = basename($normalizedPath);

        if ($directory === '.' || $directory === '') {
            $directory = '/';
        }

        return $this->find(
            name: $name,
            directory: $directory,
        );
    }

    /**
     * Загружает локальный файл на принтер.
     *
     * Если удалённое имя не указано, используется имя локального файла.
     *
     * @param string      $localPath  Путь к локальному файлу.
     * @param string|null $remoteName Имя или путь файла на принтере.
     *
     * @return string Фактический удалённый путь загруженного файла.
     */
    public function upload(
        string $localPath,
        ?string $remoteName = null,
    ): string {
        $remoteName ??= basename($localPath);

        $this->withConnection(
            fn() => $this->transfer->upload(
                localPath: $localPath,
                remotePath: $remoteName,
            ),
        );

        return $remoteName;
    }

    /**
     * Выполняет операцию с автоматическим подключением и отключением.
     *
     * Если транспорт уже инициализирован внешним кодом, его состояние
     * после операции сохраняется.
     *
     * @template TResult
     *
     * @param callable(): TResult $operation Выполняемая операция.
     *
     * @return TResult Результат операции.
     */
    private function withConnection(callable $operation): mixed
    {
        $connectedHere = !$this->transfer->isConnected();

        if ($connectedHere) {
            $this->transfer->connect($this->credentials);
        }

        try {
            return $operation();
        } finally {
            if ($connectedHere) {
                $this->transfer->disconnect();
            }
        }
    }

    /**
     * Находит файл или директорию по имени.
     *
     * Поиск выполняется только внутри указанной директории
     * и не обходит вложенные директории рекурсивно.
     *
     * Сравнение имени выполняется с учётом регистра.
     *
     * @param string $name      Имя файла или директории.
     * @param string $directory Путь директории на принтере.
     *
     * @return FileEntry|null Найденный элемент или null.
     */
    public function find(
        string $name,
        string $directory = '/',
    ): ?FileEntry {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        return array_find($this->entries($directory), fn($entry) => $entry->name === $name);
    }

    /**
     * Возвращает типизированное содержимое директории принтера.
     *
     * Каждый элемент содержит имя, путь, тип, размер, дату изменения
     * и исходные атрибуты FTPS.
     *
     * @param string $directory Путь директории.
     *
     * @return list<FileEntry>
     */
    public function entries(string $directory = '/'): array
    {
        return $this->withConnection(
            fn(): array => $this->transfer->entries($directory),
        );
    }

    /**
     * Загружает файл с принтера.
     *
     * @param string $remotePath Путь файла на принтере.
     * @param string $localPath  Локальный путь сохранения.
     */
    public function download(
        string $remotePath,
        string $localPath,
    ): void {
        $this->withConnection(
            fn() => $this->transfer->download(
                remotePath: $remotePath,
                localPath: $localPath,
            ),
        );
    }

    /**
     * Удаляет файл с принтера.
     *
     * @param string $remotePath Путь файла на принтере.
     */
    public function delete(string $remotePath): void
    {
        $this->withConnection(
            fn() => $this->transfer->delete($remotePath),
        );
    }

    /**
     * Возвращает только имена файлов и директорий.
     *
     * Метод сохраняется для обратной совместимости.
     * Для типизированного результата следует использовать entries(),
     * files(), directories() или models().
     *
     * @param string $directory Путь директории на принтере.
     *
     * @return list<string>
     *
     * @deprecated Используйте entries().
     */
    public function list(string $directory = '/'): array
    {
        return $this->withConnection(
            fn(): array => $this->transfer->files($directory),
        );
    }

    /**
     * Возвращает только обычные файлы из указанной директории.
     *
     * Директории исключаются из результата.
     *
     * @param string $directory Путь директории на принтере.
     *
     * @return list<FileEntry>
     */
    public function files(string $directory = '/'): array
    {
        return $this->filter(
            predicate: static fn(FileEntry $entry): bool => $entry->isFile(),
            directory: $directory,
        );
    }

    /**
     * Фильтрует содержимое директории пользовательским условием.
     *
     * Обработчик получает FileEntry и должен вернуть true,
     * если элемент необходимо включить в результат.
     *
     * @param Closure(FileEntry): bool $predicate Условие фильтрации.
     * @param string                   $directory Путь директории на принтере.
     *
     * @return list<FileEntry>
     */
    public function filter(
        Closure $predicate,
        string $directory = '/',
    ): array {
        return array_values(
            array_filter(
                $this->entries($directory),
                $predicate,
            ),
        );
    }

    /**
     * Возвращает только директории.
     *
     * Обычные файлы исключаются из результата.
     *
     * @param string $directory Путь родительской директории.
     *
     * @return list<FileEntry>
     */
    public function directories(string $directory = '/'): array
    {
        return $this->filter(
            predicate: static fn(FileEntry $entry): bool => $entry->isDirectory(),
            directory: $directory,
        );
    }

    /**
     * Возвращает файлы моделей в формате 3MF.
     *
     * Директории и файлы с другими расширениями исключаются.
     *
     * @param string $directory Путь директории на принтере.
     *
     * @return list<FileEntry>
     */
    public function models(string $directory = '/'): array
    {
        return $this->byExtension(
            extension: '3mf',
            directory: $directory,
        );
    }

    /**
     * Возвращает файлы с указанным расширением.
     *
     * Расширение можно передать как с точкой, так и без неё.
     * Сравнение выполняется без учёта регистра.
     *
     * Примеры:
     *
     * - byExtension('3mf')
     * - byExtension('.3mf')
     * - byExtension('gcode')
     *
     * @param string $extension Расширение файла.
     * @param string $directory Путь директории на принтере.
     *
     * @return list<FileEntry>
     */
    public function byExtension(
        string $extension,
        string $directory = '/',
    ): array {
        $extension = strtolower(
            ltrim(trim($extension), '.'),
        );

        if ($extension === '') {
            return [];
        }

        return $this->filter(
            predicate: static fn(FileEntry $entry): bool => $entry->isFile()
                && $entry->hasExtension($extension),
            directory: $directory,
        );
    }

    /**
     * Проверяет существование файла или директории.
     *
     * Поиск выполняется только внутри указанной директории
     * и не обходит вложенные директории рекурсивно.
     *
     * @param string $name      Имя файла или директории.
     * @param string $directory Путь директории на принтере.
     *
     * @return bool true, если элемент найден.
     */
    public function exists(
        string $name,
        string $directory = '/',
    ): bool {
        return $this->find(
                name: $name,
                directory: $directory,
            ) !== null;
    }
}