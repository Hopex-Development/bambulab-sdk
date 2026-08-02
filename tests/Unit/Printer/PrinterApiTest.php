<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Printer;

use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Printer\DTO\PrintJobOptions;
use Hopex\BambuLab\Printer\PrinterApi;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет формирование и отправку команд управления печатью.
 */
final class PrinterApiTest extends TestCase
{
    /**
     * Проверяет отправку команды паузы.
     */
    public function testItPausesPrint(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            state: GcodeState::RUNNING,
        );

        self::assertTrue(
            $api->pause(),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'command' => 'pause',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет отсутствие повторной команды паузы.
     */
    public function testItDoesNotPauseAlreadyPausedPrint(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            state: GcodeState::PAUSE,
        );

        self::assertTrue(
            $api->pause(),
        );

        self::assertSame(
            [],
            $payloads,
        );
    }

    /**
     * Проверяет отправку команды продолжения.
     */
    public function testItResumesPrint(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            state: GcodeState::PAUSE,
        );

        self::assertTrue(
            $api->resume(),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'command' => 'resume',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет отсутствие повторной команды продолжения.
     */
    public function testItDoesNotResumeRunningPrint(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            state: GcodeState::RUNNING,
        );

        self::assertTrue(
            $api->resume(),
        );

        self::assertSame(
            [],
            $payloads,
        );
    }

    /**
     * Проверяет отправку команды остановки.
     */
    public function testItStopsPrint(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            state: GcodeState::RUNNING,
        );

