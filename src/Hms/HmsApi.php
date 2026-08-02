<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Hms;

use Closure;
use Hopex\BambuLab\Hms\DTO\HmsMessage;

/**
 * Предоставляет доступ к сообщениям системы HMS принтера.
 *
 * HMS содержит аппаратные предупреждения, ошибки и диагностические
 * сообщения различных модулей принтера.
 *
 * API не содержит встроенного справочника расшифровок кодов. Если принтер
 * не передал текстовое описание, поле description останется null.
 */
final readonly class HmsApi
{
    /**
     * Создаёт API системы HMS.
     *
     * @param Closure(): list<HmsMessage> $messagesResolver
     *        Получатель текущих сообщений HMS.
     * @param Closure(): bool             $refreshRequester
     *        Отправитель запроса полного состояния принтера.
     */
    public function __construct(
        private Closure $messagesResolver,
        private Closure $refreshRequester,
    ) {
    }

    /**
     * Возвращает сообщение по составному идентификатору.
     *
     * Идентификатор формируется методом HmsMessage::identifier().
     * Сравнение выполняется без учёта регистра.
     *
     * @param string $identifier Идентификатор сообщения.
     *
     * @return HmsMessage|null
     */
    public function find(string $identifier): ?HmsMessage
    {
        $identifier = strtolower(trim($identifier));

        if ($identifier === '') {
            return null;
        }

        foreach ($this->messages() as $message) {
            $messageIdentifier = $message->identifier();

            if (
                $messageIdentifier !== null
                && strtolower($messageIdentifier) === $identifier
            ) {
                return $message;
            }
        }

        return null;
    }

    /**
     * Возвращает все текущие сообщения HMS.
     *
     * @return list<HmsMessage>
     */
    public function messages(): array
    {
        return array_values(
            ($this->messagesResolver)(),
        );
    }

    /**
     * Проверяет наличие любых сообщений HMS.
     *
     * @return bool
     */
    public function hasMessages(): bool
    {
        return $this->messages() !== [];
    }

    /**
     * Проверяет наличие предупреждений.
     *
     * @return bool
     */
    public function hasWarnings(): bool
    {
        return $this->warnings() !== [];
    }

    /**
     * Возвращает сообщения, явно определённые как предупреждения.
     *
     * Сообщения с неизвестным уровнем сюда не попадают.
     *
     * @return list<HmsMessage>
     */
    public function warnings(): array
    {
        return array_values(
            array_filter(
                $this->messages(),
                static fn(HmsMessage $message): bool => $message->isWarning(),
            ),
        );
    }

    /**
     * Проверяет наличие ошибок HMS.
     *
     * @return bool
     */
    public function hasErrors(): bool
    {
        return $this->errors() !== [];
    }

    /**
     * Возвращает сообщения, явно определённые как ошибки.
     *
     * Сообщения с неизвестным уровнем сюда не попадают.
     *
     * @return list<HmsMessage>
     */
    public function errors(): array
    {
        return array_values(
            array_filter(
                $this->messages(),
                static fn(HmsMessage $message): bool => $message->isError(),
            ),
        );
    }

    /**
     * Проверяет наличие сообщений с неизвестным уровнем.
     *
     * @return bool
     */
    public function hasUnknown(): bool
    {
        return $this->unknown() !== [];
    }

    /**
     * Возвращает сообщения, уровень которых определить не удалось.
     *
     * Такие сообщения нельзя автоматически считать ошибками или
     * предупреждениями.
     *
     * @return list<HmsMessage>
     */
    public function unknown(): array
    {
        return array_values(
            array_filter(
                $this->messages(),
                static fn(HmsMessage $message): bool => !$message->hasKnownLevel(),
            ),
        );
    }

    /**
     * Запрашивает обновлённое полное состояние принтера.
     *
     * HMS является частью секции print полного состояния. Ответ приходит
     * асинхронно и обрабатывается через tick() или run().
     *
     * @return bool true, если запрос передан транспорту.
     */
    public function refresh(): bool
    {
        return ($this->refreshRequester)();
    }
}