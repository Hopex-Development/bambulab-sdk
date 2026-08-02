<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Printer;

use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Printer\DTO\CurrentPrintJob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет вспомогательные методы текущего задания печати.
 */
final class CurrentPrintJobTest extends TestCase
{
    /**
     * Проверяет определение активных состояний задания.
     *
     * @param GcodeState|null $state Состояние задания.
     * @param bool $expected Ожидаемый результат.
     */
    #[DataProvider('activeStatesProvider')]
    public function testItDetectsActiveJob(
        ?GcodeState $state,
        bool $expected,
    ): void {
        $job = $this->createJob(
            state: $state,
        );

        self::assertSame(
            $expected,
            $job->isActive(),
        );
    }

    /**
     * Возвращает состояния для проверки активности задания.
     *
     * @return iterable<string, array{GcodeState|null, bool}>
     */
    public static function activeStatesProvider(): iterable
    {
        yield 'running is active' => [
            GcodeState::RUNNING,
            true,
        ];

        yield 'pause is active' => [
            GcodeState::PAUSE,
            true,
        ];

        yield 'prepare is active' => [
            GcodeState::PREPARE,
            true,
        ];

        yield 'idle is not active' => [
            GcodeState::IDLE,
            false,
        ];

        yield 'finish is not active' => [
            GcodeState::FINISH,
            false,
        ];

        yield 'failed is not active' => [
            GcodeState::FAILED,
            false,
        ];

        yield 'slicing is not active' => [
            GcodeState::SLICING,
            false,
        ];

        yield 'unknown state is not active' => [
            null,
            false,
        ];
    }

    /**
     * Проверяет состояние выполняющегося задания.
     */
    public function testItDetectsRunningJob(): void
    {
        $job = $this->createJob(
            state: GcodeState::RUNNING,
        );

        self::assertTrue($job->isRunning());
        self::assertFalse($job->isPaused());
        self::assertFalse($job->isPreparing());
        self::assertFalse($job->isFinished());
        self::assertFalse($job->isFailed());
    }

    /**
     * Проверяет состояние задания на паузе.
     */
    public function testItDetectsPausedJob(): void
    {
        $job = $this->createJob(
            state: GcodeState::PAUSE,
        );

        self::assertTrue($job->isPaused());
        self::assertTrue($job->isActive());
        self::assertFalse($job->isRunning());
        self::assertFalse($job->isPreparing());
        self::assertFalse($job->isFinished());
        self::assertFalse($job->isFailed());
    }

    /**
     * Проверяет состояние подготовки задания.
     */
    public function testItDetectsPreparingJob(): void
    {
        $job = $this->createJob(
            state: GcodeState::PREPARE,
        );

        self::assertTrue($job->isPreparing());
        self::assertTrue($job->isActive());
        self::assertFalse($job->isRunning());
        self::assertFalse($job->isPaused());
        self::assertFalse($job->isFinished());
        self::assertFalse($job->isFailed());
    }

    /**
     * Проверяет успешное завершение задания.
     */
    public function testItDetectsFinishedJob(): void
    {
        $job = $this->createJob(
            state: GcodeState::FINISH,
        );

        self::assertTrue($job->isFinished());
        self::assertFalse($job->isActive());
        self::assertFalse($job->isRunning());
        self::assertFalse($job->isPaused());
        self::assertFalse($job->isPreparing());
        self::assertFalse($job->isFailed());
    }

    /**
     * Проверяет неуспешное завершение задания.
     */
    public function testItDetectsFailedJob(): void
    {
        $job = $this->createJob(
            state: GcodeState::FAILED,
        );

        self::assertTrue($job->isFailed());
        self::assertFalse($job->isActive());
        self::assertFalse($job->isRunning());
        self::assertFalse($job->isPaused());
        self::assertFalse($job->isPreparing());
        self::assertFalse($job->isFinished());
    }

    /**
     * Проверяет наличие валидного идентификатора задания.
     */
    public function testItDetectsTaskId(): void
    {
        self::assertTrue(
            $this->createJob(taskId: '123')->hasTaskId(),
        );

        self::assertFalse(
            $this->createJob(taskId: '0')->hasTaskId(),
        );

        self::assertFalse(
            $this->createJob(taskId: null)->hasTaskId(),
        );
    }

    /**
     * Проверяет наличие имени файла задания.
     */
    public function testItDetectsFile(): void
    {
        self::assertTrue(
            $this->createJob(
                fileName: 'model.3mf',
            )->hasFile(),
        );

        self::assertFalse(
            $this->createJob(
                fileName: null,
            )->hasFile(),
        );
    }

    /**
     * Создаёт объект задания с тестовыми значениями.
     *
     * @param GcodeState|null $state Состояние задания.
     * @param string|null $taskId Идентификатор задания.
     * @param string|null $fileName Имя файла.
     *
     * @return CurrentPrintJob
     */
    private function createJob(
        ?GcodeState $state = null,
        ?string $taskId = null,
        ?string $fileName = 'model.3mf',
    ): CurrentPrintJob {
        return new CurrentPrintJob(
            state: $state,
            projectId: null,
            profileId: null,
            taskId: $taskId,
            subtaskId: null,
            name: 'Test model',
            fileName: $fileName,
            printType: 'local',
            progress: 25,
            remainingMinutes: 30,
            currentLayer: 5,
            totalLayers: 20,
            stage: 2,
            subStage: 0,
            lineNumber: 1000,
            filePrepareProgress: 100,
        );
    }
}