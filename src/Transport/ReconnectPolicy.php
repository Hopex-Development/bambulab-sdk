<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Transport;

use InvalidArgumentException;

/**
 * Описывает правила автоматического переподключения к принтеру.
 *
 * Политика определяет количество попыток, задержку между ними,
 * время активации MQTT-подписки и необходимость повторной
 * синхронизации состояния после восстановления соединения.
 */
final readonly class ReconnectPolicy
{
    /**
     * Создаёт политику автоматического переподключения.
     *
     * @param bool $enabled                        Разрешить автоматическое переподключение.
     * @param int  $attempts                       Максимальное количество попыток.
     * @param int  $delayMilliseconds              Задержка между попытками в миллисекундах.
     * @param int  $subscriptionWarmupMilliseconds Время для активации
     *                                             MQTT-подписки после подключения.
     * @param bool $synchronizeAfterReconnect      Запрашивать полное состояние
     *                                             после успешного переподключения.
     * @param bool $clearStateBeforeReconnect      Очищать устаревшее состояние
     *                                             перед восстановлением соединения.
     */
    public function __construct(
        public bool $enabled = true,
        public int $attempts = 5,
        public int $delayMilliseconds = 2_000,
        public int $subscriptionWarmupMilliseconds = 1_000,
        public bool $synchronizeAfterReconnect = true,
        public bool $clearStateBeforeReconnect = true,
    ) {
        if ($this->attempts < 1) {
            throw new InvalidArgumentException(
                'Reconnect attempts must be greater than zero.',
            );
        }

        if ($this->delayMilliseconds < 0) {
            throw new InvalidArgumentException(
                'Reconnect delay cannot be negative.',
            );
        }

        if ($this->subscriptionWarmupMilliseconds < 0) {
            throw new InvalidArgumentException(
                'Subscription warmup duration cannot be negative.',
            );
        }
    }
}