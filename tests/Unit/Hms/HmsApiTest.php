<?php

declare(strict_types=1);

namespace Hopex\BambuLab\Tests\Unit\Hms;

use Hopex\BambuLab\Hms\DTO\HmsMessage;
use Hopex\BambuLab\Hms\Enum\HmsLevel;
use Hopex\BambuLab\Hms\HmsApi;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет получение, поиск и фильтрацию HMS-сообщений.
 */
final class HmsApiTest extends TestCase
{
    /**
     * Проверяет получение всех текущих сообщений HMS.
     */
    public function testItReturnsMessages(): void
    {
        $messages = [
            $this->message(
                // code: '0300',
                // attribute: '0001',
                level: HmsLevel::WARNING,
            ),
            $this->message(
                code: '0500',
                attribute: '0002',
                level: HmsLevel::ERROR,
            ),
        ];

        $api = $this->createApi(
            messages: $messages,
        );

        self::assertSame(
            $messages,
            $api->messages(),
        );
    }

    /**
     * Проверяет переиндексацию списка сообщений.
     *
     * Публичный метод messages() должен возвращать list,
     * даже если resolver вернул массив с произвольными ключами.
     */
    public function testItReindexesMessages(): void
    {
        $warning = $this->message(
            // code: '0300',
            // attribute: '0001',
            level: HmsLevel::WARNING,
        );

        $error = $this->message(
            code: '0500',
            attribute: '0002',
            level: HmsLevel::ERROR,
        );

        $api = $this->createApi(
            messages: [
                10 => $warning,
                20 => $error,
            ],
        );

        self::assertSame(
            [
                0 => $warning,
                1 => $error,
            ],
            $api->messages(),
        );
    }

    /**
     * Проверяет наличие любых HMS-сообщений.
     */
    public function testItDetectsMessages(): void
    {
        self::assertTrue(
            $this->createApi(
                messages: [
                    $this->message(
                        // level: HmsLevel::INFO,
                    ),
                ],
            )->hasMessages(),
        );

        self::assertFalse(
            $this->createApi(
                // messages: [],
            )->hasMessages(),
        );
    }

    /**
     * Проверяет фильтрацию предупреждений.
     */
    public function testItReturnsWarnings(): void
    {
        $warning = $this->message(
            // code: '0300',
            level: HmsLevel::WARNING,
        );

        $api = $this->createApi(
            messages: [
                $this->message(
                    code: '0100',
                    // level: HmsLevel::INFO,
                ),
                $warning,
                $this->message(
                    code: '0500',
                    level: HmsLevel::ERROR,
                ),
                $this->message(
                    code: '9999',
                    level: HmsLevel::UNKNOWN,
                ),
            ],
        );

        self::assertSame(
            [$warning],
            $api->warnings(),
        );

        self::assertTrue(
            $api->hasWarnings(),
        );
    }

    /**
     * Проверяет отсутствие предупреждений.
     */
    public function testItDetectsMissingWarnings(): void
    {
        $api = $this->createApi(
            messages: [
                $this->message(
                    // level: HmsLevel::INFO,
                ),
                $this->message(
                    level: HmsLevel::ERROR,
                ),
            ],
        );

        self::assertSame(
            [],
            $api->warnings(),
        );

        self::assertFalse(
            $api->hasWarnings(),
        );
    }

    /**
     * Проверяет фильтрацию ошибок.
     */
    public function testItReturnsErrors(): void
    {
        $error = $this->message(
            code: '0500',
            level: HmsLevel::ERROR,
        );

        $api = $this->createApi(
            messages: [
                $this->message(
                    code: '0100',
                    // level: HmsLevel::INFO,
                ),
                $this->message(
                    // code: '0300',
                    level: HmsLevel::WARNING,
                ),
                $error,
                $this->message(
                    code: '9999',
                    level: HmsLevel::UNKNOWN,
                ),
            ],
        );

        self::assertSame(
            [$error],
            $api->errors(),
        );

        self::assertTrue(
            $api->hasErrors(),
        );
    }

    /**
     * Проверяет отсутствие ошибок.
     */
    public function testItDetectsMissingErrors(): void
    {
        $api = $this->createApi(
            messages: [
                $this->message(
                    // level: HmsLevel::INFO,
                ),
                $this->message(
                    level: HmsLevel::WARNING,
                ),
            ],
        );

        self::assertSame(
            [],
            $api->errors(),
        );

        self::assertFalse(
            $api->hasErrors(),
        );
    }

    /**
     * Проверяет фильтрацию сообщений с неизвестным уровнем.
     */
    public function testItReturnsUnknownMessages(): void
    {
        $unknown = $this->message(
            code: '9999',
            level: HmsLevel::UNKNOWN,
        );

        $api = $this->createApi(
            messages: [
                $this->message(
                    code: '0100',
                    // level: HmsLevel::INFO,
                ),
                $unknown,
                $this->message(
                    // code: '0300',
                    level: HmsLevel::WARNING,
                ),
            ],
        );

        self::assertSame(
            [$unknown],
            $api->unknown(),
        );

        self::assertTrue(
            $api->hasUnknown(),
        );
    }

