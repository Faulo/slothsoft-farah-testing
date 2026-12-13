<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * TestCacheTest
 *
 * @see TestCache
 *
 * @internal
 *
 * @todo auto-generated
 */
final class TestCacheTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(TestCache::class), 'Failed to load class ' . TestCache::class . '.');
    }
}