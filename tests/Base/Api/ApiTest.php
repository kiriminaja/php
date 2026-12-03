<?php

namespace Tests\Base\Api;

use KiriminAja\Base\Api\Api;
use KiriminAja\Base\Config\KiriminAjaConfig;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class ApiTest extends TestCase
{
    protected function setUp(): void
    {
        KiriminAjaConfig::resetRuntimeConfiguration();
        KiriminAjaConfig::setCacheDirectory(sys_get_temp_dir() . '/kiriminaja-paratest-api-cache-' . getmypid());
        KiriminAjaConfig::setBaseUrl('https://api.example.test');
        KiriminAjaConfig::setApiTokenKey('test-token');
    }

    protected function tearDown(): void
    {
        KiriminAjaConfig::resetRuntimeConfiguration();
        \KiriminAja\Base\Config\Cache\Cache::resetStore();
    }

    public function testGetSendsQueryAndHeaders(): void
    {
        $client = new RecordingClient(new Response(200, [], '{"status":true}'));

        $result = (new Api($client))->get('cities', ['province_id' => 12]);

        $this->assertSame([true, ['status' => true]], $result);
        $this->assertSame('GET', $client->request->getMethod());
        $this->assertSame('https://api.example.test/cities?province_id=12', (string) $client->request->getUri());
        $this->assertSame('Bearer test-token', $client->request->getHeaderLine('Authorization'));
        $this->assertSame('', (string) $client->request->getBody());
    }

    public function testPostSendsJsonBody(): void
    {
        $client = new RecordingClient(new Response(200, [], '{"status":true}'));

        (new Api($client))->post('shipments', ['reference_no' => 'ORDER-1']);

        $this->assertSame('POST', $client->request->getMethod());
        $this->assertSame('application/json', $client->request->getHeaderLine('Content-Type'));
        $this->assertSame('{"reference_no":"ORDER-1"}', (string) $client->request->getBody());
    }

    public function testPostWithQueryDoesNotSendBody(): void
    {
        $client = new RecordingClient(new Response(200, [], '{"status":true}'));

        (new Api($client))->postWithQuery('cancel', ['awb' => 'ABC 123']);

        $this->assertSame('https://api.example.test/cancel?awb=ABC%20123', (string) $client->request->getUri());
        $this->assertSame('', (string) $client->request->getBody());
    }

    public function testPairPostWithoutTokenAndWithLeadingSlash(): void
    {
        KiriminAjaConfig::disableCache();
        KiriminAjaConfig::resetRuntimeConfiguration();
        KiriminAjaConfig::setBaseUrl('https://pair.example.test/api/');
        $client = new RecordingClient(new Response(200, [], '{"status":true,"data":{"token":"paired"}}'));
        $api = new class($client) extends Api {
            protected static function getHeaders(): array
            {
                return ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
            }
        };

        $result = $api->post('/pair', ['key' => 'pair-key']);

        $this->assertTrue($result[0]);
        $this->assertSame('https://pair.example.test/api/pair', (string) $client->request->getUri());
        $this->assertSame('POST', $client->request->getMethod());
        $this->assertFalse($client->request->hasHeader('Authorization'));
        $this->assertSame('application/json', $client->request->getHeaderLine('Accept'));
        $this->assertSame('{"key":"pair-key"}', (string) $client->request->getBody());
    }

    public function testMalformedAndNonObjectResponsesFailSafely(): void
    {
        foreach (['', '<html>secret</html>', '{', 'null', 'false', '123', '"secret"', '[]', '[{"status":true}]'] as $body) {
            $api = new Api(new RecordingClient(new Response(200, [], $body)));
            $result = $api->get('/pair');
            $this->assertFalse($result[0]);
            $this->assertIsString($result[1]);
            $this->assertContains($api->getLastRequestDiagnostics()['error_code'], ['invalid_json', 'unexpected_response']);
            $this->assertSame(200, $api->getLastRequestDiagnostics()['http_status']);
        }
    }

    public function testObjectEnvelopesPreserveNestedListContracts(): void
    {
        foreach (['{}' => [], '{"status":true,"datas":[]}' => ['status' => true, 'datas' => []],
            '{"datas":[{"id":1}]}' => ['datas' => [['id' => 1]]]] as $body => $expected) {
            $api = new Api(new RecordingClient(new Response(200, [], $body)));
            $this->assertSame([true, $expected], $api->get('cities'));
        }
    }

    public function testDiagnosticsAreSafeAndResetForEachRequest(): void
    {
        $client = new class implements ClientInterface {
            public int $calls = 0;
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                return match (++$this->calls) {
                    1 => new Response(422, [], '<script>secret</script>'),
                    2 => new Response(200, [], '{"status":true}'),
                    default => throw new \RuntimeException('Bearer secret: upstream body'),
                };
            }
        };
        $api = new Api($client);
        $this->assertSame([false, 'HTTP request failed with status code 422'], $api->get('pair'));
        $this->assertSame(['http_status' => 422, 'error_code' => 'http_error'], $api->getLastRequestDiagnostics());
        $this->assertTrue($api->get('pair')[0]);
        $this->assertSame(['http_status' => 200, 'error_code' => null], $api->getLastRequestDiagnostics());
        $this->assertSame([false, 'HTTP request failed'], $api->postWithQuery('pair'));
        $this->assertSame(['http_status' => null, 'error_code' => 'request_failed'], $api->getLastRequestDiagnostics());
    }

    public function testHttpErrorReturnsFailure(): void
    {
        $client = new RecordingClient(new Response(422, [], '{"status":false}'));

        $this->assertSame(
            [false, 'HTTP request failed with status code 422'],
            (new Api($client))->post('shipments', [])
        );
    }

    public function testClientExceptionReturnsFailure(): void
    {
        $client = new class implements ClientInterface {
            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw new \RuntimeException('Connection failed');
            }
        };

        $this->assertSame(
            [false, 'HTTP request failed'],
            (new Api($client))->get('cities')
        );
    }
}

class RecordingClient implements ClientInterface
{
    public RequestInterface $request;

    public function __construct(private ResponseInterface $response)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->request = $request;

        return $this->response;
    }
}
