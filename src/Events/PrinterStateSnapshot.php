<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Events;

use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Hms\DTO\HmsMessage;
use Hopex\BambuLab\Light\Enum\LightState;
use Hopex\BambuLab\Printer\DTO\CurrentPrintJob;
use Hopex\BambuLab\Printer\DTO\PrinterStatus;
use Hopex\BambuLab\Printer\PrinterState;

/**
 * Представляет неизменяемый снимок состояния принтера.
 *
 * Снимок создаётся до и после применения каждого MQTT-сообщения.
 * Сравнение двух снимков используется для определения событий.
 */
final readonly class PrinterStateSnapshot
{
    /**
     * Создаёт снимок состояния принтера.
     *
     * @param bool                 $initialized  Получено ли хотя бы одно сообщение.
     * @param bool                 $synchronized Получено ли полное базовое состояние.
     * @param PrinterStatus        $status       Основные показатели принтера.
     * @param CurrentPrintJob|null $currentJob   Текущее или последнее задание.
     * @param LightState|null      $lightState   Состояние подсветки.
     * @param int|null             $printError   Код ошибки печати.
     * @param list<HmsMessage>     $hmsMessages  Сообщения HMS.
     * @param float                $capturedAt   Время создания снимка.
     */
    public function __construct(
        public bool $initialized,
        public bool $synchronized,
        public PrinterStatus $status,
        public ?CurrentPrintJob $currentJob,
        public ?LightState $lightState,
        public ?int $printError,
        public array $hmsMessages,
        public float $capturedAt,
    ) {
    }

    /**
     * Создаёт снимок из текущего PrinterState.
     *
     * @param PrinterState $state Текущее состояние принтера.
     *
     * @return self
     */
    public static function fromState(PrinterState $state): self
    {
        return new self(
            initialized: $state->isInitialized(),
            synchronized: $state->isSynchronized(),
            status: $state->status(),
            currentJob: $state->currentJob(),
            lightState: $state->lightState(),
            printError: $state->printError(),
            hmsMessages: $state->hmsMessages(),
            capturedAt: microtime(true),
        );
    }

    /**
     * Проверяет, похоже ли состояние FAILED на ручную отмену.
     *
     * Протокол не передаёт отдельное состояние CANCELLED. Поэтому
     * используется сочетание FAILED, нулевого print_error и пустого HMS.
     *
     * @return bool
     */
    public function appearsCancelled(): bool
    {
        return $this->gcodeState() === GcodeState::FAILED
            && ($this->printError ?? 0) === 0
            && $this->hmsMessages === [];
    }

    /**
     * Возвращает текущее состояние выполнения G-code.
     *
     * @return GcodeState|null
     */
    public function gcodeState(): ?GcodeState
    {
        return $this->status->state;
    }
}