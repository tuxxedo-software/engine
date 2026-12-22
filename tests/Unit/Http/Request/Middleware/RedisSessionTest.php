<?php

/**
 * Tuxxedo Engine
 *
 * This file is part of the Tuxxedo Engine framework and is licensed under
 * the MIT license.
 *
 * Copyright (C) 2026 Kalle Sommer Nielsen <kalle@php.net>
 */

declare(strict_types=1);

namespace Unit\Http\Request\Middleware;

use PHPUnit\Framework\TestCase;
use Support\Http\Request\Context\StubBodyContext;
use Support\Http\Request\Context\StubHeaderContext;
use Support\Http\Request\Context\StubInputContext;
use Support\Http\Request\Context\StubUploadedFilesContext;
use Support\Redis\StubRedis;
use Support\Serializer\SerializerManagerFactory;
use Tuxxedo\Http\CookieInterface;
use Tuxxedo\Http\HeaderInterface;
use Tuxxedo\Http\Method;
use Tuxxedo\Http\Request\Middleware\MiddlewareInterface;
use Tuxxedo\Http\Request\Middleware\RedisSession;
use Tuxxedo\Http\Request\Request;
use Tuxxedo\Http\Request\RequestInterface;
use Tuxxedo\Http\Response\Response;
use Tuxxedo\Http\Response\ResponseInterface;
use Tuxxedo\Http\SameSite;
use Tuxxedo\Session\Adapter\RedisSessionAdapter;
use Tuxxedo\Session\Config\RedisSessionConfig;
use Tuxxedo\Session\SessionTransport;
use Tuxxedo\Temporal\Instant;

class RedisSessionTest extends TestCase
{
    private const string STORED_IDENTIFIER = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    private const int RECEIVED_AT = 1_700_000_000;

    private StubRedis $redis;

    protected function setUp(): void
    {
        $this->redis = new StubRedis();
    }

    private function createAdapter(
        SessionTransport $transport = SessionTransport::COOKIE,
    ): RedisSessionAdapter {
        return new RedisSessionAdapter(
            redis: $this->redis,
            config: new RedisSessionConfig(
                lifetime: 600,
                transport: $transport,
                name: 'sid',
                path: '/shop',
                domain: 'example.com',
                httpOnly: true,
                secure: true,
                sameSite: SameSite::LAX,
            ),
        );
    }

    /**
     * @param array<string, string> $cookies
     * @param array<string, string> $headers
     */
    private function createRequest(
        array $cookies = [],
        array $headers = [],
    ): Request {
        return new Request(
            serializerManager: SerializerManagerFactory::create(),
            headers: new StubHeaderContext(
                headers: $headers,
            ),
            cookies: new StubInputContext(
                values: $cookies,
            ),
            get: new StubInputContext(),
            post: new StubInputContext(),
            files: new StubUploadedFilesContext(),
            body: new StubBodyContext(),
            method: Method::GET,
            receivedAt: Instant::fromUnixTimestamp(self::RECEIVED_AT),
        );
    }

    /**
     * @param \Closure(): void $callback
     */
    private function next(
        \Closure $callback,
    ): MiddlewareInterface {
        return new class ($callback) implements MiddlewareInterface {
            /**
             * @param \Closure(): void $callback
             */
            public function __construct(
                private readonly \Closure $callback,
            ) {
            }

            public function handle(
                RequestInterface $request,
                MiddlewareInterface $next,
            ): ResponseInterface {
                ($this->callback)();

                return new Response();
            }
        };
    }

    private function storeSession(): void
    {
        $this->redis->values['session:' . self::STORED_IDENTIFIER] = \serialize([]);
    }

    private function findCookie(
        ResponseInterface $response,
    ): ?CookieInterface {
        foreach ($response->headers as $header) {
            if ($header instanceof CookieInterface) {
                return $header;
            }
        }

        return null;
    }

    private function findHeader(
        ResponseInterface $response,
        string $name,
    ): ?HeaderInterface {
        foreach ($response->headers as $header) {
            if (!$header instanceof CookieInterface && $header->name === $name) {
                return $header;
            }
        }

        return null;
    }

    public function testUntouchedSessionWithoutCookieSetsNoCookie(): void
    {
        $adapter = $this->createAdapter();

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(),
            next: $this->next(
                callback: static function (): void {
                },
            ),
        );

        self::assertNull($this->findCookie($response));
    }

    public function testChangedSessionSetsCookie(): void
    {
        $adapter = $this->createAdapter();

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(),
            next: $this->next(
                callback: static function () use ($adapter): void {
                    $adapter->set('name', 'Kalle');
                },
            ),
        );

        $cookie = $this->findCookie($response);

        self::assertNotNull($cookie);
        self::assertSame('sid', $cookie->name);
        self::assertSame($adapter->getIdentifier(), $cookie->value);
        self::assertSame(self::RECEIVED_AT + 600, $cookie->expires);
        self::assertSame('/shop', $cookie->path);
        self::assertSame('example.com', $cookie->domain);
        self::assertTrue($cookie->secure);
        self::assertTrue($cookie->httpOnly);
        self::assertSame(SameSite::LAX, $cookie->sameSite);
    }

    public function testStoredSessionFromCookieIsLoadedAndRefreshed(): void
    {
        $this->storeSession();

        $adapter = $this->createAdapter();
        $identifier = null;

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(
                cookies: [
                    'sid' => self::STORED_IDENTIFIER,
                ],
            ),
            next: $this->next(
                callback: static function () use ($adapter, &$identifier): void {
                    $identifier = $adapter->getIdentifier();
                },
            ),
        );

        $cookie = $this->findCookie($response);

        self::assertSame(self::STORED_IDENTIFIER, $identifier);
        self::assertNotNull($cookie);
        self::assertSame(self::STORED_IDENTIFIER, $cookie->value);
    }

    public function testUnknownSessionCookieIsCleared(): void
    {
        $adapter = $this->createAdapter();

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(
                cookies: [
                    'sid' => self::STORED_IDENTIFIER,
                ],
            ),
            next: $this->next(
                callback: static function (): void {
                },
            ),
        );

        $cookie = $this->findCookie($response);

        self::assertNotNull($cookie);
        self::assertSame('', $cookie->value);
        self::assertSame(1, $cookie->expires);
    }

    public function testHeaderTransportReadsAndWritesHeader(): void
    {
        $this->storeSession();

        $adapter = $this->createAdapter(
            transport: SessionTransport::HEADER,
        );

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(
                headers: [
                    'sid' => self::STORED_IDENTIFIER,
                ],
            ),
            next: $this->next(
                callback: static function () use ($adapter): void {
                    $adapter->set('name', 'Kalle');
                },
            ),
        );

        $header = $this->findHeader($response, 'sid');

        self::assertNull($this->findCookie($response));
        self::assertNotNull($header);
        self::assertSame(self::STORED_IDENTIFIER, $header->value);
    }

    public function testHeaderTransportWithoutSessionSetsNoHeader(): void
    {
        $adapter = $this->createAdapter(
            transport: SessionTransport::HEADER,
        );

        $response = (new RedisSession($adapter))->handle(
            request: $this->createRequest(),
            next: $this->next(
                callback: static function (): void {
                },
            ),
        );

        self::assertNull($this->findHeader($response, 'sid'));
    }
}
