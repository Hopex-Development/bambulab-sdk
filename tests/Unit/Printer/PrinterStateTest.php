<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Printer;

use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Printer\PrinterState;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет накопление и преобразование состояния принтера.
 */
final class PrinterStateTest extends TestCase
{
    /**
     * Проверяет рекурсивное объединение частичных сообщений принтера.
     *
     * Второе сообщение содержит только изменившиеся поля и не должно
     * удалять информацию о текущем задании, слоях и имени файла.
     */
    public function testItMergesPartialPrinterUpdates(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'gcode_state' => 'RUNNING',
                'gcode_file' => 'model.3mf',
                'subtask_name' => 'model.3mf',
                'print_type' => 'local',
                'mc_percent' => 10,
                'mc_remaining_time' => 45,
                'layer_num' => 2,
                'total_layer_num' => 50,
                'wifi_signal' => '-50dBm',
            ],
        ]);

        $state->update([
            'print' => [
                'mc_percent' => 11,
                'wifi_signal' => '-55dBm',
            ],
        ]);

        $job = $state->currentJob();

        self::assertNotNull($job);
        self::assertSame(GcodeState::RUNNING, $job->state);
        self::assertSame('model.3mf', $job->fileName);
        self::assertSame('model.3mf', $job->name);
        self::assertSame('local', $job->printType);
        self::assertSame(11, $job->progress);
        self::assertSame(45, $job->remainingMinutes);
        self::assertSame(2, $job->currentLayer);
        self::assertSame(50, $job->totalLayers);
        self::assertSame('-55dBm', $state->wifiSignal());
    }

    /**
     * Проверяет рекурсивное объединение вложенных ассоциативных массивов.
     *
     * Частичное обновление ipcam не должно удалять ранее полученные
     * параметры камеры.
     */
    public function testItMergesNestedAssociativeArrays(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'ipcam' => [
                    'ipcam_dev' => '1',
                    'ipcam_record' => 'enable',
                    'timelapse' => 'disable',
                    'mode_bits' => 3,
                ],
            ],
        ]);

        $state->update([
            'print' => [
                'ipcam' => [
                    'timelapse' => 'enable',
                ],
            ],
        ]);

        $raw = $state->raw();

        self::assertSame(
            '1',
            $raw['print']['ipcam']['ipcam_dev'],
        );

        self::assertSame(
            'enable',
            $raw['print']['ipcam']['ipcam_record'],
        );

        self::assertSame(
            'enable',
            $raw['print']['ipcam']['timelapse'],
        );

        self::assertSame(
            3,
            $raw['print']['ipcam']['mode_bits'],
        );
    }

    /**
     * Проверяет полную замену индексированных списков.
     *
     * Пустой список HMS должен удалить ранее сохранённые сообщения,
     * а не объединиться с ними по индексам.
     */
    public function testItReplacesListsInsteadOfMergingThem(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'hms' => [
                    [
                        'code' => 'FIRST',
                    ],
                    [
                        'code' => 'SECOND',
                    ],
                ],
            ],
        ]);

        self::assertCount(
            2,
            $state->hmsMessages(),
        );

        $state->update([
            'print' => [
                'hms' => [],
            ],
        ]);

        self::assertSame(
            [],
            $state->hmsMessages(),
        );
    }

    /**
     * Проверяет замену непустого списка новым списком.
     */
    public function testItReplacesExistingListWithNewList(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'lights_report' => [
                    [
                        'node' => 'chamber_light',
                        'mode' => 'off',
                    ],
                    [
                        'node' => 'work_light',
                        'mode' => 'off',
                    ],
                ],
            ],
        ]);

        $state->update([
            'print' => [
                'lights_report' => [
                    [
                        'node' => 'chamber_light',
                        'mode' => 'on',
                    ],
                ],
            ],
        ]);

        $raw = $state->raw();

        self::assertCount(
            1,
            $raw['print']['lights_report'],
        );

        self::assertSame(
            'chamber_light',
            $raw['print']['lights_report'][0]['node'],
        );

        self::assertSame(
            'on',
            $raw['print']['lights_report'][0]['mode'],
        );
    }

    /**
     * Проверяет создание текущего задания из состояния принтера.
     */
    public function testItCreatesCurrentPrintJob(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'gcode_state' => 'RUNNING',
                'project_id' => '123',
                'profile_id' => '456',
                'task_id' => '789',
                'subtask_id' => '101',
                'subtask_name' => 'Test model',
                'gcode_file' => 'test-model.3mf',
                'print_type' => 'local',
                'mc_percent' => 25,
                'mc_remaining_time' => 30,
                'layer_num' => 5,
                'total_layer_num' => 20,
                'mc_print_stage' => '2',
                'mc_print_sub_stage' => 1,
                'mc_print_line_number' => '1000',
                'gcode_file_prepare_percent' => '100',
            ],
        ]);

        $job = $state->currentJob();

        self::assertNotNull($job);
        self::assertSame(GcodeState::RUNNING, $job->state);
        self::assertSame('123', $job->projectId);
        self::assertSame('456', $job->profileId);
        self::assertSame('789', $job->taskId);
        self::assertSame('101', $job->subtaskId);
        self::assertSame('Test model', $job->name);
        self::assertSame('test-model.3mf', $job->fileName);
        self::assertSame('local', $job->printType);
        self::assertSame(25, $job->progress);
        self::assertSame(30, $job->remainingMinutes);
        self::assertSame(5, $job->currentLayer);
        self::assertSame(20, $job->totalLayers);
        self::assertSame(2, $job->stage);
        self::assertSame(1, $job->subStage);
        self::assertSame(1000, $job->lineNumber);
        self::assertSame(100, $job->filePrepareProgress);
    }

    /**
     * Проверяет преобразование технических идентификаторов "0" в null.
     *
     * Если других данных задания нет, currentJob() должен вернуть null.
     */
    public function testItReturnsNullWhenCurrentJobIsAbsent(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'gcode_state' => 'IDLE',
                'project_id' => '0',
                'profile_id' => '0',
                'task_id' => '0',
                'subtask_id' => '0',
                'subtask_name' => '',
                'gcode_file' => '',
                'print_type' => 'idle',
            ],
        ]);

        self::assertNull(
            $state->currentJob(),
        );
    }

    /**
     * Проверяет преобразование строковых чисел в целые значения.
     */
    public function testItConvertsNumericPrinterValues(): void
    {
        $state = new PrinterState();

        $state->update([
            'print' => [
                'gcode_state' => 'RUNNING',
                'gcode_file' => 'model.3mf',
                'mc_percent' => '15',
                'mc_remaining_time' => '120',
                'layer_num' => '3',
                'total_layer_num' => '40',
            ],
        ]);

        $job = $state->currentJob();

        self::assertNotNull($job);
        self::assertSame(15, $job->progress);
        self::assertSame(120, $job->remainingMinutes);
        self::assertSame(3, $job->currentLayer);
        self::assertSame(40, $job->totalLayers);
    }
}