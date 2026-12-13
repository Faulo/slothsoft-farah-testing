<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Constraints;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\IO\FileInfoFactory;

/**
 * FileEqualsFileTest
 *
 * @see FileEqualsFile
 *
 * @internal
 */
final class FileEqualsFileTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(FileEqualsFile::class), "Failed to load class 'Slothsoft\FarahTesting\Constraints\FileEqualsFile'!");
    }
    
    #[Test]
    public function test_evaluate_true(): void {
        $a = FileInfoFactory::createTempFile();
        file_put_contents((string) $a, 'a');
        $b = FileInfoFactory::createTempFile();
        file_put_contents((string) $b, 'a');
        
        $sut = new FileEqualsFile($a);
        $actual = $sut->evaluate($b, '', true);
        
        $this->assertTrue($actual);
    }
    
    #[Test]
    public function test_evaluate_false(): void {
        $a = FileInfoFactory::createTempFile();
        file_put_contents((string) $a, 'a');
        $b = FileInfoFactory::createTempFile();
        file_put_contents((string) $b, 'b');
        
        $sut = new FileEqualsFile($a);
        $actual = $sut->evaluate($b, '', true);
        
        $this->assertFalse($actual);
    }
    
    #[Test]
    public function test_evaluate_returnsFalseWhenExpectedFileDoesNotExist(): void {
        $expected = FileInfoFactory::createTempFile();
        $actual = FileInfoFactory::createTempFile();
        file_put_contents((string) $actual, 'a');
        
        $sut = new FileEqualsFile($expected);
        
        $this->assertFalse($sut->evaluate($actual, '', true));
    }
    
    #[Test]
    public function test_evaluate_reportsMissingExpectedFile(): void {
        $expected = FileInfoFactory::createTempFile();
        $actual = FileInfoFactory::createTempFile();
        file_put_contents((string) $actual, 'a');
        
        $sut = new FileEqualsFile($expected);
        
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(sprintf("Expected file '%s' does not exist.", $expected));
        
        $sut->evaluate($actual);
    }
    
    #[Test]
    public function test_evaluate_reportsMissingActualFile(): void {
        $expected = FileInfoFactory::createTempFile();
        $actual = FileInfoFactory::createTempFile();
        file_put_contents((string) $expected, 'a');
        
        $sut = new FileEqualsFile($expected);
        
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage(sprintf("Actual file '%s' does not exist.", $actual));
        
        $sut->evaluate($actual);
    }
}
