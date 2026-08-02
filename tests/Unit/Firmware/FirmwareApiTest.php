<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Firmware;

use Hopex\BambuLab\Firmware\DTO\FirmwareModule;
use Hopex\BambuLab\Firmware\DTO\FirmwareUpgradeState;
use Hopex\BambuLab\Firmware\FirmwareApi;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет получение информации о прошивке
 * и отправку запросов на её обновление.
 */
final class FirmwareApiTest extends TestCase
{
    /**
     * Проверяет получение списка модулей.
     */
    public function testItReturnsFirmwareModules(): void
    {
        $modules = [
            $this->module(
                name: 'ota',
                softwareVersion: '01.05.01.00',
            ),
            $this->module(
                name: 'mc',
                softwareVersion: '00.00.22.34',
            ),
        ];

        $api = $this->createApi(
            modules: $modules,
        );

        self::assertSame(
            $modules,
            $api->modules(),
        );
    }

    /**
     * Проверяет переиндексацию списка модулей.
     *
     * Публичный метод modules() должен всегда возвращать list,
     * даже если resolver вернул ассоциативный массив.
     */
    public function testItReindexesFirmwareModules(): void
    {
        $ota = $this->module(
            name: 'ota',
            softwareVersion: '01.05.01.00',
        );

        $mc = $this->module(
            name: 'mc',
            softwareVersion: '00.00.22.34',
        );

        $api = $this->createApi(
            modules: [
                10 => $ota,
                20 => $mc,
            ],
        );

        self::assertSame(
            [
                0 => $ota,
                1 => $mc,
            ],
            $api->modules(),
        );
    }

    /**
     * Проверяет получение основной версии из OTA-модуля.
     */
    public function testItReturnsOtaVersionAsCurrentVersion(): void
    {
        $api = $this->createApi(
            modules: [
                $this->module(
                    name: 'mc',
                    softwareVersion: '00.00.22.34',
                ),
                $this->module(
                    name: 'ota',
                    softwareVersion: '01.05.01.00',
                ),
                $this->module(
                    name: 'esp32',
                    softwareVersion: '01.07.23.22',
                ),
            ],
        );

        self::assertSame(
            '01.05.01.00',
            $api->current(),
        );
    }

    /**
     * Проверяет регистронезависимое определение OTA-модуля.
     */
    public function testItDetectsOtaModuleCaseInsensitively(): void
    {
        $api = $this->createApi(
            modules: [
                $this->module(
                    name: 'OTA',
                    softwareVersion: '01.05.01.00',
                ),
            ],
        );

        self::assertSame(
            '01.05.01.00',
            $api->current(),
        );
    }

    /**
     * Проверяет резервное получение версии из первого модуля.
     *
     * Если OTA-модуль отсутствует, используется первый модуль
     * с заполненным softwareVersion.
     */
    public function testItUsesFirstAvailableVersionWhenOtaIsMissing(): void
    {
        $api = $this->createApi(
            modules: [
                $this->module(
                    name: 'unknown',
                    softwareVersion: null,
                ),
                $this->module(
                    name: 'esp32',
                    softwareVersion: '01.07.23.22',
                ),
                $this->module(
                    name: 'mc',
                    softwareVersion: '00.00.22.34',
                ),
            ],
        );

        self::assertSame(
            '01.07.23.22',
            $api->current(),
        );
    }

    /**
     * Проверяет отсутствие текущей версии.
     */
    public function testItReturnsNullWhenCurrentVersionIsUnavailable(): void
    {
        $api = $this->createApi(
            modules: [
                $this->module(
                    name: 'ota',
                    softwareVersion: null,
                ),
                $this->module(
                    name: 'mc',
                    softwareVersion: null,
                ),
            ],
        );

        self::assertNull(
            $api->current(),
        );
    }

    /**
     * Проверяет отсутствие текущей версии при пустом списке.
     */
    public function testItReturnsNullWhenModulesAreEmpty(): void
    {
        $api = $this->createApi(
            // modules: [],
        );

        self::assertNull(
            $api->current(),
        );
    }

    /**
     * Проверяет поиск модуля по имени.
     */
    public function testItFindsModuleByName(): void
    {
        $ota = $this->module(
            name: 'ota',
            softwareVersion: '01.05.01.00',
        );

        $api = $this->createApi(
            modules: [
                $ota,
                $this->module(
                    name: 'mc',
                    softwareVersion: '00.00.22.34',
                ),
            ],
        );

        self::assertSame(
            $ota,
            $api->module('ota'),
        );
    }

