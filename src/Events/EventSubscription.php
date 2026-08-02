<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Events;

use Closure;

/**
 * Представляет активную подписку на событие принтера.
 *
 * Объект позволяет отменить ранее зарегистрированный обработчик.
 * Повторная отмена подписки безопасна и ничего не делает.
 */
final class EventSubscription
{
    /**
     * Указывает, была ли подписка уже отменена.
     */
    private bool $cancelled = false;

    /**
     * Создаёт объект подписки.
     *
     * @param Closure(): void $canceller Обработчик удаления подписки.
     */
    public function __construct(
        private readonly Closure $canceller,
    ) {
    }

    /**
     * Отменяет подписку на событие.
     *
     * После отмены зарегистрированный обработчик больше не будет
     * вызываться. Повторный вызов метода безопасен.
     */
    public function cancel(): void
    {
        if ($this->isCancelled()) {
            return;
        }

        ($this->canceller)();

        $this->cancelled = true;
    }

    /**
     * Проверяет, была ли подписка отменена.
     *
     * @return bool true, если подписка отменена.
     */
    public function isCancelled(): bool
    {
        return $this->cancelled;
    }
}