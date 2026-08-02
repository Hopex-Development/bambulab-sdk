<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Gcode;

/**
 * Проверяет базовый синтаксис G-code команд.
 *
 * Валидатор предназначен для стандартных команд, начинающихся с G или M.
 * Проприетарные команды Bambu Lab могут не соответствовать этим правилам.
 * Для их отправки проверку можно отключить в GcodeApi::send().
 */
final class GcodeValidator
{
    /**
     * Проверяет одну G-code команду.
     *
     * Комментарий после символа ";" не учитывается. Команда должна начинаться
     * с буквы G или M и числового кода.
     *
     * Примеры допустимых команд:
     *
     * - G28
     * - G0 Z100
     * - M106 P1 S128
     * - M140 S60
     *
     * @param string $command Проверяемая команда.
     *
     * @return bool true, если команда соответствует базовому синтаксису.
     */
    public function validate(string $command): bool
    {
        $command = $this->removeComment($command);

        if ($command === '') {
            return false;
        }

        $tokens = preg_split('/\s+/', $command);

        if ($tokens === false || $tokens === []) {
            return false;
        }

        $instruction = array_shift($tokens);

        if (
            !is_string($instruction)
            || preg_match('/^[GM]\d+$/i', $instruction) !== 1
        ) {
            return false;
        }

        return array_all($tokens, fn($token) => preg_match('/^[A-Z]-?\d+(?:\.\d+)?$/i', $token) === 1);
    }

    /**
     * Удаляет комментарий и лишние пробелы из G-code команды.
     *
     * @param string $command Исходная команда.
     *
     * @return string Очищенная команда.
     */
    private function removeComment(string $command): string
    {
        $command = explode(';', $command, 2)[0];

        return trim($command);
    }
}