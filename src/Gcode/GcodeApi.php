<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Gcode;

use Closure;
use Hopex\BambuLab\Gcode\Exceptions\InvalidGcodeException;

/**
 * Предоставляет API отправки G-code команд принтеру.
 */
final readonly class GcodeApi
{
    /**
     * Создаёт API для отправки G-code команд.
     *
     * @param Closure(array<string, mixed>): bool $sender    Отправитель payload.
     * @param GcodeValidator                      $validator Валидатор G-code команд.
     */
    public function __construct(
        private Closure $sender,
        private GcodeValidator $validator,
    ) {
        //
    }

    /**
     * Отправляет готовый G-code блок без нормализации и валидации.
     *
     * Метод передаёт строку в payload без удаления пустых строк,
     * изменения пробелов и разбиения на отдельные команды.
     *
     * Завершающий перевод строки добавляется только в том случае,
     * если исходный блок его не содержит.
     *
     * Метод предназначен для заранее подготовленных G-code блоков,
     * проприетарных команд Bambu Lab и сценариев, где необходимо
     * сохранить исходное форматирование.
     *
     * Пустая строка не допускается.
     *
     * @param string $gcode Готовый G-code блок.
     *
     * @return bool true, если сообщение успешно передано транспорту.
     *
     * @throws InvalidGcodeException Если строка пуста.
     */
    public function sendRaw(string $gcode): bool
    {
        if (trim($gcode) === '') {
            throw InvalidGcodeException::emptyCommands();
        }

        if (!str_ends_with($gcode, "\n")) {
            $gcode .= "\n";
        }

        return ($this->sender)([
            'print' => [
                'sequence_id' => '0',
                'command'     => 'gcode_line',
                'param'       => $gcode,
            ],
        ]);
    }

    /**
     * Отправляет одну или несколько G-code команд.
     *
     * Массив команд объединяется символом переноса строки. Входная строка
     * также может содержать несколько строк.
     *
     * По умолчанию выполняется базовая проверка каждой команды. Проверку можно
     * отключить для проприетарных команд Bambu Lab, которые не соответствуют
     * стандартному синтаксису G-code.
     *
     * Возвращаемое значение подтверждает только передачу сообщения транспорту.
     * Оно не подтверждает выполнение команд принтером.
     *
     * @param string|list<string> $commands Одна команда или список команд.
     * @param bool                $validate Выполнить базовую проверку синтаксиса.
     *
     * @return bool true, если сообщение успешно передано транспорту.
     *
     * @throws InvalidGcodeException Если список пуст или команда не прошла
     *                               проверку синтаксиса.
     */
    public function send(
        string | array $commands,
        bool $validate = true,
    ): bool {
        $lines = $this->normalize($commands);

        if ($lines === []) {
            throw InvalidGcodeException::emptyCommands();
        }

        if ($validate) {
            foreach ($lines as $line) {
                if (!$this->validator->validate($line)) {
                    throw InvalidGcodeException::forCommand($line);
                }
            }
        }

        return ($this->sender)([
            'print' => [
                'sequence_id' => '0',
                'command'     => 'gcode_line',
                'param'       => implode("\n", $lines) . "\n",
            ],
        ]);
    }

    /**
     * Нормализует строку или массив G-code команд.
     *
     * Многострочные элементы разбиваются на отдельные команды. Пустые строки
     * удаляются, остальные значения очищаются от пробелов по краям.
     *
     * @param string|list<string> $commands Исходные команды.
     *
     * @return list<string> Нормализованный список команд.
     */
    private function normalize(string | array $commands): array
    {
        $items = is_string($commands)
            ? [$commands]
            : $commands;

        $lines = [];

        foreach ($items as $item) {
            $parts = preg_split('/\R/', $item);

            if ($parts === false) {
                continue;
            }

            foreach ($parts as $part) {
                $part = trim($part);

                if ($part === '') {
                    continue;
                }

                $lines[] = $part;
            }
        }

        return $lines;
    }
}