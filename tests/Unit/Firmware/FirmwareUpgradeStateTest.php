<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Firmware;

use Hopex\BambuLab\Firmware\DTO\FirmwareUpgradeState;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет состояние обновления прошивки.
 */
final class FirmwareUpgradeStateTest extends TestCase
{
    /**
     * Проверяет сохранение данных конструктора.
     */
    public function testItStoresConstructorValues(): void
    {
        $raw = [
            'status' => 'upgrading',
        ];

        $state = new FirmwareUpgradeState(
            status: 'upgrading',
            progress: 50,
            module: 'ota',
            message: 'Installing...',
            errorCode: 0,
            forceUpgrade: true,
            currentStateCode: 2,
            newVersionState: 1,
            newVersions: [
                [
                    'version' => '01.06.00.00',
                ],
            ],
            raw: $raw,
        );

        self::assertSame('upgrading', $state->status);
        self::assertSame(50, $state->progress);
        $this->assertState($state, $raw);
    }

    /**
     * Проверяет создание DTO из полного ответа принтера.
     */
    public function testItCreatesStateFromArray(): void
    {
        $data = [
            'status' => 'upgrading',
            'progress' => '25%',
            'module' => 'ota',
            'message' => 'Installing...',
            'err_code' => '0',
            'force_upgrade' => 'true',
            'cur_state_code' => '2',
            'new_version_state' => '1',
            'new_ver_list' => [
                [
                    'version' => '01.06.00.00',
                ],
            ],
        ];

        $state = FirmwareUpgradeState::fromArray($data);

        self::assertSame('upgrading', $state->status);
        self::assertSame(25, $state->progress);
        $this->assertState($state, $data);
    }

    /**
     * Проверяет ограничение прогресса диапазоном 0-100.
     */
    public function testItClampsProgress(): void
    {
        self::assertSame(
            0,
            FirmwareUpgradeState::fromArray([
                'progress' => -50,
            ])->progress,
        );

        self::assertSame(
            100,
            FirmwareUpgradeState::fromArray([
                'progress' => 150,
            ])->progress,
        );
    }

    /**
     * Проверяет извлечение прогресса из строки.
     */
    public function testItExtractsProgressFromString(): void
    {
        self::assertSame(
            37,
            FirmwareUpgradeState::fromArray([
                'progress' => '37%',
            ])->progress,
        );

        self::assertSame(
            99,
            FirmwareUpgradeState::fromArray([
                'progress' => '99 percent',
            ])->progress,
        );
    }

    /**
     * Проверяет преобразование логических значений.
     */
    public function testItConvertsBooleanValues(): void
    {
        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'force_upgrade' => 'enabled',
            ])->forceUpgrade,
        );

        self::assertFalse(
            FirmwareUpgradeState::fromArray([
                'force_upgrade' => 'disabled',
            ])->forceUpgrade,
        );

        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'force_upgrade' => 1,
            ])->forceUpgrade,
        );

        self::assertFalse(
            FirmwareUpgradeState::fromArray([
                'force_upgrade' => 0,
            ])->forceUpgrade,
        );
    }

    /**
     * Проверяет удаление пробелов вокруг строк.
     */
    public function testItTrimsStrings(): void
    {
        $state = FirmwareUpgradeState::fromArray([
            'status' => '  upgrading  ',
            'module' => '  ota ',
            'message' => ' Installing ',
        ]);

        self::assertSame('upgrading', $state->status);
        self::assertSame('ota', $state->module);
        self::assertSame('Installing', $state->message);
    }

    /**
     * Проверяет фильтрацию списка новых версий.
     */
    public function testItFiltersInvalidVersionEntries(): void
    {
        $state = FirmwareUpgradeState::fromArray([
            'new_ver_list' => [
                [
                    'version' => '1',
                ],
                'invalid',
                123,
                [
                    'version' => '2',
                ],
            ],
        ]);

        self::assertCount(
            2,
            $state->newVersions,
        );
    }

    /**
     * Проверяет определение выполняющегося обновления по прогрессу.
     */
    public function testItDetectsRunningUpgradeByProgress(): void
    {
        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'progress' => 50,
            ])->isRunning(),
        );
    }

    /**
     * Проверяет определение выполняющегося обновления по модулю.
     */
    public function testItDetectsRunningUpgradeByModule(): void
    {
        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'module' => 'ota',
            ])->isRunning(),
        );
    }

    /**
     * Проверяет определение выполняющегося обновления по статусу.
     */
    public function testItDetectsRunningUpgradeByStatus(): void
    {
        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'status' => 'downloading',
            ])->isRunning(),
        );

        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'status' => 'installing',
            ])->isRunning(),
        );

        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'status' => 'upgrading',
            ])->isRunning(),
        );
    }

    /**
     * Проверяет отсутствие активного обновления.
     */
    public function testItDetectsIdleUpgradeState(): void
    {
        self::assertFalse(
            FirmwareUpgradeState::fromArray([
                'status' => 'idle',
                'progress' => 100,
            ])->isRunning(),
        );
    }

    /**
     * Проверяет отсутствие ошибки.
     */
    public function testItDetectsNoError(): void
    {
        self::assertFalse(
            FirmwareUpgradeState::fromArray([
                'err_code' => 0,
            ])->hasError(),
        );

        self::assertFalse(
            FirmwareUpgradeState::fromArray([])->hasError(),
        );
    }

    /**
     * Проверяет наличие ошибки обновления.
     */
    public function testItDetectsUpgradeError(): void
    {
        self::assertTrue(
            FirmwareUpgradeState::fromArray([
                'err_code' => 123,
            ])->hasError(),
        );
    }

    /**
     * Проверяет сохранение неизвестных полей.
     */
    public function testItPreservesRawData(): void
    {
        $data = [
            'status' => 'idle',
            'future_field' => [
                'value' => 42,
            ],
        ];

        $state = FirmwareUpgradeState::fromArray($data);

        self::assertSame($data, $state->raw);

        self::assertSame(
            42,
            $state->raw['future_field']['value'],
        );
    }

    /**
     * @param FirmwareUpgradeState $state
     * @param array                $raw
     *
     * @return void
     */
    private function assertState(FirmwareUpgradeState $state, array $raw): void
    {
        self::assertSame('ota', $state->module);
        self::assertSame('Installing...', $state->message);
        self::assertSame(0, $state->errorCode);
        self::assertTrue($state->forceUpgrade);
        self::assertSame(2, $state->currentStateCode);
        self::assertSame(1, $state->newVersionState);
        self::assertCount(1, $state->newVersions);
        self::assertSame($raw, $state->raw);
    }
}