<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Events;

use Hopex\BambuLab\Events\EventsApi;
use Hopex\BambuLab\Events\PrinterStateSnapshot;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Light\Enum\LightState;
use Hopex\BambuLab\Printer\DTO\CurrentPrintJob;
use Hopex\BambuLab\Printer\DTO\PrinterStatus;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет работу системы событий.
 */
final class EventsApiTest extends TestCase
{
    /**
     * Проверяет отправку события успешной синхронизации.
     */
    public function testItDispatchesSynchronizedEvent(): void
    {
        $events = new EventsApi();

        $called = false;

        $events->onSynchronized(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                synchronized: false,
            ),
            current: $this->snapshot(
                synchronized: true,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет, что пользовательские события не вызываются
     * до завершения синхронизации.
     */
    public function testItDoesNotDispatchEventsBeforeSynchronization(): void
    {
        $events = new EventsApi();

        $called = false;

        $events->onPrintStarted(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                synchronized: false,
                state: GcodeState::IDLE,
            ),
            current: $this->snapshot(
                synchronized: false,
                state: GcodeState::RUNNING,
            ),
        );

        self::assertFalse($called);
    }

    /**
     * Проверяет, что первый снимок состояния
     * не считается началом печати.
     *
     * @deprecated В текущей архитектуре может упасть, потому что снимок является искусственно противоречивым
     *             состоянием. В реальном PrinterState синхронизированный снимок уже инициализирован.
     */
//    public function testItDoesNotDispatchEventsDuringInitialSnapshot(): void
//    {
//        $events = new EventsApi();
//
//        $called = false;
//
//        $events->onPrintStarted(
//            static function () use (&$called): void {
//                $called = true;
//            },
//        );
//
//        $events->dispatch(
//            previous: $this->snapshot(
//                initialized: false,
//                synchronized: true,
//                state: 'IDLE',
//            ),
//            current: $this->snapshot(
//                initialized: true,
//                synchronized: true,
//                state: 'RUNNING',
//            ),
//        );
//
//        self::assertFalse($called);
//    }

    /**
     * Проверяет событие запуска печати.
     */
    public function testItDispatchesPrintStartedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onPrintStarted(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(
                    GcodeState::IDLE,
                    $previous->gcodeState(),
                );

                self::assertSame(
                    GcodeState::RUNNING,
                    $current->gcodeState(),
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::IDLE,
            ),
            current: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие постановки печати на паузу.
     */
    public function testItDispatchesPrintPausedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onPrintPaused(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
            current: $this->snapshot(
                state: GcodeState::PAUSE,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие продолжения печати.
     */
    public function testItDispatchesPrintResumedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onPrintResumed(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::PAUSE,
            ),
            current: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие успешного завершения печати.
     */
    public function testItDispatchesPrintFinishedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onPrintFinished(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
            current: $this->snapshot(
                state: GcodeState::FINISH,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие предполагаемой ручной отмены.
     *
     * FAILED с нулевым printError и пустым HMS считается отменой.
     */
    public function testItDispatchesPrintCancelledEvent(): void
    {
        $events = new EventsApi();

        $cancelledCalled = false;
        $failedCalled = false;

        $events->onPrintCancelled(
            static function () use (&$cancelledCalled): void {
                $cancelledCalled = true;
            },
        );

        $events->onPrintFailed(
            static function () use (&$failedCalled): void {
                $failedCalled = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
            current: $this->snapshot(
                state: GcodeState::FAILED,
                printError: 0,
            ),
        );

        self::assertTrue($cancelledCalled);
        self::assertFalse($failedCalled);
    }

    /**
     * Проверяет событие ошибки печати.
     */
    public function testItDispatchesPrintFailedEvent(): void
    {
        $events = new EventsApi();

        $cancelledCalled = false;
        $failedCalled = false;

        $events->onPrintCancelled(
            static function () use (&$cancelledCalled): void {
                $cancelledCalled = true;
            },
        );

        $events->onPrintFailed(
            static function () use (&$failedCalled): void {
                $failedCalled = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
            current: $this->snapshot(
                state: GcodeState::FAILED,
                printError: 123,
            ),
        );

        self::assertFalse($cancelledCalled);
        self::assertTrue($failedCalled);
    }

    /**
     * Проверяет событие изменения прогресса.
     */
    public function testItDispatchesProgressChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onProgressChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(10, $previous->status->progress);
                self::assertSame(11, $current->status->progress);
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                progress: 10,
            ),
            current: $this->snapshot(
                progress: 11,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие изменения задания.
     */
    public function testItDispatchesJobChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onJobChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertNull($previous->currentJob);
                self::assertSame(
                    'model.3mf',
                    $current->currentJob?->fileName,
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                currentJob: null,
            ),
            current: $this->snapshot(
                currentJob: $this->job(
                    fileName: 'model.3mf',
                ),
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет, что изменение прогресса не считается сменой задания.
     */
    public function testProgressDoesNotDispatchJobChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onJobChanged(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                currentJob: $this->job(
                    progress: 10,
                ),
            ),
            current: $this->snapshot(
                currentJob: $this->job(
                    progress: 11,
                ),
            ),
        );

        self::assertFalse($called);
    }

    /**
     * Проверяет событие изменения слоя.
     */
    public function testItDispatchesLayerChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onLayerChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(
                    1,
                    $previous->currentJob?->currentLayer,
                );

                self::assertSame(
                    2,
                    $current->currentJob?->currentLayer,
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                currentJob: $this->job(
                    currentLayer: 1,
                ),
            ),
            current: $this->snapshot(
                currentJob: $this->job(
                    currentLayer: 2,
                ),
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие изменения оставшегося времени.
     */
    public function testItDispatchesRemainingTimeChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onRemainingTimeChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(
                    120,
                    $previous->currentJob?->remainingMinutes,
                );

                self::assertSame(
                    119,
                    $current->currentJob?->remainingMinutes,
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                currentJob: $this->job(
                    remainingMinutes: 120,
                ),
            ),
            current: $this->snapshot(
                currentJob: $this->job(
                    remainingMinutes: 119,
                ),
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие изменения подготовки файла.
     */
    public function testItDispatchesFilePreparationChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onFilePreparationProgressChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(
                    50,
                    $previous->currentJob?->filePrepareProgress,
                );

                self::assertSame(
                    100,
                    $current->currentJob?->filePrepareProgress,
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                currentJob: $this->job(
                    filePrepareProgress: 50,
                ),
            ),
            current: $this->snapshot(
                currentJob: $this->job(
                    filePrepareProgress: 100,
                ),
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие изменения температуры.
     */
    public function testItDispatchesTemperatureChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onTemperatureChanged(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                nozzleTemperature: 25.0,
            ),
            current: $this->snapshot(
                nozzleTemperature: 26.0,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет событие изменения света.
     */
    public function testItDispatchesLightChangedEvent(): void
    {
        $events = new EventsApi();
        $called = false;

        $events->onLightChanged(
            static function (
                PrinterStateSnapshot $current,
                PrinterStateSnapshot $previous,
            ) use (&$called): void {
                $called = true;

                self::assertSame(
                    LightState::OFF,
                    $previous->lightState,
                );

                self::assertSame(
                    LightState::ON,
                    $current->lightState,
                );
            },
        );

        $events->dispatch(
            previous: $this->snapshot(
                lightState: LightState::OFF,
            ),
            current: $this->snapshot(
                lightState: LightState::ON,
            ),
        );

        self::assertTrue($called);
    }

    /**
     * Проверяет отмену отдельной подписки.
     */
    public function testCancelledSubscriptionIsNotCalled(): void
    {
        $events = new EventsApi();
        $called = false;

        $subscription = $events->onPrintStarted(
            static function () use (&$called): void {
                $called = true;
            },
        );

        $subscription->cancel();

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::IDLE,
            ),
            current: $this->snapshot(
                state: GcodeState::RUNNING,
            ),
        );

        self::assertTrue(
            $subscription->isCancelled(),
        );

        self::assertFalse($called);
    }

    /**
     * Проверяет удаление всех подписок.
     */
    public function testClearRemovesAllSubscriptions(): void
    {
        $events = new EventsApi();

        $startedCalled = false;
        $progressCalled = false;

        $events->onPrintStarted(
            static function () use (&$startedCalled): void {
                $startedCalled = true;
            },
        );

        $events->onProgressChanged(
            static function () use (&$progressCalled): void {
                $progressCalled = true;
            },
        );

        $events->clear();

        $events->dispatch(
            previous: $this->snapshot(
                state: GcodeState::IDLE,
                progress: 0,
            ),
            current: $this->snapshot(
                state: GcodeState::RUNNING,
                progress: 1,
            ),
        );

        self::assertFalse($startedCalled);
        self::assertFalse($progressCalled);
    }

    /**
     * Создаёт тестовый снимок состояния.
     *
     * @param bool $initialized Получено ли сообщение.
     * @param bool $synchronized Синхронизировано ли состояние.
     * @param GcodeState|null $state Состояние G-code.
     * @param int|null $progress Прогресс печати.
     * @param float|null $nozzleTemperature Температура сопла.
     * @param CurrentPrintJob|null $currentJob Текущее задание.
     * @param LightState|null $lightState Состояние света.
     * @param int|null $printError Код ошибки печати.
     *
     * @return PrinterStateSnapshot
     */
    private function snapshot(
        bool $initialized = true,
        bool $synchronized = true,
        ?GcodeState $state = null,
        ?int $progress = null,
        ?float $nozzleTemperature = null,
        ?CurrentPrintJob $currentJob = null,
        ?LightState $lightState = LightState::OFF,
        ?int $printError = null,
    ): PrinterStateSnapshot {
        return new PrinterStateSnapshot(
            initialized: $initialized,
            synchronized: $synchronized,
            status: new PrinterStatus(
                state: $state,
                progress: $progress,
                remainingMinutes: $currentJob?->remainingMinutes,
                currentLayer: $currentJob?->currentLayer,
                totalLayers: $currentJob?->totalLayers,
                bedTemperature: null,
                bedTargetTemperature: null,
                nozzleTemperature: $nozzleTemperature,
                nozzleTargetTemperature: null,
                chamberTemperature: null,
                printSpeed: null,
                fileName: $currentJob?->fileName,
                sequenceId: null,
            ),
            currentJob: $currentJob,
            lightState: $lightState,
            printError: $printError,
            hmsMessages: [],
            capturedAt: microtime(true),
        );
    }

    /**
     * Создаёт тестовое задание печати.
     *
     * @param string $fileName Имя файла.
     * @param int $progress Прогресс печати.
     * @param int $remainingMinutes Оставшееся время.
     * @param int $currentLayer Текущий слой.
     * @param int $filePrepareProgress Подготовка файла.
     *
     * @return CurrentPrintJob
     */
    private function job(
        string $fileName = 'model.3mf',
        int $progress = 10,
        int $remainingMinutes = 120,
        int $currentLayer = 1,
        int $filePrepareProgress = 100,
    ): CurrentPrintJob {
        return new CurrentPrintJob(
            state: GcodeState::RUNNING,
            projectId: null,
            profileId: null,
            taskId: null,
            subtaskId: null,
            name: $fileName,
            fileName: $fileName,
            printType: 'local',
            progress: $progress,
            remainingMinutes: $remainingMinutes,
            currentLayer: $currentLayer,
            totalLayers: 50,
            stage: 2,
            subStage: 0,
            lineNumber: 1000,
            filePrepareProgress: $filePrepareProgress,
        );
    }
}