    /**
     * Проверяет отсутствие сообщений с неизвестным уровнем.
     */
    public function testItDetectsMissingUnknownMessages(): void
    {
        $api = $this->createApi(
            messages: [
                $this->message(
                    // level: HmsLevel::INFO,
                ),
                $this->message(
                    level: HmsLevel::WARNING,
                ),
                $this->message(
                    level: HmsLevel::ERROR,
                ),
            ],
        );

        self::assertSame(
            [],
            $api->unknown(),
        );

        self::assertFalse(
            $api->hasUnknown(),
        );
    }

    /**
     * Проверяет поиск сообщения по идентификатору.
     */
    public function testItFindsMessageByIdentifier(): void
    {
        $message = $this->message(
            // code: '0300',
            // attribute: '0001',
            level: HmsLevel::WARNING,
        );

        $api = $this->createApi(
            messages: [$message],
        );

        self::assertSame(
            $message,
            $api->find('0300-0001'),
        );
    }

    /**
     * Проверяет регистронезависимый поиск сообщения.
     */
    public function testItFindsMessageCaseInsensitively(): void
    {
        $message = $this->message(
            code: 'ABCD',
            attribute: 'EF01',
            level: HmsLevel::WARNING,
        );

        $api = $this->createApi(
            messages: [$message],
        );

        self::assertSame(
            $message,
            $api->find('abcd-ef01'),
        );

        self::assertSame(
            $message,
            $api->find('AbCd-Ef01'),
        );
    }

    /**
     * Проверяет удаление пробелов вокруг идентификатора.
     */
    public function testItTrimsIdentifierBeforeSearch(): void
    {
        $message = $this->message(
            // code: '0300',
            // attribute: '0001',
            level: HmsLevel::WARNING,
        );

        $api = $this->createApi(
            messages: [$message],
        );

        self::assertSame(
            $message,
            $api->find('  0300-0001  '),
        );
    }

    /**
     * Проверяет отсутствие сообщения с указанным идентификатором.
     */
    public function testItReturnsNullWhenMessageIsMissing(): void
    {
        $api = $this->createApi(
            messages: [
                $this->message(
                    // code: '0300',
                    // attribute: '0001',
                    level: HmsLevel::WARNING,
                ),
            ],
        );

        self::assertNull(
            $api->find('0500-0002'),
        );
    }

    /**
     * Проверяет пустой идентификатор.
     */
    public function testItReturnsNullForEmptyIdentifier(): void
    {
        $api = $this->createApi();

        self::assertNull(
            $api->find(''),
        );

        self::assertNull(
            $api->find('   '),
        );
    }

    /**
     * Проверяет пропуск сообщений без идентификатора.
     */
    public function testItSkipsMessagesWithoutIdentifier(): void
    {
        $api = $this->createApi(
            messages: [
                $this->message(
                    code: null,
                    attribute: null,
                    level: HmsLevel::UNKNOWN,
                ),
            ],
        );

        self::assertNull(
            $api->find('unknown'),
        );
    }

    /**
     * Проверяет успешный запрос обновления HMS.
     */
    public function testItRefreshesHmsState(): void
    {
        $refreshRequests = 0;

        $api = $this->createApi(
            refreshRequests: $refreshRequests,
        );

        self::assertTrue(
            $api->refresh(),
        );

        self::assertSame(
            1,
            $refreshRequests,
        );
    }

    /**
     * Проверяет неуспешный запрос обновления HMS.
     */
    public function testRefreshReturnsFalseWhenRequesterFails(): void
    {
        $refreshRequests = 0;

        $api = $this->createApi(
            refreshResult: false,
            refreshRequests: $refreshRequests,
        );

        self::assertFalse(
            $api->refresh(),
        );

        self::assertSame(
            1,
            $refreshRequests,
        );
    }

    /**
     * Создаёт тестовый HmsApi.
     *
     * @param array<int, HmsMessage> $messages Сообщения HMS.
     * @param bool $refreshResult Результат запроса обновления.
     * @param int $refreshRequests Счётчик запросов обновления.
     */
    private function createApi(
        array $messages = [],
        bool $refreshResult = true,
        int &$refreshRequests = 0,
    ): HmsApi {
        return new HmsApi(
            messagesResolver:
            static fn(): array => $messages,
            refreshRequester:
            static function () use (
                &$refreshRequests,
                $refreshResult,
            ): bool {
                $refreshRequests++;

                return $refreshResult;
            },
        );
    }

    /**
     * Создаёт тестовое HMS-сообщение.
     */
    private function message(
        ?string $code = '0300',
        ?string $attribute = '0001',
        HmsLevel $level = HmsLevel::INFO,
    ): HmsMessage {
        return new HmsMessage(
            code: $code,
            attribute: $attribute,
            level: $level,
            module: null,
            description: null,
            raw: [],
        );
    }
}