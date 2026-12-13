<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Constraint\IsIdentical;

/**
 * FarahServerTestCaseTest
 *
 * @see FarahServerTestCase
 *
 * @internal
 */
final class FarahServerTestCaseTest extends FarahServerTestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(FarahServerTestCase::class), 'Failed to load class ' . FarahServerTestCase::class . '.');
    }
    
    /** @var array<string, FarahServer|\Symfony\Component\Panther\Client> */
    private static array $values = [];
    
    protected static function setUpServer(): void {
        self::$values['server'] = self::$server;
    }
    
    protected function setUpClient(): void {
        self::$values['client'] = $this->client;
    }
    
    #[Test]
    public function test_setUpServer(): void {
        $this->assertThat(self::$values['server'], new IsIdentical(self::$server));
    }
    
    #[Test]
    public function test_setUpClient(): void {
        $this->assertThat(self::$values['client'], new IsIdentical($this->client));
    }
}
