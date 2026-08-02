<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Printer;

use Hopex\BambuLab\Firmware\DTO\FirmwareModule;
use Hopex\BambuLab\Firmware\DTO\FirmwareUpgradeState;
use Hopex\BambuLab\Gcode\Enum\GcodeState;
use Hopex\BambuLab\Hms\DTO\HmsMessage;
use Hopex\BambuLab\Light\Enum\LightState;
use Hopex\BambuLab\Printer\DTO\CurrentPrintJob;
use Hopex\BambuLab\Printer\DTO\PrinterStatus;

/**
 * Хранит и предоставляет текущее состояние принтера.
 *
 * Принтер может отправлять как полный снимок состояния, так и частичные
 * обновления. Полученные сообщения последовательно объединяются внутри
 * этого объекта.
 */
final class PrinterState
{
    /**
     * Текущее накопленное состояние принтера.
     *
     * @var array<string, mixed>
     */
    private array $data = [];

    /**
     * Возвращает типизированный снимок текущего или последнего
     * задания печати.
     *
     * Метод возвращает null, если принтер не передал ни имени задания,
     * ни файла, ни значимых идентификаторов задания.
     *
     * Состояние FAILED может сохраняться после ручной отмены. В таком случае
     * принтер также может продолжать хранить данные последнего задания.
     *
     * @return CurrentPrintJob|null Снимок задания или null.
     */
    public function currentJob(): ?CurrentPrintJob
    {
        $projectId = $this->printIdentifier('project_id');
        $profileId = $this->printIdentifier('profile_id');
        $taskId = $this->printIdentifier('task_id');
        $subtaskId = $this->printIdentifier('subtask_id');
        $name = $this->printString('subtask_name');
        $fileName = $this->printString('gcode_file');

        if (
            $projectId === null
            && $profileId === null
            && $taskId === null
            && $subtaskId === null
            && $name === null
            && $fileName === null
        ) {
            return null;
        }

        return new CurrentPrintJob(
            state: $this->gcodeState(),
            projectId: $projectId,
            profileId: $profileId,
            taskId: $taskId,
            subtaskId: $subtaskId,
            name: $name,
            fileName: $fileName,
            printType: $this->printString('print_type'),
            progress: $this->progress(),
            remainingMinutes: $this->remainingMinutes(),
            currentLayer: $this->currentLayer(),
            totalLayers: $this->totalLayers(),
            stage: $this->printInt('mc_print_stage'),
            subStage: $this->printInt('mc_print_sub_stage'),
            lineNumber: $this->printInt('mc_print_line_number'),
            filePrepareProgress: $this->printInt(
                'gcode_file_prepare_percent',
            ),
        );
    }

    /**
     * Возвращает идентификатор из секции print.
     *
     * Принтер часто использует строку "0" при отсутствии реального
     * идентификатора. Такое значение преобразуется в null.
     *
     * Числовые идентификаторы преобразуются в строки.
     *
     * @param string $key Имя поля.
     *
     * @return string|null Идентификатор или null.
     */
    private function printIdentifier(string $key): ?string
    {
        $value = $this->printValue($key);

        if (is_int($value)) {
            $value = (string)$value;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '' || $value === '0') {
            return null;
        }

        return $value;
    }

    /**
     * Возвращает необработанное значение из секции print.
     *
     * @param string $key Имя поля.
     *
     * @return mixed Значение поля или null.
     */
    private function printValue(string $key): mixed
    {
        return $this->get("print.$key");
    }

