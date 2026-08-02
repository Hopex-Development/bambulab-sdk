<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer;

use Closure;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Printer\DTO\PrintJobOptions;

final readonly class PrinterApi
{
    /**
     * Создаёт API управления печатью.
     *
     * @param Closure(array<string, mixed>): bool $sender        Отправитель команд принтеру.
     * @param Closure(): ?GcodeState              $stateResolver Получатель текущего состояния печати.
     */
    public function __construct(
        private Closure $sender,
        private Closure $stateResolver,
    ) {
    }

    /**
     * Приостанавливает текущую печать.
     *
     * Если печать уже находится на паузе, команда повторно не отправляется.
     *
     * @return bool true, если команда успешно отправлена либо принтер уже
     *              находится в состоянии паузы.
     */
    public function pause(): bool
    {
        if (($this->stateResolver)() === GcodeState::PAUSE) {
            return true;
        }

        return $this->sendPrintCommand('pause');
    }

    /**
     * Отправляет команду управления печатью.
     *
     * @param string $command Имя команды протокола принтера.
     *
     * @return bool true, если команда успешно отправлена.
     */
    private function sendPrintCommand(string $command): bool
    {
        return ($this->sender)([
            'print' => [
                'command' => $command,
            ],
        ]);
    }

    /**
     * Возобновляет выполнение приостановленной печати.
     *
     * Если печать уже выполняется, команда повторно не отправляется.
     *
     * @return bool true, если команда успешно отправлена либо печать уже
     *              выполняется.
     */
    public function resume(): bool
    {
        if (($this->stateResolver)() === GcodeState::RUNNING) {
            return true;
        }

        return $this->sendPrintCommand('resume');
    }

    /**
     * Останавливает текущую печать.
     *
     * @return bool true, если команда успешно отправлена.
     */
    public function stop(): bool
    {
        return $this->sendPrintCommand('stop');
    }

    /**
     * Запускает печать ранее загруженного файла.
     *
     * Файл должен уже находиться на файловом сервере принтера. Для его
     * предварительной загрузки используется FilesApi::upload().
     *
     * Возвращаемое значение подтверждает только отправку команды.
     * Фактический запуск необходимо проверять через PrinterState.
     *
     * @param PrintJobOptions $job Параметры задания печати.
     *
     * @return bool true, если команда передана транспорту.
     */
    public function start(PrintJobOptions $job): bool
    {
        return ($this->sender)([
            'print' => [
                'sequence_id'    => '10000000',
                'command'        => 'project_file',
                'param'          => $job->platePath(),
                'file'           => $job->filename,
                'url'            => sprintf(
                    'ftp:///%s',
                    ltrim($job->filename, '/'),
                ),
                'bed_leveling'   => $job->bedLeveling,
                'flow_cali'      => $job->flowCalibration,
                'vibration_cali' => $job->vibrationCalibration,
                'layer_inspect'  => $job->layerInspection,
                'timelapse'      => $job->timelapse,
                'use_ams'        => $job->useAms,
                'ams_mapping'    => $job->amsMapping,
                'skip_objects'   => $job->skipObjects === []
                    ? null
                    : $job->skipObjects,
            ],
        ]);
    }

    /**
     * Выполняет первичную синхронизацию с принтером.
     *
     * Запросы состояния, версии и истории прошивок отправляются отдельно.
     *
     * @return bool true, если все запросы переданы транспорту.
     */
    public function synchronize(): bool
    {
        $stateSent = $this->requestFullState();
        $versionSent = $this->requestVersion();
        $historySent = $this->requestFirmwareHistory();

        return $stateSent
            && $versionSent
            && $historySent;
    }

    /**
     * Запрашивает полное текущее состояние принтера.
     *
     * @return bool true, если запрос успешно отправлен.
     */
    public function requestFullState(): bool
    {
        return ($this->sender)(
            $this->fullStatePayload(),
        );
    }

    /**
     * Формирует команду запроса полного состояния принтера.
     *
     * @return array<string, array<string, int|string>>
     */
    private function fullStatePayload(): array
    {
        return [
            'pushing' => [
                'sequence_id' => '1',
                'command'     => 'pushall',
                'version'     => 1,
                'push_target' => 1,
            ],
        ];
    }

    /**
     * Запрашивает информацию о версии прошивки принтера.
     *
     * @return bool true, если запрос успешно отправлен.
     */
    public function requestVersion(): bool
    {
        return ($this->sender)([
            'info' => [
                'sequence_id' => '2',
                'command'     => 'get_version',
            ],
        ]);
    }

    /**
     * Запрашивает историю или список доступных прошивок.
     *
     * @return bool true, если запрос успешно отправлен.
     */
    public function requestFirmwareHistory(): bool
    {
        return ($this->sender)([
            'upgrade' => [
                'sequence_id' => '3',
                'command'     => 'get_history',
            ],
        ]);
    }
}