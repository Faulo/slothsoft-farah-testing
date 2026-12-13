<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use DOMDocument;
use Exception;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\Schema\SchemaLocator;
use Slothsoft\FarahTesting\Constraints\DOMDocumentIsValidAccordingToSchema;
use Slothsoft\FarahTesting\TestUtils;
use Throwable;

/**
 * Shared assertions, reflection helpers, and empty-provider handling.
 *
 * @phpstan-consistent-constructor
 */
class AbstractTestCase extends TestCase {
    
    private const NO_TEST_CASES = 'no applicable cases';
    
    /**
     * @throws Exception
     */
    public static function setUpBeforeClass(): void {
        TestUtils::changeWorkingDirectoryToComposerRoot();
    }
    
    /**
     * @template T of array
     * @param array<array-key, T> $cases
     * @return non-empty-array<array-key, T|array{}>
     */
    protected static function testCasesOrSkip(array $cases): array {
        return $cases ?: [self::NO_TEST_CASES => []];
    }
    
    #[Before]
    final protected function skipMissingTestCases(): void {
        // PHPUnit rejects empty providers before running the test.
        if ($this->dataName() === self::NO_TEST_CASES && $this->providedData() === []) {
            $this->markTestSkipped('No applicable cases were found.');
        }
    }
    
    protected function failException(Throwable $e): void {
        $this->fail(sprintf('%s:%s%s%s%s', get_class($e), PHP_EOL, $e->getMessage(), PHP_EOL, $e->getTraceAsString()));
    }
    
    protected function getObjectProperty(object $target, string $name): mixed {
        $getProperty = function (string $name): mixed {
            return $this->$name;
        };
        $getProperty = $getProperty->bindTo($target, get_class($target));
        return $getProperty($name);
    }
    
    protected function getObjectMethod(object $target, string $name, mixed ...$args): mixed {
        $getProperty = function (string $name, array $args): mixed {
            return $this->$name(...$args);
        };
        $getProperty = $getProperty->bindTo($target, get_class($target));
        return $getProperty($name, $args);
    }
    
    /**
     * @throws Exception
     */
    protected function findSchemaLocation(DOMDocument $document): ?string {
        $locator = new SchemaLocator();
        return $locator->findSchemaLocation($document);
    }
    
    protected function assertSchema(DOMDocument $document, string $schema): void {
        $this->assertThat($document, new DOMDocumentIsValidAccordingToSchema($schema));
    }
}