    /**
     * Проверяет поиск модуля без учёта регистра.
     */
    public function testItFindsModuleCaseInsensitively(): void
    {
        $ota = $this->module(
            name: 'ota',
            softwareVersion: '01.05.01.00',
        );

        $api = $this->createApi(
            modules: [$ota],
        );

        self::assertSame(
            $ota,
            $api->module('OTA'),
        );

        self::assertSame(
            $ota,
            $api->module('OtA'),
        );
    }

    /**
     * Проверяет удаление пробелов из поискового запроса.
     */
    public function testItTrimsModuleNameBeforeSearch(): void
    {
        $ota = $this->module(
            name: 'ota',
            softwareVersion: '01.05.01.00',
        );

        $api = $this->createApi(
            modules: [$ota],
        );

        self::assertSame(
            $ota,
            $api->module('  ota  '),
        );
    }

    /**
     * Проверяет отсутствие модуля с указанным именем.
     */
    public function testItReturnsNullWhenModuleIsMissing(): void
    {
        $api = $this->createApi(
            modules: [
                $this->module(
                    name: 'ota',
                    softwareVersion: '01.05.01.00',
                ),
            ],
        );

        self::assertNull(
            $api->module('mc'),
        );
    }

    /**
     * Проверяет пустое имя модуля.
     */
    public function testItReturnsNullForEmptyModuleName(): void
    {
        $api = $this->createApi();

        self::assertNull(
            $api->module(''),
        );

        self::assertNull(
            $api->module('   '),
        );
    }

    /**
     * Проверяет получение истории прошивок.
     */
    public function testItReturnsFirmwareHistory(): void
    {
        $history = [
            [
                'version' => '01.05.01.00',
                'date' => '2026-01-01',
            ],
            [
                'version' => '01.04.00.00',
                'date' => '2025-10-01',
            ],
        ];

        $api = $this->createApi(
            history: $history,
        );

        self::assertSame(
            $history,
            $api->history(),
        );
    }

    /**
     * Проверяет получение состояния обновления.
     */
    public function testItReturnsUpgradeState(): void
    {
        $upgradeState = $this->upgradeState(
            status: 'upgrading',
            progress: 50,
        );

        $api = $this->createApi(
            upgradeState: $upgradeState,
        );

        self::assertSame(
            $upgradeState,
            $api->upgradeState(),
        );
    }

    /**
     * Проверяет отсутствие состояния обновления.
     */
    public function testItSupportsMissingUpgradeState(): void
    {
        $api = $this->createApi(
            // upgradeState: null,
        );

        self::assertNull(
            $api->upgradeState(),
        );

        self::assertFalse(
            $api->isUpgradeRunning(),
        );

        self::assertFalse(
            $api->hasUpgradeError(),
        );
    }

    /**
     * Проверяет определение выполняющегося обновления.
     */
    public function testItDetectsRunningUpgrade(): void
    {
        $api = $this->createApi(
            upgradeState: $this->upgradeState(
                status: 'upgrading',
                progress: 50,
            ),
        );

        self::assertTrue(
            $api->isUpgradeRunning(),
        );
    }

    /**
     * Проверяет отсутствие выполняющегося обновления.
     */
    public function testItDetectsIdleUpgrade(): void
    {
        $api = $this->createApi(
            upgradeState: $this->upgradeState(
                status: 'idle',
                progress: 100,
            ),
        );

        self::assertFalse(
            $api->isUpgradeRunning(),
        );
    }

    /**
     * Проверяет наличие ошибки обновления.
     */
    public function testItDetectsUpgradeError(): void
    {
        $api = $this->createApi(
            upgradeState: $this->upgradeState(
                errorCode: 123,
            ),
        );

        self::assertTrue(
            $api->hasUpgradeError(),
        );
    }

    /**
     * Проверяет отсутствие ошибки обновления.
     */
    public function testItDetectsUpgradeWithoutError(): void
    {
        $api = $this->createApi(
            upgradeState: $this->upgradeState(
                errorCode: 0,
            ),
        );

        self::assertFalse(
            $api->hasUpgradeError(),
        );
    }

    /**
     * Проверяет запрос актуальных версий модулей.
     */
    public function testItRefreshesVersions(): void
    {
        $versionRequests = 0;

        $api = $this->createApi(
            versionRequests: $versionRequests,
        );

        self::assertTrue(
            $api->refreshVersions(),
        );

        self::assertSame(
            1,
            $versionRequests,
        );
    }

    /**
     * Проверяет запрос истории прошивок.
     */
    public function testItRefreshesHistory(): void
    {
        $historyRequests = 0;

        $api = $this->createApi(
            historyRequests: $historyRequests,
        );

        self::assertTrue(
            $api->refreshHistory(),
        );

        self::assertSame(
            1,
            $historyRequests,
        );
    }

