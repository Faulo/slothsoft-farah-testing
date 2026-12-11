<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting;

use PHPUnit\Framework\Constraint\IsEqual;
use PHPUnit\Framework\TestCase;

/**
 * TestUtilsTest
 *
 * @see TestUtils
 */
final class TestUtilsTest extends TestCase {
    
    /**
     * @test
     * @dataProvider provideDirectories
     */
    public function test_changeWorkingDirectoryToComposerRoot(string $directory): void {
        chdir($directory);
        
        TestUtils::changeWorkingDirectoryToComposerRoot();
        
        $expected = realpath(__DIR__ . '/..');
        
        $this->assertThat(getcwd(), new IsEqual($expected));
    }
    
    /** @return iterable<string, array{string}> */
    public static function provideDirectories(): iterable {
        yield 'do nothing in root' => [
            __DIR__ . '/..'
        ];
        
        yield 'find from package' => [
            __DIR__
        ];
    }
}
