<?php

declare(strict_types=1);

namespace Camoo\Cache\Tests;

use Camoo\Cache\Cache;
use Camoo\Cache\CacheConfig;
use Camoo\Cache\RedisEngine;
use PHPUnit\Framework\TestCase;

class RedisEngineTest extends TestCase
{
    private RedisEngine $cacheEngine;

    /** @var array<string, string|int> */
    private array $options;

    protected function setUp(): void
    {
        if (!class_exists('Redis') && !class_exists('Predis\\Client')) {
            $this->markTestSkipped('Redis extension or predis is not installed.');
        }

        $this->options = [
            'server' => getenv('REDIS_HOST') ?: '127.0.0.1',
            'port' => (int) (getenv('REDIS_PORT') ?: 6379),
            //'password' => 'password', // Ensure this is aligned with your Redis setup or environment
            'database' => (int) (getenv('REDIS_DATABASE') ?: 0),
        ];
        $this->cacheEngine = new RedisEngine($this->options);
    }

    protected function tearDown(): void
    {
        $this->cacheEngine->clear();
    }

    public function testSetAndGet(): void
    {
        $key = 'testKey';
        $value = 'testValue';
        $result = $this->cacheEngine->set($key, $value);
        $this->assertTrue($result);

        $cachedValue = $this->cacheEngine->get($key);
        $this->assertEquals($value, $cachedValue);
    }

    public function testDelete(): void
    {
        $key = 'testKey';
        $this->cacheEngine->set($key, 'value');
        $result = $this->cacheEngine->delete($key);
        $this->assertTrue($result);

        $result = $this->cacheEngine->has($key);
        $this->assertFalse($result);
    }

    public function testReadsExistingSerializedEntriesFromRedis(): void
    {
        $cache = new Cache(CacheConfig::fromArray($this->options + [
            'className' => RedisEngine::class,
            'encrypt' => false,
        ]));
        $value = ['data' => "binary\0\";value\xff", 'empty' => ''];

        $this->assertTrue($this->cacheEngine->set('existing-entry', serialize($value)));
        $this->assertSame($value, $cache->get('existing-entry'));
        $this->assertTrue($cache->set('new-entry', $value));
        $this->assertSame(serialize($value), $this->cacheEngine->get('new-entry'));
        $this->assertSame($value, $cache->remember('remember-entry', static fn (): array => $value, 60, 0.0));
        $this->assertSame($value, $cache->remember('remember-entry', static fn (): string => 'miss', 60, 0.0));
    }

    public function testClear(): void
    {
        $this->cacheEngine->set('key1', 'value1');
        $this->cacheEngine->set('key2', 'value2');

        $result = $this->cacheEngine->clear();
        $this->assertTrue($result);

        $this->assertFalse($this->cacheEngine->has('key1'));
        $this->assertFalse($this->cacheEngine->has('key2'));
    }

    public function testGetMultiple(): void
    {
        $keys = ['key1', 'key2', 'key3'];
        $values = ['value1', 'value2', 'value3'];

        foreach ($keys as $index => $key) {
            $this->cacheEngine->set($key, $values[$index]);
        }

        $results = $this->cacheEngine->getMultiple($keys);
        $this->assertEquals(array_combine($keys, $values), ($results));
    }

    public function testSetMultiple(): void
    {
        $items = ['key1' => 'value1', 'key2' => 'value2'];
        $result = $this->cacheEngine->setMultiple($items);
        $this->assertTrue($result);

        foreach ($items as $key => $value) {
            $this->assertEquals($value, $this->cacheEngine->get($key));
        }
    }

    public function testDeleteMultiple(): void
    {
        $keys = ['key1', 'key2'];
        foreach ($keys as $key) {
            $this->cacheEngine->set($key, 'value');
        }

        $result = $this->cacheEngine->deleteMultiple($keys);
        $this->assertTrue($result);

        foreach ($keys as $key) {
            $this->assertFalse($this->cacheEngine->has($key));
        }
    }

    public function testHas(): void
    {
        $key = 'exists';
        $this->cacheEngine->set($key, 'yes');
        $this->assertTrue($this->cacheEngine->has($key));

        $this->cacheEngine->delete($key);
        $this->assertFalse($this->cacheEngine->has($key));
    }
}
