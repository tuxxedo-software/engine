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

namespace Tuxxedo\Http\Request\Middleware;

use Tuxxedo\Http\Cookie;
use Tuxxedo\Http\Header;
use Tuxxedo\Http\Request\RequestInterface;
use Tuxxedo\Http\Response\ResponseInterface;
use Tuxxedo\Session\Adapter\RedisSessionAdapter;
use Tuxxedo\Session\SessionTransport;

class RedisSession implements MiddlewareInterface
{
    public function __construct(
        private readonly RedisSessionAdapter $adapter,
    ) {
    }

    private function requestedIdentifier(
        RequestInterface $request,
    ): ?string {
        $name = $this->adapter->config->name;

        if ($this->adapter->config->transport === SessionTransport::HEADER) {
            return $request->headers->has($name)
                ? $request->headers->string($name)
                : null;
        }

        return $request->cookies->has($name)
            ? $request->cookies->string($name)
            : null;
    }

    private function cookie(
        string $value,
        int $expires,
    ): Cookie {
        $config = $this->adapter->config;

        return new Cookie(
            name: $config->name,
            value: $value,
            expires: $expires,
            path: $config->path,
            domain: $config->domain,
            secure: $config->secure,
            httpOnly: $config->httpOnly,
            sameSite: $config->sameSite,
        );
    }

    public function handle(
        RequestInterface $request,
        MiddlewareInterface $next,
    ): ResponseInterface {
        $requestedIdentifier = $this->requestedIdentifier($request);

        $this->adapter->load($requestedIdentifier);

        $response = $next->handle($request, $next);
        $identifier = $this->adapter->save();

        if ($this->adapter->config->transport === SessionTransport::HEADER) {
            if ($identifier === null) {
                return $response;
            }

            return $response->withHeader(
                header: new Header(
                    name: $this->adapter->config->name,
                    value: $identifier,
                ),
                replace: true,
            );
        }

        if ($identifier !== null) {
            return $response->withCookie(
                cookie: $this->cookie(
                    value: $identifier,
                    expires: $request->receivedAt->toUnixTimestamp() + $this->adapter->config->lifetime,
                ),
                replace: true,
            );
        }

        if ($requestedIdentifier !== null) {
            return $response->withCookie(
                cookie: $this->cookie(
                    value: '',
                    expires: 1,
                ),
                replace: true,
            );
        }

        return $response;
    }
}