    /**
     * Проверяет одновременный запрос версий и истории.
     */
    public function testItRefreshesAllFirmwareInformation(): void
    {
        $versionRequests = 0;
        $historyRequests = 0;

        $api = $this->createApi(
            versionRequests: $versionRequests,
            historyRequests: $historyRequests,
        );

        self::assertTrue(
            $api->refresh(),
        );

        self::assertSame(
            1,
            $versionRequests,
        );

        self::assertSame(
            1,
            $historyRequests,
        );
    }

    /**
     * Проверяет false при ошибке запроса версий.
     *
     * Запрос истории всё равно должен быть выполнен.
     */
    public function testRefreshReturnsFalseWhenVersionRequestFails(): void
    {
        $versionRequests = 0;
        $historyRequests = 0;

        $api = $this->createApi(
            versionRequestResult: false,
            // historyRequestResult: true,
            versionRequests: $versionRequests,
            historyRequests: $historyRequests,
        );

        self::assertFalse(
            $api->refresh(),
        );

        self::assertSame(
            1,
            $versionRequests,
        );

        self::assertSame(
            1,
            $historyRequests,
        );
    }

    /**
     * Проверяет false при ошибке запроса истории.
     */
    public function testRefreshReturnsFalseWhenHistoryRequestFails(): void
    {
        $versionRequests = 0;
        $historyRequests = 0;

        $api = $this->createApi(
            // versionRequestResult: true,
            historyRequestResult: false,
            versionRequests: $versionRequests,
            historyRequests: $historyRequests,
        );

        self::assertFalse(
            $api->refresh(),
        );

        self::assertSame(
            1,
            $versionRequests,
        );

        self::assertSame(
            1,
            $historyRequests,
        );
    }

    /**
     * Проверяет отдельный неуспешный запрос версий.
     */
    public function testRefreshVersionsReturnsFalseWhenRequesterFails(): void
    {
        $versionRequests = 0;

        $api = $this->createApi(
            versionRequestResult: false,
            versionRequests: $versionRequests,
        );

        self::assertFalse(
            $api->refreshVersions(),
        );

        self::assertSame(
            1,
            $versionRequests,
        );
    }

    /**
     * Проверяет отдельный неуспешный запрос истории.
     */
    public function testRefreshHistoryReturnsFalseWhenRequesterFails(): void
    {
        $historyRequests = 0;

        $api = $this->createApi(
            historyRequestResult: false,
            historyRequests: $historyRequests,
        );

        self::assertFalse(
            $api->refreshHistory(),
        );

        self::assertSame(
            1,
            $historyRequests,
        );
    }

    /**
     * Создаёт тестовый FirmwareApi.
     *
     * @param array<int, FirmwareModule> $modules Модули прошивки.
     * @param list<array<string, mixed>> $history История прошивок.
     * @param FirmwareUpgradeState|null $upgradeState Состояние обновления.
     * @param bool $versionRequestResult Результат запроса версий.
     * @param bool $historyRequestResult Результат запроса истории.
     * @param int $versionRequests Счётчик запросов версий.
     * @param int $historyRequests Счётчик запросов истории.
     */
    private function createApi(
        array $modules = [],
        array $history = [],
        ?FirmwareUpgradeState $upgradeState = null,
        bool $versionRequestResult = true,
        bool $historyRequestResult = true,
        int &$versionRequests = 0,
        int &$historyRequests = 0,
    ): FirmwareApi {
        return new FirmwareApi(
            modulesResolver:
            static fn(): array => $modules,
            historyResolver:
            static fn(): array => $history,
            upgradeStateResolver:
            static fn(): ?FirmwareUpgradeState => $upgradeState,
            versionRequester:
            static function () use (
                &$versionRequests,
                $versionRequestResult,
            ): bool {
                $versionRequests++;

                return $versionRequestResult;
            },
            historyRequester:
            static function () use (
                &$historyRequests,
                $historyRequestResult,
            ): bool {
                $historyRequests++;

                return $historyRequestResult;
            },
        );
    }

    /**
     * Создаёт тестовый модуль прошивки.
     */
    private function module(
        string $name,
        ?string $softwareVersion,
    ): FirmwareModule {
        return new FirmwareModule(
            name: $name,
            softwareVersion: $softwareVersion,
            hardwareVersion: null,
            serialNumber: null,
            raw: [],
        );
    }

    /**
     * Создаёт тестовое состояние обновления.
     */
    private function upgradeState(
        ?string $status = null,
        ?int $progress = null,
        ?int $errorCode = null,
    ): FirmwareUpgradeState {
        return new FirmwareUpgradeState(
            status: $status,
            progress: $progress,
            module: null,
            message: null,
            errorCode: $errorCode,
            forceUpgrade: null,
            currentStateCode: null,
            newVersionState: null,
            newVersions: [],
            raw: [],
        );
    }
}