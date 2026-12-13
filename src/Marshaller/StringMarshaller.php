<?php

declare(strict_types=1);

namespace Camoo\Cache\Marshaller;

use Camoo\Cache\Exception\AppCacheException;
use Symfony\Component\Cache\Marshaller\MarshallerInterface;
use Throwable;

/** @internal */
final class StringMarshaller implements MarshallerInterface
{
    // Symfony CacheItem wraps strings in this class when storing expiry metadata.
    private const METADATA_WRAPPER = "\xA9";

    /**
     * @param array<string|int, mixed> $values
     * @param array<array-key, mixed>|null $failed
     * @param-out list<string|int> $failed
     * @return array<string|int, string>
     */
    public function marshall(array $values, ?array &$failed): array
    {
        $serialized = $failed = [];
        $wrapper = self::METADATA_WRAPPER;

        foreach ($values as $key => $value) {
            if (!is_string($value) && !($value instanceof $wrapper && is_string($value->value))) {
                $failed[] = $key;
                continue;
            }

            $serialized[$key] = serialize($value);
        }

        return $serialized;
    }

    public function unmarshall(string $value): mixed
    {
        $hasMetadata = preg_match('/\AO:1:"\xA9":1:\{s:6:".{6}";/s', $value, $wrapperHeader) === 1;
        $offset = $hasMetadata ? strlen($wrapperHeader[0]) : 0;
        $suffix = $hasMetadata ? '";}' : '";';

        if (!str_ends_with($value, $suffix) || preg_match('/\Gs:([0-9]{1,19}):"/', $value, $header, 0, $offset) !== 1) {
            throw new AppCacheException('Invalid cached string.');
        }

        $offset += strlen($header[0]);
        $length = strlen($value) - $offset - strlen($suffix);
        if ($header[1] !== (string)$length) {
            throw new AppCacheException('Invalid cached string length.');
        }

        if (!$hasMetadata) {
            return substr($value, $offset, $length);
        }

        // The entire envelope has been validated as two byte-counted strings.
        // Only Symfony's metadata wrapper can be instantiated.
        try {
            $wrapper = @unserialize($value, ['allowed_classes' => [self::METADATA_WRAPPER], 'max_depth' => 2]);
        } catch (Throwable $exception) {
            throw new AppCacheException('Invalid cached string metadata.', 0, $exception);
        }

        $wrapperClass = self::METADATA_WRAPPER;
        if (!$wrapper instanceof $wrapperClass) {
            throw new AppCacheException('Invalid cached string metadata.');
        }

        return $wrapper;
    }
}
