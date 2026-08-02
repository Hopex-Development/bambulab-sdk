<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer\DTO;

use InvalidArgumentException;

/**
 * Описывает параметры запуска задания печати.
 */
final readonly class PrintJobOptions
{
    /**
     * Создаёт задание печати.
     *
     * @param string     $filename             Имя файла на принтере.
     * @param int|string $plate                Номер пластины либо путь к G-code внутри 3MF.
     * @param bool       $useAms               Использовать систему AMS.
     * @param list<int>  $amsMapping           Соответствие материалов слотам AMS.
     * @param list<int>  $skipObjects          Идентификаторы пропускаемых объектов.
     * @param bool       $bedLeveling          Выполнить выравнивание стола.
     * @param bool       $flowCalibration      Выполнить калибровку потока.
     * @param bool       $vibrationCalibration Выполнить калибровку вибраций.
     * @param bool       $layerInspection      Использовать проверку слоёв.
     * @param bool       $timelapse            Записывать таймлапс.
     */
    public function __construct(
        public string $filename,
        public int | string $plate = 1,
        public bool $useAms = true,
        public array $amsMapping = [0],
        public array $skipObjects = [],
        public bool $bedLeveling = true,
        public bool $flowCalibration = true,
        public bool $vibrationCalibration = true,
        public bool $layerInspection = false,
        public bool $timelapse = false,
    ) {
        if (trim($this->filename) === '') {
            throw new InvalidArgumentException(
                'Print filename cannot be empty.',
            );
        }

        if (is_int($this->plate) && $this->plate < 1) {
            throw new InvalidArgumentException(
                'Plate number must be greater than zero.',
            );
        }

        if (is_string($this->plate) && trim($this->plate) === '') {
            throw new InvalidArgumentException(
                'Plate path cannot be empty.',
            );
        }

        foreach ($this->amsMapping as $slot) {
            if ($slot < 0) {
                throw new InvalidArgumentException(
                    'AMS mapping values cannot be negative.',
                );
            }
        }

        foreach ($this->skipObjects as $objectId) {
            if ($objectId < 0) {
                throw new InvalidArgumentException(
                    'Skipped object identifiers cannot be negative.',
                );
            }
        }
    }

    /**
     * Возвращает путь к G-code выбранной пластины.
     *
     * Для числового значения формируется путь Metadata/plate_N.gcode.
     * Строковое значение используется без изменений.
     *
     * @return string Путь к G-code внутри файла.
     */
    public function platePath(): string
    {
        if (is_int($this->plate)) {
            return sprintf(
                'Metadata/plate_%d.gcode',
                $this->plate,
            );
        }

        return $this->plate;
    }
}