        self::assertTrue(
            $api->stop(),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'command' => 'stop',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет запуск печати с параметрами по умолчанию.
     */
    public function testItStartsPrintWithDefaultOptions(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        $job = new PrintJobOptions(
            filename: 'model.3mf',
        );

        self::assertTrue(
            $api->start($job),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'sequence_id' => '10000000',
                        'command' => 'project_file',
                        'param' => 'Metadata/plate_1.gcode',
                        'file' => 'model.3mf',
                        'url' => 'ftp:///model.3mf',
                        'bed_leveling' => true,
                        'flow_cali' => true,
                        'vibration_cali' => true,
                        'layer_inspect' => false,
                        'timelapse' => false,
                        'use_ams' => true,
                        'ams_mapping' => [0],
                        'skip_objects' => null,
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет запуск печати с пользовательскими параметрами.
     */
    public function testItStartsPrintWithCustomOptions(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        $job = new PrintJobOptions(
            filename: 'cache/model.3mf',
            plate: 3,
            useAms: false,
            amsMapping: [],
            skipObjects: [2, 7],
            bedLeveling: false,
            flowCalibration: false,
            vibrationCalibration: false,
            layerInspection: true,
            timelapse: true,
        );

        self::assertTrue(
            $api->start($job),
        );

        self::assertSame(
            [
                [
                    'print' => [
                        'sequence_id' => '10000000',
                        'command' => 'project_file',
                        'param' => 'Metadata/plate_3.gcode',
                        'file' => 'cache/model.3mf',
                        'url' => 'ftp:///cache/model.3mf',
                        'bed_leveling' => false,
                        'flow_cali' => false,
                        'vibration_cali' => false,
                        'layer_inspect' => true,
                        'timelapse' => true,
                        'use_ams' => false,
                        'ams_mapping' => [],
                        'skip_objects' => [2, 7],
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет запуск со строковым путём к G-code пластины.
     */
    public function testItStartsPrintWithCustomPlatePath(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        $job = new PrintJobOptions(
            filename: 'model.3mf',
            plate: 'Metadata/custom_plate.gcode',
        );

        $api->start($job);

        self::assertSame(
            'Metadata/custom_plate.gcode',
            $payloads[0]['print']['param'],
        );
    }

    /**
     * Проверяет удаление начального слеша только из URL.
     */
    public function testItNormalizesPrintUrl(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        $job = new PrintJobOptions(
            filename: '/cache/model.3mf',
        );

        $api->start($job);

        self::assertSame(
            '/cache/model.3mf',
            $payloads[0]['print']['file'],
        );

        self::assertSame(
            'ftp:///cache/model.3mf',
            $payloads[0]['print']['url'],
        );
    }

    /**
     * Проверяет запрос полного состояния.
     */
    public function testItRequestsFullState(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        self::assertTrue(
            $api->requestFullState(),
        );

        self::assertSame(
            [
                [
                    'pushing' => [
                        'sequence_id' => '1',
                        'command' => 'pushall',
                        'version' => 1,
                        'push_target' => 1,
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет запрос версии прошивки.
     */
    public function testItRequestsVersion(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        self::assertTrue(
            $api->requestVersion(),
        );

        self::assertSame(
            [
                [
                    'info' => [
                        'sequence_id' => '2',
                        'command' => 'get_version',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет запрос истории прошивки.
     */
    public function testItRequestsFirmwareHistory(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        self::assertTrue(
            $api->requestFirmwareHistory(),
        );

        self::assertSame(
            [
                [
                    'upgrade' => [
                        'sequence_id' => '3',
                        'command' => 'get_history',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет отправку всех запросов синхронизации.
     */
    public function testItSynchronizesPrinter(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
        );

        self::assertTrue(
            $api->synchronize(),
        );

        self::assertSame(
            [
                [
                    'pushing' => [
                        'sequence_id' => '1',
                        'command' => 'pushall',
                        'version' => 1,
                        'push_target' => 1,
                    ],
                ],
                [
                    'info' => [
                        'sequence_id' => '2',
                        'command' => 'get_version',
                    ],
                ],
                [
                    'upgrade' => [
                        'sequence_id' => '3',
                        'command' => 'get_history',
                    ],
                ],
            ],
            $payloads,
        );
    }

    /**
     * Проверяет false при ошибке запроса полного состояния.
     *
     * Остальные запросы синхронизации также должны быть отправлены.
     */
    public function testSynchronizeContinuesWhenStateRequestFails(): void
    {
        $payloads = [];
        $sendResults = [
            false,
            true,
            true,
        ];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->synchronize(),
        );

        self::assertCount(
            3,
            $payloads,
        );
    }

    /**
     * Проверяет false при ошибке запроса версии.
     *
     * Запрос истории должен быть отправлен независимо от результата.
     */
    public function testSynchronizeContinuesWhenVersionRequestFails(): void
    {
        $payloads = [];
        $sendResults = [
            true,
            false,
            true,
        ];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->synchronize(),
        );

        self::assertCount(
            3,
            $payloads,
        );
    }

    /**
     * Проверяет false при ошибке запроса истории.
     */
    public function testSynchronizeReturnsFalseWhenHistoryRequestFails(): void
    {
        $payloads = [];
        $sendResults = [
            true,
            true,
            false,
        ];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->synchronize(),
        );

        self::assertCount(
            3,
            $payloads,
        );
    }

    /**
     * Проверяет false, если все запросы синхронизации не отправились.
     */
    public function testSynchronizeReturnsFalseWhenAllRequestsFail(): void
    {
        $payloads = [];
        $sendResults = [
            false,
            false,
            false,
        ];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->synchronize(),
        );

        self::assertCount(
            3,
            $payloads,
        );
    }

    /**
     * Проверяет возврат результата отправителя для pause().
     */
    public function testPauseReturnsSenderResult(): void
    {
        $payloads = [];
        $sendResults = [false];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
            state: GcodeState::RUNNING,
        );

        self::assertFalse(
            $api->pause(),
        );
    }

    /**
     * Проверяет возврат результата отправителя для resume().
     */
    public function testResumeReturnsSenderResult(): void
    {
        $payloads = [];
        $sendResults = [false];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
            state: GcodeState::PAUSE,
        );

        self::assertFalse(
            $api->resume(),
        );
    }

    /**
     * Проверяет возврат результата отправителя для stop().
     */
    public function testStopReturnsSenderResult(): void
    {
        $payloads = [];
        $sendResults = [false];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->stop(),
        );
    }

    /**
     * Проверяет возврат результата отправителя для start().
     */
    public function testStartReturnsSenderResult(): void
    {
        $payloads = [];
        $sendResults = [false];

        $api = $this->createApi(
            payloads: $payloads,
            sendResults: $sendResults,
        );

        self::assertFalse(
            $api->start(
                new PrintJobOptions(
                    filename: 'model.3mf',
                ),
            ),
        );
    }

    /**
     * Проверяет паузу при неизвестном состоянии.
     *
     * Если состояние неизвестно, команда должна быть отправлена.
     */
    public function testPauseSendsCommandWhenStateIsUnknown(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            // state: null,
        );

        self::assertTrue(
            $api->pause(),
        );

        self::assertCount(
            1,
            $payloads,
        );
    }

    /**
     * Проверяет продолжение при неизвестном состоянии.
     *
     * Если состояние неизвестно, команда должна быть отправлена.
     */
    public function testResumeSendsCommandWhenStateIsUnknown(): void
    {
        $payloads = [];

        $api = $this->createApi(
            payloads: $payloads,
            // state: null,
        );

        self::assertTrue(
            $api->resume(),
        );

        self::assertCount(
            1,
            $payloads,
        );
    }

    /**
     * Создаёт тестовый PrinterApi.
     *
     * @param list<array<string, mixed>> $payloads
     * @param list<bool> $sendResults
     */
    private function createApi(
        array &$payloads,
        array $sendResults = [],
        ?GcodeState $state = null,
    ): PrinterApi {
        return new PrinterApi(
            sender: static function (array $payload) use (
                &$payloads,
                &$sendResults,
            ): bool {
                $payloads[] = $payload;

                if ($sendResults === []) {
                    return true;
                }

                return array_shift($sendResults);
            },
            stateResolver:
            static fn(): ?GcodeState => $state,
        );
    }
}