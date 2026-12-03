<?php

namespace KiriminAja\Base\Config\Cache;

class _CacheApiKey
{
    private static string $key = '---KiriminAja-Cached-Api-Key---';

    /**
     * Setter key
     *
     * @param $apiKey
     * @return void
     * @throws \Exception
     */
    public function setKey($apiKey): void
    {
        if (!is_string($apiKey)) throw new \Exception("api key must be string");
        RuntimeConfiguration::set(self::$key, $apiKey);
    }

    /**
     * Getter key
     *
     * @return mixed|null
     */
    public function getKey(): mixed
    {
        return RuntimeConfiguration::get(self::$key);
    }

}
