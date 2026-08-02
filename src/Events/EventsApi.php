<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Events;

use Closure;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Hms\DTO\HmsMessage;

/**
 * Управляет подписками на изменения состояния принтера.
 *
 * События вычисляются путём сравнения состояния до и после обработки
 * входящего MQTT-сообщения.
 *
 * Обработчики вызываются синхронно внутри BambuClient::tick()
 * или BambuClient::run().
 */
final class EventsApi
{
    private const string STATE_CHANGED = 'state_changed';

    private const string SYNCHRONIZED = 'synchronized';

    private const string PRINT_STARTED = 'print_started';

    private const string PRINT_PAUSED = 'print_paused';

    private const string PRINT_RESUMED = 'print_resumed';

    private const string PRINT_FINISHED = 'print_finished';

    private const string PRINT_CANCELLED = 'print_cancelled';

    private const string PRINT_FAILED = 'print_failed';

    private const string PROGRESS_CHANGED = 'progress_changed';

    private const string TEMPERATURE_CHANGED = 'temperature_changed';

    private const string LIGHT_CHANGED = 'light_changed';

    private const string HMS_CHANGED = 'hms_changed';

    private const string JOB_CHANGED = 'job_changed';

    private const string LAYER_CHANGED = 'layer_changed';

    private const string REMAINING_TIME_CHANGED = 'remaining_time_changed';

    private const string FILE_PREPARATION_PROGRESS_CHANGED = 'file_preparation_progress_changed';

    /**
     * Следующий внутренний идентификатор подписки.
     */
    private int $nextSubscriptionId = 1;

    /**
     * Зарегистрированные обработчики событий.
     *
     * @var array<string, array<int, Closure>>
     */
    private array $handlers = [];

    /**
     * Регистрирует обработчик изменения текущего задания печати.
     *
     * Событие вызывается, если изменилось само задание:
     *
     * - появился или исчез CurrentPrintJob;
     * - изменился taskId;
     * - изменился subtaskId;
     * - изменилось имя задания;
     * - изменилось имя файла;
     * - изменился тип печати.
     *
     * Изменение прогресса, слоя или оставшегося времени не считается
     * сменой задания и обрабатывается отдельными событиями.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *        Обработчик нового и предыдущего снимков.
     *
     * @return EventSubscription
     */
    public function onJobChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::JOB_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик внутреннего события.
     *
     * @param string  $event   Имя события.
     * @param Closure $handler Обработчик события.
     *
     * @return EventSubscription
     */
    private function subscribe(
        string $event,
        Closure $handler,
    ): EventSubscription {
        $subscriptionId = $this->nextSubscriptionId++;

        $this->handlers[$event][$subscriptionId] = $handler;

        return new EventSubscription(
            canceller: function () use (
                $event,
                $subscriptionId,
            ): void {
                unset($this->handlers[$event][$subscriptionId]);

                if (($this->handlers[$event] ?? []) === []) {
                    unset($this->handlers[$event]);
                }
            },
        );
    }

