<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * MockManifestTest
 *
 * @see MockManifest
 *
 * @internal
 *
 * @todo auto-generated
 */
final class MockManifestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(MockManifest::class), 'Failed to load class ' . MockManifest::class . '.');
    }
}