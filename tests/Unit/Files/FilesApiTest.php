<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Files;

use DateTimeImmutable;
use Hopex\BambuLab\Files\Contracts\FileTransferContract;
use Hopex\BambuLab\Files\DTO\FileEntry;
use Hopex\BambuLab\Files\FilesApi;
use Hopex\BambuLab\Printer\DTO\PrinterCredentials;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Проверяет публичный файловый API и управление
 * жизненным циклом файлового транспорта.
 */
final class FilesApiTest extends TestCase
{
    /**
     * Проверяет получение типизированного содержимого директории.
     */
    public function testItReturnsEntries(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            $entries,
            $api->entries(),
        );

        self::assertSame(
            ['/'],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет передачу указанной директории транспорту.
     */
    public function testItRequestsEntriesFromSpecifiedDirectory(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        $api->entries('cache');

        self::assertSame(
            ['cache'],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет возврат только обычных файлов.
     */
    public function testItReturnsOnlyFiles(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [
                $entries[0],
                $entries[1],
                $entries[3],
            ],
            $api->files(),
        );
    }

    /**
     * Проверяет возврат только директорий.
     */
    public function testItReturnsOnlyDirectories(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [$entries[2]],
            $api->directories(),
        );
    }

    /**
     * Проверяет возврат только моделей 3MF.
     */
    public function testItReturnsOnlyModels(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [
                $entries[0],
                $entries[3],
            ],
            $api->models(),
        );
    }

