<?php

namespace KiriminAja\Services\Config;

use KiriminAja\Base\Api\Api;
use KiriminAja\Base\Config\Cache\Cache;
use KiriminAja\Base\Config\Cache\Mode;
use KiriminAja\Base\Config\KiriminAjaConfig;
use KiriminAja\Contracts\CacheStoreContract;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

class RuntimeConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        KiriminAjaConfig::resetRuntimeConfiguration();
        Cache::resetStore();
    }

    protected function tearDown(): void
    {
        KiriminAjaConfig::resetRuntimeConfiguration();
        Cache::resetStore();
    }

    public function testConfigurationSurvivesDisabledAndFailedCacheWrites(): void
    {
        foreach (['disabled', 'false', 'exception'] as $failure) {
            KiriminAjaConfig::resetRuntimeConfiguration();
            Cache::setStore(new ConfigurationStore($failure));
            if ($failure === 'disabled') {
                KiriminAjaConfig::disableCache();
            }
            KiriminAjaConfig::setMode(Mode::Production);
            KiriminAjaConfig::setApiTokenKey('explicit-token');
            KiriminAjaConfig::setBaseUrl('https://explicit.example.test/');
            $this->assertSame(Mode::Production, KiriminAjaConfig::mode()->getMode());
            $this->assertSame('explicit-token', KiriminAjaConfig::apiKey()->getKey());
            $this->assertSame('https://explicit.example.test', KiriminAjaConfig::baseUrl()->getBaseUrl());

            $client = new class implements ClientInterface {
                public RequestInterface $request;
                public function sendRequest(RequestInterface $request): ResponseInterface
                {
                    $this->request = $request;
                    return new Response(200, [], '{"status":true}');
                }
            };
            $api = new Api($client);
            $this->assertTrue($api->get('/profile')[0]);
            $this->assertSame('https://explicit.example.test/profile', (string) $client->request->getUri());
            $this->assertSame('Bearer explicit-token', $client->request->getHeaderLine('Authorization'));
            KiriminAjaConfig::baseUrl()->clearBaseUrl();
            $this->assertNull(KiriminAjaConfig::baseUrl()->getBaseUrl());
            $this->assertTrue($api->get('/profile')[0]);
            $this->assertSame('https://client.kiriminaja.com/profile', (string) $client->request->getUri());
        }
    }

    public function testCacheFallbackAndExplicitResetLifecycle(): void
    {
        $store = new ConfigurationStore('false');
        Cache::setStore($store);
        $this->assertSame('cached-token', KiriminAjaConfig::apiKey()->getKey());
        $this->assertSame(Mode::Staging, KiriminAjaConfig::mode()->getMode());
        KiriminAjaConfig::setApiTokenKey('');
        KiriminAjaConfig::setMode(Mode::Production);
        KiriminAjaConfig::baseUrl()->clearBaseUrl();
        $this->assertSame('', KiriminAjaConfig::apiKey()->getKey());
        $this->assertNull(KiriminAjaConfig::baseUrl()->getBaseUrl());
        KiriminAjaConfig::resetRuntimeConfiguration();
        $this->assertSame('cached-token', KiriminAjaConfig::apiKey()->getKey());
        $this->assertSame('https://cached.example.test', KiriminAjaConfig::baseUrl()->getBaseUrl());
        $this->assertSame(Mode::Staging, KiriminAjaConfig::mode()->getMode());
        KiriminAjaConfig::disableCache();
        $this->assertNull(KiriminAjaConfig::apiKey()->getKey());
    }
}

class ConfigurationStore implements CacheStoreContract
{
    public function __construct(private string $failure) {}

    public function get(string $key): mixed
    {
        return match ($key) {
            '---KiriminAja-Cached-Api-Key---' => 'cached-token',
            '---KiriminAja-Cached-Base-Url---' => 'https://cached.example.test',
            default => null,
        };
    }

    public function put(string $key, mixed $value, int $expiry): bool
    {
        if ($this->failure === 'exception') {
            throw new \RuntimeException('Cache write failed');
        }
        return false;
    }

    public function remove(string $key): bool
    {
        if ($this->failure === 'exception') {
            throw new \RuntimeException('Cache remove failed');
        }
        return false;
    }
}
