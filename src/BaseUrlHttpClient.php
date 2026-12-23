<?php

declare(strict_types=1);

/**
 * This file is part of coisa/http-client.
 *
 * This source file is subject to the license that is bundled
 * with this source code in the file LICENSE.
 *
 * @link      https://github.com/coisa/http-client
 * @copyright Copyright (c) 2022 Felipe Sayão Lobato Abreu <github@felipeabreu.com.br>
 * @license   https://opensource.org/licenses/MIT MIT License
 */

namespace CoiSA\Http\Client;

use CoiSA\Http\Message\BaseUriFactory;
use CoiSA\Http\Message\BaseUrlRequestFactory;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class BaseUrlHttpClient implements HttpClientInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /** @var LoggerInterface */
    protected $logger;

    private ClientInterface $client;

    private BaseUrlRequestFactory $requestFactory;

    /**
     * @param BaseUriFactory|string|UriInterface $baseUrl
     */
    public function __construct(
        $baseUrl,
        ClientInterface $client = null,
        UriFactoryInterface $uriFactory = null,
        RequestFactoryInterface $requestFactory = null,
        LoggerInterface $logger = null
    ) {
        $this->client         = $client ?? Psr18ClientDiscovery::find();
        $this->requestFactory = new BaseUrlRequestFactory($baseUrl, $requestFactory, $uriFactory);
        $this->logger         = $logger ?? new NullLogger();
    }

    /**
     * @deprecated use getBaseUrlRequestFactory instead
     */
    public function getRequestFactory(): BaseUrlRequestFactory
    {
        return $this->getBaseUrlRequestFactory();
    }

    public function getBaseUrlRequestFactory(): BaseUrlRequestFactory
    {
        return $this->requestFactory;
    }

    public function createRequest(string $method, $uri): RequestInterface
    {
        return $this->requestFactory->createRequest($method, $uri);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        /** @var BaseUriFactory $baseUriFactory */
        $baseUriFactory = $this->requestFactory->getBaseUriFactory();
        $baseUri = $baseUriFactory->getBaseUri();
        $basePath = rtrim($baseUri->getPath(), '/');
        $uri = $request->getUri();
        $alreadyResolved = $uri->getScheme() === $baseUri->getScheme()
            && $uri->getAuthority() === $baseUri->getAuthority()
            && (
                '' === $basePath
                || $uri->getPath() === $basePath
                || 0 === strpos($uri->getPath(), $basePath . '/')
            );

        $newUri = $alreadyResolved ? $uri : $baseUriFactory->createUri((string) $uri);
        if ('' === $basePath || 0 === strpos($newUri->getPath(), $basePath . '/')) {
            $newUri = $newUri->withPath($basePath . '/' . ltrim(substr($newUri->getPath(), strlen($basePath)), '/'));
        }
        $newRequest = $request->withUri($newUri);

        $response = $this->client->sendRequest($newRequest);

        $this->logger->info('"{method} {uri} HTTP/{protocol_version}" {status} {size}', [
            'method'           => $request->getMethod(),
            'uri'              => (string) $request->getUri(),
            'protocol_version' => $request->getProtocolVersion(),
            'status'           => $response->getStatusCode(),
            'size'             => $response->getBody()->getSize(),
        ]);

        return $response;
    }
}