    /**
     * Регистрирует обработчик изменения текущего слоя.
     *
     * Событие вызывается при изменении currentLayer или totalLayers.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onLayerChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::LAYER_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения оставшегося времени печати.
     *
     * Значение передаётся принтером в минутах.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onRemainingTimeChanged(
        Closure $handler,
    ): EventSubscription {
        return $this->subscribe(
            event: self::REMAINING_TIME_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения прогресса подготовки файла.
     *
     * Событие относится к полю gcode_file_prepare_percent и не связано
     * с основным прогрессом выполнения печати.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onFilePreparationProgressChanged(
        Closure $handler,
    ): EventSubscription {
        return $this->subscribe(
            event: self::FILE_PREPARATION_PROGRESS_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик любого изменения состояния G-code.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *        Обработчик нового и предыдущего снимков.
     *
     * @return EventSubscription
     */
    public function onStateChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::STATE_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик завершения первичной синхронизации.
     *
     * Событие вызывается один раз при переходе состояния из неполного
     * в синхронизированное.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onSynchronized(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::SYNCHRONIZED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик начала печати.
     *
     * Событие вызывается при переходе в RUNNING из состояния,
     * отличного от PAUSE и RUNNING.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintStarted(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_STARTED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик постановки печати на паузу.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintPaused(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_PAUSED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик продолжения печати после паузы.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintResumed(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_RESUMED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик успешного завершения печати.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintFinished(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_FINISHED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик предполагаемой ручной отмены печати.
     *
     * Определение отмены является эвристическим, поскольку протокол
     * использует FAILED и для отмены, и для реальной ошибки.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintCancelled(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_CANCELLED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик неуспешного завершения печати.
     *
     * Событие не вызывается, если состояние FAILED похоже на ручную отмену.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onPrintFailed(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PRINT_FAILED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения прогресса печати.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onProgressChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::PROGRESS_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения температур.
     *
     * Событие вызывается при изменении текущей или целевой температуры
     * стола, сопла либо температуры камеры.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onTemperatureChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::TEMPERATURE_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения состояния подсветки.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onLightChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::LIGHT_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Регистрирует обработчик изменения списка HMS.
     *
     * @param Closure(PrinterStateSnapshot, PrinterStateSnapshot): void $handler
     *
     * @return EventSubscription
     */
    public function onHmsChanged(Closure $handler): EventSubscription
    {
        return $this->subscribe(
            event: self::HMS_CHANGED,
            handler: $handler,
        );
    }

    /**
     * Сравнивает два снимка и вызывает соответствующие обработчики.
     *
     * Метод предназначен для внутреннего использования BambuClient.
     *
     * @param PrinterStateSnapshot $previous Состояние до обновления.
     * @param PrinterStateSnapshot $current  Состояние после обновления.
     */
    public function dispatch(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): void {
        if (
            !$previous->synchronized
            && $current->synchronized
        ) {
            $this->emit(
                event: self::SYNCHRONIZED,
                previous: $previous,
                current: $current,
            );
        }

        /*
         * Изменения, полученные во время первичной синхронизации,
         * не считаются пользовательскими событиями.
         */
        if (!$previous->synchronized) {
            return;
        }

        $previousState = $previous->gcodeState();
        $currentState = $current->gcodeState();

        if ($previousState !== $currentState) {
            $this->emit(
                event: self::STATE_CHANGED,
                previous: $previous,
                current: $current,
            );

            if (
                $currentState === GcodeState::RUNNING
                && $previousState === GcodeState::PAUSE
            ) {
                $this->emit(
                    event: self::PRINT_RESUMED,
                    previous: $previous,
                    current: $current,
                );
            } elseif (
                $currentState === GcodeState::RUNNING
                && $previousState !== GcodeState::RUNNING
            ) {
                $this->emit(
                    event: self::PRINT_STARTED,
                    previous: $previous,
                    current: $current,
                );
            }

            if (
                $previousState === GcodeState::RUNNING
                && $currentState === GcodeState::PAUSE
            ) {
                $this->emit(
                    event: self::PRINT_PAUSED,
                    previous: $previous,
                    current: $current,
                );
            }

            if ($currentState === GcodeState::FINISH) {
                $this->emit(
                    event: self::PRINT_FINISHED,
                    previous: $previous,
                    current: $current,
                );
            }

            if ($currentState === GcodeState::FAILED) {
                $this->emit(
                    event: $current->appearsCancelled()
                        ? self::PRINT_CANCELLED
                        : self::PRINT_FAILED,
                    previous: $previous,
                    current: $current,
                );
            }
        }

        if ($this->jobChanged($previous, $current)) {
            $this->emit(
                event: self::JOB_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($this->layerChanged($previous, $current)) {
            $this->emit(
                event: self::LAYER_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($this->remainingTimeChanged($previous, $current)) {
            $this->emit(
                event: self::REMAINING_TIME_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($this->filePreparationProgressChanged($previous, $current)) {
            $this->emit(
                event: self::FILE_PREPARATION_PROGRESS_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($previous->status->progress !== $current->status->progress) {
            $this->emit(
                event: self::PROGRESS_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($this->temperatureChanged($previous, $current)) {
            $this->emit(
                event: self::TEMPERATURE_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if ($previous->lightState !== $current->lightState) {
            $this->emit(
                event: self::LIGHT_CHANGED,
                previous: $previous,
                current: $current,
            );
        }

        if (
            $this->hmsFingerprint($previous->hmsMessages)
            !== $this->hmsFingerprint($current->hmsMessages)
        ) {
            $this->emit(
                event: self::HMS_CHANGED,
                previous: $previous,
                current: $current,
            );
        }
    }

    /**
     * Вызывает обработчики указанного события.
     *
     * Сначала передаётся новое состояние, затем предыдущее.
     *
     * @param string               $event    Имя события.
     * @param PrinterStateSnapshot $previous Предыдущее состояние.
     * @param PrinterStateSnapshot $current  Новое состояние.
     */
    private function emit(
        string $event,
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): void {
        foreach ($this->handlers[$event] ?? [] as $handler) {
            $handler($current, $previous);
        }
    }

    /**
     * Проверяет, изменилось ли текущее задание печати.
     *
     * Динамические показатели задания, такие как прогресс, слой,
     * оставшееся время и этап, намеренно не участвуют в сравнении.
     *
     * @param PrinterStateSnapshot $previous Предыдущий снимок.
     * @param PrinterStateSnapshot $current  Новый снимок.
     *
     * @return bool
     */
    private function jobChanged(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): bool {
        $previousJob = $previous->currentJob;
        $currentJob = $current->currentJob;

        if ($previousJob === null || $currentJob === null) {
            return $previousJob !== $currentJob;
        }

        return $previousJob->projectId !== $currentJob->projectId
            || $previousJob->profileId !== $currentJob->profileId
            || $previousJob->taskId !== $currentJob->taskId
            || $previousJob->subtaskId !== $currentJob->subtaskId
            || $previousJob->name !== $currentJob->name
            || $previousJob->fileName !== $currentJob->fileName
            || $previousJob->printType !== $currentJob->printType;
    }

    /**
     * Проверяет изменение текущего или общего количества слоёв.
     *
     * @param PrinterStateSnapshot $previous Предыдущий снимок.
     * @param PrinterStateSnapshot $current  Новый снимок.
     *
     * @return bool
     */
    private function layerChanged(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): bool {
        return $previous->currentJob?->currentLayer
            !== $current->currentJob?->currentLayer
            || $previous->currentJob?->totalLayers
            !== $current->currentJob?->totalLayers;
    }

    /**
     * Проверяет изменение оставшегося времени печати.
     *
     * @param PrinterStateSnapshot $previous Предыдущий снимок.
     * @param PrinterStateSnapshot $current  Новый снимок.
     *
     * @return bool
     */
    private function remainingTimeChanged(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): bool {
        return $previous->currentJob?->remainingMinutes
            !== $current->currentJob?->remainingMinutes;
    }

    /**
     * Проверяет изменение прогресса подготовки G-code файла.
     *
     * @param PrinterStateSnapshot $previous Предыдущий снимок.
     * @param PrinterStateSnapshot $current  Новый снимок.
     *
     * @return bool
     */
    private function filePreparationProgressChanged(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): bool {
        return $previous->currentJob?->filePrepareProgress
            !== $current->currentJob?->filePrepareProgress;
    }

    /**
     * Проверяет изменение температур между двумя снимками.
     *
     * @param PrinterStateSnapshot $previous Предыдущий снимок.
     * @param PrinterStateSnapshot $current  Новый снимок.
     *
     * @return bool
     */
    private function temperatureChanged(
        PrinterStateSnapshot $previous,
        PrinterStateSnapshot $current,
    ): bool {
        return $previous->status->bedTemperature
            !== $current->status->bedTemperature
            || $previous->status->bedTargetTemperature
            !== $current->status->bedTargetTemperature
            || $previous->status->nozzleTemperature
            !== $current->status->nozzleTemperature
            || $previous->status->nozzleTargetTemperature
            !== $current->status->nozzleTargetTemperature
            || $previous->status->chamberTemperature
            !== $current->status->chamberTemperature;
    }

    /**
     * Формирует стабильный отпечаток списка HMS.
     *
     * @param list<HmsMessage> $messages Сообщения HMS.
     *
     * @return string
     */
    private function hmsFingerprint(array $messages): string
    {
        $items = array_map(
            static fn(HmsMessage $message): array => [
                'identifier' => $message->identifier(),
                'level'      => $message->level->value,
                'raw'        => $message->raw,
            ],
            $messages,
        );

        return hash(
            'sha256',
            serialize($items),
        );
    }

    /**
     * Удаляет все зарегистрированные обработчики.
     */
    public function clear(): void
    {
        $this->handlers = [];
    }
}