<?php

declare(strict_types=1);

namespace PhpOsrm\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PhpOsrm\Authentication;
use PhpOsrm\ClientFactory;
use PhpOsrm\Contract\ClientInterface;
use PhpOsrm\Exception\ConfigurationException;
use PhpOsrm\Exception\TransportException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ClientTest extends TestCase
{
    public function testFactoryAndBinaryResponse(): void
    {
        self::assertInstanceOf(ClientInterface::class, ClientFactory::create('http://localhost:5000'));
        $response = new Response(200, ['Content-Type' => 'application/x-protobuf'], "\0\xff");
        $stub = new MockHandler([$response]);
        $client = ClientFactory::create(
            'https://example.org:8080/maps/',
            apiKey: 'secret',
            httpClient: new Client(['handler' => $stub]),
            requestFactory: new HttpFactory(),
        );
        self::assertSame($response, $client->request('tile', 'driving', 'tile(1,2,12).mvt'));
        $request = $stub->getLastRequest();
        self::assertSame('secret', $request->getHeaderLine('X-API-Key'));
        self::assertSame('https://example.org:8080/maps/tile/v1/driving/tile(1,2,12).mvt', (string) $request->getUri());
    }

    public function testQueryEncodingAndErrorResponse(): void
    {
        $stub = new MockHandler([new Response(400)]);
        $client = ClientFactory::create(
            'http://localhost',
            authentication: Authentication::query('key', 'a+b&c'),
            httpClient: new Client(['handler' => $stub]),
        );
        $response = $client->request('route', 'car', '13,52;14,53', ['hints' => 'a=;']);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(
            '/route/v1/car/13,52;14,53?hints=a%3D%3B&key=a%2Bb%26c',
            $stub->getLastRequest()->getRequestTarget(),
        );
    }

    public static function invalidUrls(): iterable
    {
        foreach (['ftp://host', 'http://u:p@host', 'https://host?q', 'http://host#hash', 'localhost'] as $url) {
            yield [$url];
        }
    }

    #[DataProvider('invalidUrls')]
    public function testInvalidConfiguration(string $url): void
    {
        $this->expectException(ConfigurationException::class);
        ClientFactory::create($url);
    }

    public function testConflictingCredentials(): void
    {
        $this->expectException(ConfigurationException::class);
        ClientFactory::create('https://host', 'secret', Authentication::basic('user', 'pass'));
    }

    public function testTimeoutLogsOnlyService(): void
    {
        $cause = new ConnectException('timeout: secret', new Request('GET', 'https://host'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('OSRM transport failed.', ['service' => 'nearest'])
            ->willThrowException(new \RuntimeException('logger offline'));
        $client = ClientFactory::create(
            'https://host',
            authentication: Authentication::bearer('secret'),
            httpClient: new Client(['handler' => new MockHandler([$cause])]),
            logger: $logger,
        );
        try {
            $client->request('nearest', 'driving', '13,52');
            self::fail('Expected transport exception');
        } catch (TransportException $error) {
            self::assertSame($cause, $error->getPrevious());
            self::assertSame('OSRM transport failed.', $error->getMessage());
        }
    }
}
