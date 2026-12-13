<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * AbstractTestCaseTest
 *
 * @see AbstractTestCase
 *
 * @internal
 *
 * @todo auto-generated
 */
final class AbstractTestCaseTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractTestCase::class), 'Failed to load class ' . AbstractTestCase::class . '.');
    }
}