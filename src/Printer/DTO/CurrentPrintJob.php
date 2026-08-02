<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\DTO;

use Hopex\BambuLab\Gcode\Enum\GcodeState;

/**
 * Представляет типизированный снимок текущего или последнего
 * задания печати.
 *
 * Объект создаётся на основании накопленного PrinterState и не отправляет
 * команды принтеру.
 *
 * Некоторые поля могут отсутствовать в зависимости от состояния принтера,
 * модели, версии прошивки и способа запуска печати.
 */
final readonly class CurrentPrintJob
{
    /**
     * Создаёт снимок задания печати.
     *
     * @param GcodeState|null $state               Текущее состояние выполнения G-code.
     * @param string|null     $projectId           Идентификатор проекта.
     * @param string|null     $profileId           Идентификатор профиля печати.
     * @param string|null     $taskId              Идентификатор задания.
     * @param string|null     $subtaskId           Идентификатор подзадания.
     * @param string|null     $name                Название задания или модели.
     * @param string|null     $fileName            Имя G-code файла.
     * @param string|null     $printType           Тип или источник печати.
     * @param int|null        $progress            Прогресс печати в процентах.
     * @param int|null        $remainingMinutes    Оставшееся время в минутах.
     * @param int|null        $currentLayer        Номер текущего слоя.
     * @param int|null        $totalLayers         Общее количество слоёв.
     * @param int|null        $stage               Текущий этап печати.
     * @param int|null        $subStage            Текущий внутренний подэтап.
     * @param int|null        $lineNumber          Номер текущей строки G-code.
     * @param int|null        $filePrepareProgress Прогресс подготовки файла.
     */
    public function __construct(
        public ?GcodeState $state,
        public ?string $projectId,
        public ?string $profileId,
        public ?string $taskId,
        public ?string $subtaskId,
        public ?string $name,
        public ?string $fileName,
        public ?string $printType,
        public ?int $progress,
        public ?int $remainingMinutes,
        public ?int $currentLayer,
        public ?int $totalLayers,
        public ?int $stage,
        public ?int $subStage,
        public ?int $lineNumber,
        public ?int $filePrepareProgress,
    ) {
    }

    /**
     * Проверяет, выполняется ли задание.
     *
     * @return bool
     */
    public function isRunning(): bool
    {
        return $this->state === GcodeState::RUNNING;
    }

    /**
     * Проверяет, находится ли задание на паузе.
     *
     * @return bool
     */
    public function isPaused(): bool
    {
        return $this->state === GcodeState::PAUSE;
    }

    /**
     * Проверяет, выполняется ли подготовка задания.
     *
     * @return bool
     */
    public function isPreparing(): bool
    {
        return $this->state === GcodeState::PREPARE;
    }

    /**
     * Проверяет, завершилось ли задание успешно.
     *
     * @return bool
     */
    public function isFinished(): bool
    {
        return $this->state === GcodeState::FINISH;
    }

    /**
     * Проверяет, завершилось ли задание неуспешно.
     *
     * FAILED может означать как реальную ошибку, так и ручную отмену.
     *
     * @return bool
     */
    public function isFailed(): bool
    {
        return $this->state === GcodeState::FAILED;
    }

    /**
     * Проверяет, активно ли задание в данный момент.
     *
     * Активными считаются подготовка, печать и пауза.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return in_array(
            $this->state,
            [
                GcodeState::PREPARE,
                GcodeState::RUNNING,
                GcodeState::PAUSE,
            ],
            true,
        );
    }

    /**
     * Проверяет, известен ли идентификатор задания.
     *
     * Строковое значение "0" считается отсутствующим идентификатором,
     * поскольку принтер использует его при отсутствии активного задания.
     *
     * @return bool
     */
    public function hasTaskId(): bool
    {
        return $this->taskId !== null
            && $this->taskId !== '0';
    }

    /**
     * Проверяет, известно ли имя файла задания.
     *
     * @return bool
     */
    public function hasFile(): bool
    {
        return $this->fileName !== null;
    }
}