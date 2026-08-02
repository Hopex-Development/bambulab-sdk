<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Firmware;

use Closure;
use Hopex\BambuLab\Firmware\DTO\FirmwareModule;
use Hopex\BambuLab\Firmware\DTO\FirmwareUpgradeState;

/**
 * Предоставляет информацию о прошивке принтера.
 *
 * API работает только с чтением и обновлением данных. Установка,
 * понижение версии и принудительное обновление прошивки намеренно
 * не поддерживаются первой версией SDK.
 */
final readonly class FirmwareApi
{
    /**
     * Создаёт API прошивки.
     *
     * @param Closure(): array<int, FirmwareModule> $modulesResolver
     *                                                                Получатель списка модулей.
     * @param Closure(): list<array<string, mixed>> $historyResolver
     *                                                                Получатель истории прошивок.
     * @param Closure(): ?FirmwareUpgradeState      $upgradeStateResolver
     *                                                                Получатель текущего состояния обновления.
     * @param Closure(): bool                       $versionRequester Отправитель запроса версий.
     * @param Closure(): bool                       $historyRequester Отправитель запроса истории.
     */
    public function __construct(
        private Closure $modulesResolver,
        private Closure $historyResolver,
        private Closure $upgradeStateResolver,
        private Closure $versionRequester,
        private Closure $historyRequester,
    ) {
    }

    /**
     * Возвращает текущую основную версию прошивки принтера.
     *
     * Основной считается версия модуля ota. Если модуль ota отсутствует,
     * возвращается версия первого модуля, содержащего softwareVersion.
     *
     * @return string|null Версия прошивки или null.
     */
    public function current(): ?string
    {
        $modules = $this->modules();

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
     * Возвращает все программные и аппаратные модули принтера.
     *
     * @return list<FirmwareModule>
     */
    public function modules(): array
    {
        return array_values(
            ($this->modulesResolver)(),
        );
    }

    /**
     * Возвращает модуль по его внутреннему имени.
     *
     * Сравнение выполняется без учёта регистра.
     *
     * @param string $name Имя модуля.
     *
     * @return FirmwareModule|null Найденный модуль или null.
     */
    public function module(string $name): ?FirmwareModule
    {
        $name = strtolower(trim($name));

        if ($name === '') {
            return null;
        }

        return array_find($this->modules(), fn($module) => strtolower($module->name) === $name);
    }

    /**
     * Возвращает необработанную историю прошивок.
     *
     * Формат истории может отличаться между моделями и версиями
     * прошивки, поэтому первая версия SDK не преобразует записи
     * в отдельные DTO.
     *
     * @return list<array<string, mixed>>
     */
    public function history(): array
    {
        return ($this->historyResolver)();
    }

    /**
     * Проверяет, выполняется ли обновление прошивки.
     *
     * @return bool
     */
    public function isUpgradeRunning(): bool
    {
        return $this->upgradeState()?->isRunning() ?? false;
    }

    /**
     * Возвращает текущее состояние обновления прошивки.
     *
     * @return FirmwareUpgradeState|null Состояние обновления или null,
     *                                   если данные ещё не получены.
     */
    public function upgradeState(): ?FirmwareUpgradeState
    {
        return ($this->upgradeStateResolver)();
    }

    /**
     * Проверяет наличие ошибки обновления прошивки.
     *
     * @return bool
     */
    public function hasUpgradeError(): bool
    {
        return $this->upgradeState()?->hasError() ?? false;
    }

    /**
     * Запрашивает версии модулей и историю прошивок.
     *
     * @return bool true, если оба запроса переданы транспорту.
     */
    public function refresh(): bool
    {
        $versionsSent = $this->refreshVersions();
        $historySent = $this->refreshHistory();

        return $versionsSent && $historySent;
    }

    /**
     * Запрашивает актуальные версии всех модулей принтера.
     *
     * Ответ приходит асинхронно через MQTT и обновляет PrinterState.
     *
     * @return bool true, если запрос передан транспорту.
     */
    public function refreshVersions(): bool
    {
        return ($this->versionRequester)();
    }

    /**
     * Запрашивает актуальную историю прошивок.
     *
     * Ответ приходит асинхронно через MQTT и обновляет PrinterState.
     *
     * @return bool true, если запрос передан транспорту.
     */
    public function refreshHistory(): bool
    {
        return ($this->historyRequester)();
    }
}