    /**
     * Проверяет фильтрацию файлов по расширению.
     */
    public function testItFiltersByExtension(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [$entries[1]],
            $api->byExtension('cfg'),
        );
    }

    /**
     * Проверяет расширение с точкой и без учёта регистра.
     */
    public function testItNormalizesExtension(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [
                $entries[0],
                $entries[3],
            ],
            $api->byExtension(' .3MF '),
        );
    }

    /**
     * Проверяет пустое расширение.
     */
    public function testItReturnsEmptyArrayForEmptyExtension(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertSame([], $api->byExtension(''));
        self::assertSame([], $api->byExtension('.'));
        self::assertSame([], $api->byExtension('   '));

        /*
         * При пустом расширении список файлов запрашиваться не должен.
         */
        self::assertSame(
            [],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет пользовательскую фильтрацию.
     */
    public function testItFiltersEntriesWithCustomPredicate(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        $result = $api->filter(
            static fn(FileEntry $entry): bool =>
                $entry->isFile()
                && ($entry->size ?? 0) >= 100_000,
        );

        self::assertSame(
            [$entries[0]],
            $result,
        );

        self::assertSame(
            [0],
            array_keys($result),
        );
    }

    /**
     * Проверяет поиск файла по точному имени.
     */
    public function testItFindsEntryByName(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            $entries[0],
            $api->find('model.3mf'),
        );
    }

    /**
     * Проверяет удаление пробелов вокруг имени.
     */
    public function testItTrimsNameBeforeSearch(): void
    {
        $entries = $this->entries();
        $transfer = new FakeFileTransfer(
            entries: $entries,
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            $entries[0],
            $api->find('  model.3mf  '),
        );
    }

    /**
     * Проверяет чувствительность поиска к регистру.
     */
    public function testFindIsCaseSensitive(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertNull(
            $api->find('MODEL.3MF'),
        );
    }

    /**
     * Проверяет отсутствие файла.
     */
    public function testItReturnsNullWhenEntryIsMissing(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertNull(
            $api->find('missing.3mf'),
        );
    }

    /**
     * Проверяет пустое имя при поиске.
     */
    public function testItReturnsNullForEmptyName(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertNull($api->find(''));
        self::assertNull($api->find('   '));

        /*
         * Для пустого имени FTPS-запрос не выполняется.
         */
        self::assertSame(
            [],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет существование элемента.
     */
    public function testItDetectsExistingEntry(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertTrue(
            $api->exists('model.3mf'),
        );

        self::assertFalse(
            $api->exists('missing.3mf'),
        );
    }

    /**
     * Проверяет загрузку с автоматическим удалённым именем.
     */
    public function testItUploadsFileUsingLocalBasename(): void
    {
        $transfer = new FakeFileTransfer();
        $api = $this->createApi($transfer);

        $remotePath = $api->upload(
            'C:\\models\\cube.3mf',
        );

        /*
         * basename() на Windows корректно обрабатывает Windows-путь.
         */
        self::assertSame(
            'cube.3mf',
            $remotePath,
        );

        self::assertSame(
            [
                [
                    'localPath' => 'C:\\models\\cube.3mf',
                    'remotePath' => 'cube.3mf',
                ],
            ],
            $transfer->uploads,
        );
    }

    /**
     * Проверяет загрузку с явным удалённым путём.
     */
    public function testItUploadsFileUsingSpecifiedRemoteName(): void
    {
        $transfer = new FakeFileTransfer();
        $api = $this->createApi($transfer);

        $remotePath = $api->upload(
            localPath: '/models/cube.3mf',
            remoteName: 'cache/renamed.3mf',
        );

        self::assertSame(
            'cache/renamed.3mf',
            $remotePath,
        );

        self::assertSame(
            [
                [
                    'localPath' => '/models/cube.3mf',
                    'remotePath' => 'cache/renamed.3mf',
                ],
            ],
            $transfer->uploads,
        );
    }

    /**
     * Проверяет загрузку и получение FileEntry
     * из корневой директории.
     */
    public function testItUploadsAndReturnsEntry(): void
    {
        $entry = $this->file(
            name: 'cube.3mf',
            path: 'cube.3mf',
            size: 500,
        );

        $transfer = new FakeFileTransfer(
            entries: [$entry],
        );

        $api = $this->createApi($transfer);

        $result = $api->uploadEntry(
            localPath: '/models/cube.3mf',
        );

        self::assertSame(
            $entry,
            $result,
        );

        self::assertSame(
            ['/'],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет загрузку и получение FileEntry
     * из вложенной директории.
     */
    public function testItUploadsAndReturnsEntryFromDirectory(): void
    {
        $entry = $this->file(
            name: 'cube.3mf',
            path: 'cache/cube.3mf',
            size: 500,
        );

        $transfer = new FakeFileTransfer(
            entries: [$entry],
        );

        $api = $this->createApi($transfer);

        $result = $api->uploadEntry(
            localPath: '/models/cube.3mf',
            remoteName: 'cache/cube.3mf',
        );

        self::assertSame(
            $entry,
            $result,
        );

        self::assertSame(
            ['cache'],
            $transfer->requestedEntriesDirectories,
        );
    }

    /**
     * Проверяет null, если файл не появился в списке после загрузки.
     */
    public function testUploadEntryReturnsNullWhenEntryIsMissing(): void
    {
        $transfer = new FakeFileTransfer(
            entries: [],
        );

        $api = $this->createApi($transfer);

        self::assertNull(
            $api->uploadEntry(
                localPath: '/models/cube.3mf',
            ),
        );

        self::assertCount(
            1,
            $transfer->uploads,
        );
    }

    /**
     * Проверяет скачивание файла.
     */
    public function testItDownloadsFile(): void
    {
        $transfer = new FakeFileTransfer();
        $api = $this->createApi($transfer);

        $api->download(
            remotePath: 'model.3mf',
            localPath: '/downloads/model.3mf',
        );

        self::assertSame(
            [
                [
                    'remotePath' => 'model.3mf',
                    'localPath' => '/downloads/model.3mf',
                ],
            ],
            $transfer->downloads,
        );
    }

    /**
     * Проверяет удаление файла.
     */
    public function testItDeletesFile(): void
    {
        $transfer = new FakeFileTransfer();
        $api = $this->createApi($transfer);

        $api->delete('model.3mf');

        self::assertSame(
            ['model.3mf'],
            $transfer->deletions,
        );
    }

    /**
     * Проверяет устаревший список имён.
     */
    public function testItReturnsLegacyFileList(): void
    {
        $transfer = new FakeFileTransfer(
            files: [
                'model.3mf',
                'cache',
            ],
        );

        $api = $this->createApi($transfer);

        self::assertSame(
            [
                'model.3mf',
                'cache',
            ],
            $api->list(),
        );

        self::assertSame(
            ['/'],
            $transfer->requestedFilesDirectories,
        );
    }

    /**
     * Проверяет автоматическое подключение и отключение транспорта.
     */
    public function testItManagesTransferConnection(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $api = $this->createApi($transfer);

        self::assertFalse(
            $transfer->isConnected(),
            'FakeFileTransfer неожиданно подключён до выполнения операции.',
        );

        $api->entries();

        self::assertSame(
            1,
            $transfer->connectCount,
        );

        self::assertSame(
            1,
            $transfer->disconnectCount,
        );

        self::assertFalse(
            $transfer->connected,
        );
    }

    /**
     * Проверяет сохранение внешнего соединения транспорта.
     */
    public function testItKeepsExistingConnectionOpen(): void
    {
        $transfer = new FakeFileTransfer(
            entries: $this->entries(),
        );

        $transfer->connect(
            $this->credentials(),
        );

        $transfer->resetConnectionCounters();

        $api = $this->createApi($transfer);

        $api->entries();

        self::assertSame(0, $transfer->connectCount);
        self::assertSame(0, $transfer->disconnectCount);
        self::assertTrue($transfer->connected);
    }

    /**
     * Проверяет отключение транспорта после исключения операции.
     */
    public function testItDisconnectsAfterOperationFailure(): void
    {
        $transfer = new FakeFileTransfer();
        $transfer->entriesException = new RuntimeException(
            'Test operation failed.',
        );

        $api = $this->createApi($transfer);

        try {
            $api->entries();

            self::fail(
                'Ожидалось исключение файловой операции.',
            );
        } catch (RuntimeException $exception) {
            self::assertSame(
                'Test operation failed.',
                $exception->getMessage(),
            );
        }

        self::assertSame(1, $transfer->connectCount);
        self::assertSame(1, $transfer->disconnectCount);
        self::assertFalse($transfer->connected);
    }

    /**
     * Проверяет сохранение внешнего соединения после исключения.
     */
    public function testItKeepsExistingConnectionAfterFailure(): void
    {
        $transfer = new FakeFileTransfer();
        $transfer->entriesException = new RuntimeException(
            'Test operation failed.',
        );

        $transfer->connect(
            $this->credentials(),
        );

        $transfer->resetConnectionCounters();

        $api = $this->createApi($transfer);

        try {
            $api->entries();

            self::fail(
                'Ожидалось исключение файловой операции.',
            );
        } catch (RuntimeException) {
        }

        self::assertSame(0, $transfer->connectCount);
        self::assertSame(0, $transfer->disconnectCount);
        self::assertTrue($transfer->connected);
    }

    /**
     * Создаёт тестовый FilesApi.
     */
    private function createApi(
        FileTransferContract $transfer,
    ): FilesApi {
        return new FilesApi(
            credentials: $this->credentials(),
            transfer: $transfer,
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
     * Возвращает тестовое содержимое директории.
     *
     * @return list<FileEntry>
     */
    private function entries(): array
    {
        return [
            $this->file(
                name: 'model.3mf',
                path: 'model.3mf',
                size: 878_500,
            ),
            $this->file(
                name: 'user_wifi.cfg',
                path: 'user_wifi.cfg',
                size: 38,
            ),
            $this->directory(
                name: 'cache',
                path: 'cache',
            ),
            $this->file(
                name: 'small-model.3MF',
                path: 'small-model.3MF',
                size: 32_408,
            ),
        ];
    }

    /**
     * Создаёт тестовый файл.
     */
    private function file(
        string $name,
        string $path,
        int $size,
    ): FileEntry {
        return new FileEntry(
            name: $name,
            path: $path,
            directory: false,
            size: $size,
            modifiedAt: new DateTimeImmutable(
                '2026-08-01 05:21:00',
            ),
            permissions: '-rw-rw-rw-',
            owner: 'root',
            group: 'root',
            raw: '',
        );
    }

    /**
     * Создаёт тестовую директорию.
     */
    private function directory(
        string $name = '',
        string $path = '',
    ): FileEntry {
        return new FileEntry(
            name: $name,
            path: $path,
            directory: true,
            size: null,
            modifiedAt: null,
            permissions: 'drw-rw-rw-',
            owner: 'root',
            group: 'root',
            raw: '',
        );
    }
}

/**
 * Тестовая реализация файлового транспорта.
 */
final class FakeFileTransfer implements FileTransferContract
{
    /**
     * @var list<FileEntry>
     */
    private array $entries;

    /**
     * @var list<string>
     */
    private array $files;

    public bool $connected = false {
        get {
            return $this->connected;
        }
    }

    public int $connectCount = 0;

    public int $disconnectCount = 0;

    /**
     * @var list<array{localPath: string, remotePath: string}>
     */
    public array $uploads = [];

    /**
     * @var list<array{remotePath: string, localPath: string}>
     */
    public array $downloads = [];

    /**
     * @var list<string>
     */
    public array $deletions = [];

    /**
     * @var list<string>
     */
    public array $requestedEntriesDirectories = [];

    /**
     * @var list<string>
     */
    public array $requestedFilesDirectories = [];

    public ?RuntimeException $entriesException = null;

    /**
     * @param array<int, FileEntry> $entries
     * @param array<int, string> $files
     */
    public function __construct(
        array $entries = [],
        array $files = [],
    ) {
        $this->entries = array_values($entries);
        $this->files = array_values($files);
    }

    public function connect(
        PrinterCredentials $credentials,
    ): void {
        $this->connectCount++;
        $this->connected = true;
    }

    public function disconnect(): void
    {
        $this->disconnectCount++;
        $this->connected = false;
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function upload(
        string $localPath,
        string $remotePath,
    ): void {
        $this->uploads[] = [
            'localPath' => $localPath,
            'remotePath' => $remotePath,
        ];
    }

    public function download(
        string $remotePath,
        string $localPath,
    ): void {
        $this->downloads[] = [
            'remotePath' => $remotePath,
            'localPath' => $localPath,
        ];
    }

    public function delete(string $remotePath): void
    {
        $this->deletions[] = $remotePath;
    }

    /**
     * @return list<FileEntry>
     */
    public function entries(string $directory = '/'): array
    {
        $this->requestedEntriesDirectories[] = $directory;

        if ($this->entriesException !== null) {
            throw $this->entriesException;
        }

        return $this->entries;
    }

    /**
     * @return list<string>
     */
    public function files(string $directory = '/'): array
    {
        $this->requestedFilesDirectories[] = $directory;

        return $this->files;
    }

    /**
     * Обнуляет только счётчики управления соединением.
     */
    public function resetConnectionCounters(): void
    {
        $this->connectCount = 0;
        $this->disconnectCount = 0;
    }
}