    /**
     * Возвращает значение по пути с точечной нотацией.
     *
     * Примеры:
     *
     * - print.mc_percent
     * - print.ipcam.timelapse
     * - info.module
     *
     * @param string $path    Путь к значению через точку.
     * @param mixed  $default Значение при отсутствии пути.
     *
     * @return mixed Найденное значение либо значение по умолчанию.
     */
    public function get(string $path, mixed $default = null): mixed
    {
        $segments = $this->pathSegments($path);

        if ($segments === []) {
            return $default;
        }

        $value = $this->data;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * Разбивает путь с точечной нотацией на отдельные сегменты.
     *
     * Пустые сегменты исключаются.
     *
     * @param string $path Путь к значению.
     *
     * @return list<string> Сегменты пути.
     */
    private function pathSegments(string $path): array
    {
        return array_values(
            array_filter(
                explode('.', $path),
                static fn(string $segment): bool => $segment !== '',
            ),
        );
    }

    /**
     * Возвращает непустую строку из секции print.
     *
     * @param string $key Имя поля.
     *
     * @return string|null Строковое значение или null.
     */
    private function printString(string $key): ?string
    {
        $value = $this->printValue($key);

        return is_string($value) && $value !== ''
            ? $value
            : null;
    }

    /**
     * Возвращает текущее состояние выполнения G-code.
     *
     * @return GcodeState|null Состояние печати или null, если значение
     *                         отсутствует либо не поддерживается SDK.
     */
    public function gcodeState(): ?GcodeState
    {
        return GcodeState::tryFromPrinterValue(
            $this->printValue('gcode_state'),
        );
    }

    /**
     * Возвращает прогресс текущей печати в процентах.
     *
     * @return int|null Значение от 0 до 100 или null.
     */
    public function progress(): ?int
    {
        return $this->printInt('mc_percent');
    }

    /**
     * Возвращает целочисленное значение из секции print.
     *
     * Float и числовые строки автоматически преобразуются в int.
     *
     * @param string $key Имя поля.
     *
     * @return int|null Преобразованное значение или null.
     */
    private function printInt(string $key): ?int
    {
        $value = $this->printValue($key);

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int)$value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (int)$value;
        }

