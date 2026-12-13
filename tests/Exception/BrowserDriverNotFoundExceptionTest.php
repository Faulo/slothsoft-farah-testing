<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Exception;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * BrowserDriverNotFoundExceptionTest
 *
 * @see BrowserDriverNotFoundException
 *
 * @internal
 *
 * @todo auto-generated
 */
final class BrowserDriverNotFoundExceptionTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(BrowserDriverNotFoundException::class), 'Failed to load class ' . BrowserDriverNotFoundException::class . '.');
    }
}