<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AbstractManifestTestTest
 *
 * @see AbstractManifestTest
 *
 * @internal
 *
 * @todo auto-generated
 */
final class AbstractManifestTestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractManifestTest::class), 'Failed to load class ' . AbstractManifestTest::class . '.');
    }
}