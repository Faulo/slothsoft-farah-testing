<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AbstractXmlManifestTestTest
 *
 * @see AbstractXmlManifestTest
 *
 * @internal
 *
 * @todo auto-generated
 */
final class AbstractXmlManifestTestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractXmlManifestTest::class), 'Failed to load class ' . AbstractXmlManifestTest::class . '.');
    }
}