        return null;
    }

    /**
     * Возвращает примерное оставшееся время печати.
     *
     * @return int|null Количество минут или null.
     */
    public function remainingMinutes(): ?int
    {
        return $this->printInt('mc_remaining_time');
    }

    /**
     * Возвращает номер текущего печатаемого слоя.
     *
     * @return int|null Номер слоя или null.
     */
    public function currentLayer(): ?int
    {
        return $this->printInt('layer_num');
    }

    /**
     * Возвращает общее количество слоёв в текущем задании.
     *
     * @return int|null Количество слоёв или null.
     */
    public function totalLayers(): ?int
    {
        return $this->printInt('total_layer_num');
    }

    /**
     * Проверяет наличие встроенной камеры.
     *
     * Значение определяется по полю print.ipcam.ipcam_dev.
     *
     * @return bool|null true, если камера доступна;
     *                   false, если камера отсутствует;
     *                   null, если данные ещё не получены.
     */
    public function cameraAvailable(): ?bool
    {
        $value = $this->get('print.ipcam.ipcam_dev');

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return match ($value) {
                0       => false,
                1       => true,
                default => null,
            };
        }

        if (!is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            '0', 'false', 'disable', 'disabled', 'off' => false,
            '1', 'true', 'enable', 'enabled', 'on'     => true,
            default                                    => null,
        };
    }

    /**
     * Возвращает текущее состояние обновления прошивки.
     *
     * Данные берутся из секции print.upgrade_state полного состояния
     * принтера.
     *
     * @return FirmwareUpgradeState|null Состояние обновления или null.
     */
    public function firmwareUpgradeState(): ?FirmwareUpgradeState
    {
        $state = $this->get('print.upgrade_state');

        if (!is_array($state)) {
            return null;
        }

        return FirmwareUpgradeState::fromArray($state);
    }

    /**
     * Возвращает режим жизненного цикла принтера.
     *
     * Значение берётся из поля print.lifecycle.
     *
     * @return string|null Режим жизненного цикла или null.
     */
    public function lifecycle(): ?string
    {
        return $this->printString('lifecycle');
    }

    /**
     * Обновляет текущее состояние принтера данными из нового сообщения.
     *
     * Ассоциативные массивы объединяются рекурсивно. Индексированные массивы
     * полностью заменяются новыми значениями.
     *
     * @param array<string, mixed> $payload Данные, полученные от принтера.
     */
    public function update(array $payload): void
    {
        $this->data = $this->mergeRecursive(
            current: $this->data,
            incoming: $payload,
        );
    }

    /**
     * Рекурсивно объединяет текущее состояние с новыми данными.
     *
     * Ассоциативные массивы объединяются по ключам. Индексированные массивы
     * и скалярные значения полностью заменяются входящими значениями.
     *
     * @param array<string, mixed> $current  Текущее состояние.
     * @param array<string, mixed> $incoming Новые данные.
     *
     * @return array<string, mixed> Объединённое состояние.
     */
    private function mergeRecursive(array $current, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            if (
                isset($current[$key])
                && is_array($current[$key])
                && is_array($value)
                && !array_is_list($current[$key])
                && !array_is_list($value)
            ) {
                $current[$key] = $this->mergeRecursive(
                    current: $current[$key],
                    incoming: $value,
                );

                continue;
            }

            $current[$key] = $value;
        }

        return $current;
    }

    /**
     * Возвращает полное накопленное состояние принтера без преобразования.
     *
     * @return array<string, mixed>
     */
    public function raw(): array
    {
        return $this->data;
    }

    /**
     * Полностью очищает накопленное состояние принтера.
     */
    public function clear(): void
    {
        $this->data = [];
    }

    /**
     * Проверяет, было ли получено хотя бы одно сообщение от принтера.
     *
     * @return bool true, если состояние содержит какие-либо данные.
     */
    public function isInitialized(): bool
    {
        return $this->data !== [];
    }

    /**
     * Проверяет, выполняется ли печать.
     *
     * @return bool
     */
    public function isPrinting(): bool
    {
        return $this->gcodeState() === GcodeState::RUNNING;
    }

    /**
     * Проверяет, приостановлена ли печать.
     *
     * @return bool
     */
    public function isPaused(): bool
    {
        return $this->gcodeState() === GcodeState::PAUSE;
    }

    /**
     * Проверяет, завершилась ли печать успешно.
     *
     * @return bool
     */
    public function isFinished(): bool
    {
        return $this->gcodeState() === GcodeState::FINISH;
    }

    /**
     * Проверяет, похоже ли завершение задания на ручную отмену.
     *
     * Протокол не предоставляет отдельного надёжного состояния CANCELLED.
     * Поэтому метод использует сочетание FAILED, нулевого print_error
     * и отсутствия сообщений HMS.
     *
     * @return bool
     */
    public function appearsCancelled(): bool
    {
        return $this->isFailed()
            && ($this->printError() ?? 0) === 0
            && !$this->hasHmsMessages();
    }

    /**
     * Проверяет, завершилось ли задание неуспешно.
     *
     * Состояние FAILED может означать как ручную отмену, так и реальную ошибку.
     *
     * @return bool
     */
    public function isFailed(): bool
    {
        return $this->gcodeState() === GcodeState::FAILED;
    }

    /**
     * Возвращает текущий код ошибки печати.
     *
     * Значение 0 обычно означает отсутствие ошибки.
     *
     * @return int|null Код ошибки или null.
     */
    public function printError(): ?int
    {
        return $this->printInt('print_error');
    }

    /**
     * Проверяет наличие любых сообщений HMS.
     *
     * @return bool
     */
    public function hasHmsMessages(): bool
    {
        return $this->hmsMessages() !== [];
    }

    /**
     * Возвращает текущие сообщения системы HMS.
     *
     * Данные берутся из массива print.hms. Некорректные элементы
     * исключаются из результата.
     *
     * @return list<HmsMessage>
     */
    public function hmsMessages(): array
    {
        $messages = $this->get('print.hms', []);

        if (!is_array($messages) || !array_is_list($messages)) {
            return [];
        }

        $result = [];

        foreach ($messages as $message) {
            if (!is_array($message)) {
                continue;
            }

            $result[] = HmsMessage::fromArray($message);
        }

        return $result;
    }

    /**
     * Возвращает наличие подключённой системы AMS.
     *
     * В отличие от hasAms(), метод может вернуть null, если полное
     * состояние принтера ещё не получено.
     *
     * @return bool|null
     */
    public function amsAvailable(): ?bool
    {
        if (!$this->has('print.ams')) {
            return $this->isSynchronized()
                ? false
                : null;
        }

        return $this->hasAms();
    }

    /**
     * Проверяет наличие значения по пути с точечной нотацией.
     *
     * В отличие от get(), корректно определяет наличие поля, даже если
     * его значение равно null.
     *
     * @param string $path Путь к значению через точку.
     *
     * @return bool true, если путь существует.
     */
    public function has(string $path): bool
    {
        $segments = $this->pathSegments($path);

        if ($segments === []) {
            return false;
        }

        $value = $this->data;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return false;
            }

            $value = $value[$segment];
        }

        return true;
    }

    /**
     * Проверяет, получен ли базовый снимок состояния принтера.
     *
     * Обычные push_status могут содержать только изменившиеся поля, поэтому
     * одного наличия секции print недостаточно.
     *
     * @return bool true, если получены основные поля состояния.
     */
    public function isSynchronized(): bool
    {
        return $this->has('print.gcode_state')
            && $this->has('print.nozzle_temper')
            && $this->has('print.bed_temper')
            && $this->has('print.mc_percent')
            && $this->has('print.mc_remaining_time');
    }

    /**
     * Проверяет наличие подключённой системы AMS.
     *
     * Сначала проверяется список устройств print.ams.ams. Если список пуст,
     * дополнительно проверяется битовая маска print.ams.ams_exist_bits.
     *
     * @return bool true, если обнаружено хотя бы одно устройство AMS.
     */
    public function hasAms(): bool
    {
        $units = $this->get('print.ams.ams', []);

        if (is_array($units) && $units !== []) {
            return true;
        }

        $existBits = $this->get('print.ams.ams_exist_bits');

        if (is_int($existBits)) {
            return $existBits !== 0;
        }

        if (is_string($existBits) && is_numeric($existBits)) {
            return (int)$existBits !== 0;
        }

        return false;
    }

    /**
     * Возвращает наличие дополнительного бокового вентилятора.
     *
     * Возможность определяется по наличию поля print.big_fan1_speed
     * в полном состоянии принтера.
     *
     * @return bool|null
     */
    public function auxiliaryFanAvailable(): ?bool
    {
        if ($this->has('print.big_fan1_speed')) {
            return true;
        }

        return $this->isSynchronized()
            ? false
            : null;
    }

    /**
     * Возвращает наличие вентилятора камеры.
     *
     * Возможность определяется по наличию поля print.big_fan2_speed
     * в полном состоянии принтера.
     *
     * @return bool|null
     */
    public function chamberFanAvailable(): ?bool
    {
        if ($this->has('print.big_fan2_speed')) {
            return true;
        }

        return $this->isSynchronized()
            ? false
            : null;
    }

    /**
     * Возвращает уровень сигнала Wi-Fi в формате принтера.
     *
     * Например: -52dBm.
     *
     * @return string|null Уровень сигнала или null.
     */
    public function wifiSignal(): ?string
    {
        return $this->printString('wifi_signal');
    }

    /**
     * Возвращает диаметр установленного сопла.
     *
     * Числовая строка, например "0.4", преобразуется во float.
     *
     * @return float|null Диаметр сопла в миллиметрах или null.
     */
    public function nozzleDiameter(): ?float
    {
        return $this->printFloat('nozzle_diameter');
    }

    /**
     * Возвращает число с плавающей точкой из секции print.
     *
     * Int и числовые строки автоматически преобразуются во float.
     *
     * @param string $key Имя поля.
     *
     * @return float|null Преобразованное значение или null.
     */
    private function printFloat(string $key): ?float
    {
        $value = $this->printValue($key);

        if (is_float($value) || is_int($value)) {
            return (float)$value;
        }

        if (is_string($value) && is_numeric($value)) {
            return (float)$value;
        }

        return null;
    }

    /**
     * Возвращает тип установленного сопла.
     *
     * Например: stainless_steel.
     *
     * @return string|null Тип сопла или null.
     */
    public function nozzleType(): ?string
    {
        return $this->printString('nozzle_type');
    }

    /**
     * Проверяет, доступна ли SD-карта принтера.
     *
     * @return bool|null true, если SD-карта доступна; false, если недоступна;
     *                   null, если принтер ещё не передал значение.
     */
    public function sdCardAvailable(): ?bool
    {
        return $this->printBool('sdcard');
    }

    /**
     * Возвращает логическое значение из секции print.
     *
     * Поддерживаются bool, числа 0 и 1, а также строки "0", "1",
     * "true" и "false".
     *
     * @param string $key Имя поля.
     *
     * @return bool|null Преобразованное значение или null.
     */
    private function printBool(string $key): ?bool
    {
        return $this->toBool(
            $this->printValue($key),
        );
    }

    /**
     * Преобразует поддерживаемое значение в bool.
     *
     * @param mixed $value Исходное значение.
     *
     * @return bool|null Преобразованное значение или null.
     */
    private function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return match ($value) {
                0       => false,
                1       => true,
                default => null,
            };
        }

        if (!is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            '0', 'false' => false,
            '1', 'true'  => true,
            default      => null,
        };
    }

    /**
     * Возвращает тип текущего задания или режима печати.
     *
     * Например: idle.
     *
     * @return string|null Тип печати или null.
     */
    public function printType(): ?string
    {
        return $this->printString('print_type');
    }

    /**
     * Возвращает номер текущего этапа процесса печати.
     *
     * Значение берётся из поля print.stg_cur.
     *
     * @return int|null Номер этапа или null.
     */
    public function currentStage(): ?int
    {
        return $this->printInt('stg_cur');
    }

    /**
     * Возвращает скорость основного вентилятора охлаждения модели.
     *
     * Принтер передаёт значение в поле cooling_fan_speed.
     *
     * @return int|null Скорость вентилятора или null.
     */
    public function coolingFanSpeed(): ?int
    {
        return $this->printInt('cooling_fan_speed');
    }

    /**
     * Возвращает скорость дополнительного бокового вентилятора.
     *
     * Принтер передаёт значение в поле big_fan1_speed.
     *
     * @return int|null Скорость вентилятора или null.
     */
    public function auxiliaryFanSpeed(): ?int
    {
        return $this->printInt('big_fan1_speed');
    }

    /**
     * Возвращает скорость вентилятора камеры принтера.
     *
     * Принтер передаёт значение в поле big_fan2_speed.
     *
     * @return int|null Скорость вентилятора или null.
     */
    public function chamberFanSpeed(): ?int
    {
        return $this->printInt('big_fan2_speed');
    }

    /**
     * Проверяет, включена ли запись таймлапса.
     *
     * Значение определяется по полю print.ipcam.timelapse.
     *
     * @return bool|null true, если таймлапс включён; false, если выключен;
     *                   null, если состояние неизвестно.
     */
    public function timelapseEnabled(): ?bool
    {
        return $this->enabledState(
            $this->get('print.ipcam.timelapse'),
        );
    }

    /**
     * Преобразует значение состояния enable или disable в bool.
     *
     * Дополнительно поддерживаются обычные логические значения.
     *
     * @param mixed $value Исходное значение.
     *
     * @return bool|null Преобразованное значение или null.
     */
    private function enabledState(mixed $value): ?bool
    {
        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                'enable', 'enabled', 'on'    => true,
                'disable', 'disabled', 'off' => false,
                default                      => $this->toBool($value),
            };
        }

        return $this->toBool($value);
    }

    /**
     * Проверяет, включена ли запись видео встроенной камерой.
     *
     * Значение определяется по полю print.ipcam.ipcam_record.
     *
     * @return bool|null true, если запись включена; false, если выключена;
     *                   null, если состояние неизвестно.
     */
    public function cameraRecordingEnabled(): ?bool
    {
        return $this->enabledState(
            $this->get('print.ipcam.ipcam_record'),
        );
    }

    /**
     * Возвращает состояние первого источника подсветки.
     *
     * @return LightState|null Состояние подсветки или null.
     */
    public function lightState(): ?LightState
    {
        $reports = $this->get('print.lights_report');

        if (!is_array($reports) || $reports === []) {
            return null;
        }

        $light = $reports[0] ?? null;

        if (!is_array($light)) {
            return null;
        }

        return LightState::tryFromPrinterValue(
            $light['mode'] ?? null,
        );
    }

    /**
     * Возвращает версию прошивки основного OTA-модуля.
     *
     * Если OTA-модуль отсутствует, возвращается первая доступная
     * программная версия.
     *
     * @return string|null
     */
    public function firmwareVersion(): ?string
    {
        $modules = $this->firmwareModules();

        foreach ($modules as $module) {
            if ($module->isOta()) {
                return $module->softwareVersion;
            }
        }

        foreach ($modules as $module) {
            if ($module->softwareVersion !== null) {
                return $module->softwareVersion;
            }
        }

        return null;
    }

    /**
     * Возвращает список программных и аппаратных модулей принтера.
     *
     * Данные берутся из массива info.module, полученного после команды
     * get_version.
     *
     * Некорректные элементы исключаются.
     *
     * @return list<FirmwareModule>
     */
    public function firmwareModules(): array
    {
        $modules = $this->get('info.module', []);

        if (!is_array($modules) || !array_is_list($modules)) {
            return [];
        }

        $result = [];

        foreach ($modules as $module) {
            if (!is_array($module)) {
                continue;
            }

            $result[] = FirmwareModule::fromArray($module);
        }

        return $result;
    }

    /**
     * Возвращает историю или список доступных прошивок.
     *
     * @return list<array<string, mixed>> Список записей о прошивках.
     */
    public function firmwareHistory(): array
    {
        $history = $this->get('upgrade.firmware_optional', []);

        if (!is_array($history) || !array_is_list($history)) {
            return [];
        }

        return array_values(
            array_filter(
                $history,
                static fn(mixed $item): bool => is_array($item),
            ),
        );
    }

    /**
     * Создаёт типизированный снимок основных показателей принтера.
     *
     * @return PrinterStatus Основные показатели принтера.
     */
    public function status(): PrinterStatus
    {
        return new PrinterStatus(
            state: $this->gcodeState(),
            progress: $this->progress(),
            remainingMinutes: $this->remainingMinutes(),
            currentLayer: $this->currentLayer(),
            totalLayers: $this->totalLayers(),
            bedTemperature: $this->bedTemperature(),
            bedTargetTemperature: $this->bedTargetTemperature(),
            nozzleTemperature: $this->nozzleTemperature(),
            nozzleTargetTemperature: $this->nozzleTargetTemperature(),
            chamberTemperature: $this->chamberTemperature(),
            printSpeed: $this->printSpeed(),
            fileName: $this->fileName(),
            sequenceId: $this->sequenceId(),
        );
    }

    /**
     * Возвращает текущую температуру печатного стола.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function bedTemperature(): ?float
    {
        return $this->printFloat('bed_temper');
    }

    /**
     * Возвращает целевую температуру печатного стола.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function bedTargetTemperature(): ?float
    {
        return $this->printFloat('bed_target_temper');
    }

    /**
     * Возвращает текущую температуру сопла.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function nozzleTemperature(): ?float
    {
        return $this->printFloat('nozzle_temper');
    }

    /**
     * Возвращает целевую температуру сопла.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function nozzleTargetTemperature(): ?float
    {
        return $this->printFloat('nozzle_target_temper');
    }

    /**
     * Возвращает текущую температуру камеры принтера.
     *
     * @return float|null Температура в градусах Цельсия или null.
     */
    public function chamberTemperature(): ?float
    {
        return $this->printFloat('chamber_temper');
    }

    /**
     * Возвращает текущий коэффициент скорости печати.
     *
     * Стандартное значение 100 соответствует обычной скорости печати.
     *
     * @return int|null Коэффициент скорости или null.
     */
    public function printSpeed(): ?int
    {
        return $this->printInt('spd_mag');
    }

    /**
     * Возвращает имя G-code файла текущего задания.
     *
     * @return string|null Имя файла или null, если файл не выбран.
     */
    public function fileName(): ?string
    {
        return $this->printString('gcode_file');
    }

    /**
     * Возвращает идентификатор последовательности последнего отчёта.
     *
     * Целочисленное значение автоматически преобразуется в строку.
     *
     * @return string|null Идентификатор последовательности или null.
     */
    public function sequenceId(): ?string
    {
        $value = $this->printValue('sequence_id');

        if (is_string($value)) {
            return $value;
        }

        if (is_int($value)) {
            return (string)$value;
        }

        return null;
    }
}