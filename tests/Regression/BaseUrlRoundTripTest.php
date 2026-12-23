<?php

declare(strict_types=1);

namespace CoiSA\Http\Client\Regression;

use CoiSA\Http\Client\BaseUrlHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class BaseUrlRoundTripTest extends TestCase
{
    public function testResolvesCreatedAndExternalRequestsOnceForRootAndTrailingBases(): void
    {
        $bases = [
            'https://example.invalid/v1',
            'https://example.invalid',
            'https://example.invalid/',
            'https://example.invalid/v1/',
        ];
        foreach ($bases as $base) {
            foreach (['created', 'relative', 'leading', 'foreign', 'boundary'] as $mode) {
                $transport = new class implements ClientInterface {
                    /** @var RequestInterface[] */
                    public array $seen = [];

                    public function sendRequest(RequestInterface $request): ResponseInterface
                    {
                        $this->seen[] = $request;
                        return new Response();
                    }
                };
                $factory = new Psr17Factory();
                $client = new BaseUrlHttpClient($base, $transport, $factory, $factory);
                $uri = ($mode === 'boundary' ? 'v10/' : '') . 'items?q=synthetic#part';
                if ($mode === 'created') {
                    $request = $client->createRequest('GET', $uri);
                } else {
                    if ($mode === 'foreign' || $mode === 'boundary') {
                        $source = $mode === 'foreign' ? 'https://outside.invalid/' : 'https://example.invalid/';
                    } else {
                        $source = $mode === 'leading' ? '/' : '';
                    }
                    $request = new Request('GET', $source . $uri);
                }
                $client->sendRequest($request);
                self::assertCount(1, $transport->seen);
                self::assertSame(
                    rtrim($base, '/') . '/' . $uri,
                    (string) $transport->seen[0]->getUri(),
                    $base . ' / ' . $mode
                );
                self::assertSame('example.invalid', $transport->seen[0]->getUri()->getHost());
            }
        }
    }
}
