<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Constraint\IsEqual;
use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\Asset\InstructionStrategy\InstructionStrategyInterface;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\ParameterFilterStrategyInterface;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Manifest\ManifestVocabulary;

/**
 * Reusable checks for manifest structure and registered strategy classes.
 */
abstract class AbstractManifestTest extends AbstractTestCase {
    
    abstract protected static function loadTree(): LeanElement;
    
    protected function getManifestRoot(): LeanElement {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('getManifestRoot', function () {
            return static::loadTree();
        });
    }
    
    protected function getManifestDocument(): DOMDocument {
        return $this->getManifestRoot()->toDocument();
    }
    
    #[Test]
    public function testHasRootElement(): void {
        $this->assertInstanceOf(LeanElement::class, $this->getManifestRoot());
    }
    
    #[Test]
    #[Depends('testHasRootElement')]
    public function testRootElementIsAssets(): void {
        $this->assertThat($this->getManifestRoot()->getTag(), new IsEqual(ManifestVocabulary::TAG_ASSET_ROOT));
    }
    
    #[Test]
    #[DataProvider('provideCustomPathResolvers')]
    public function testClassImplementsPathResolverStrategy(string $className): void {
        $this->assertTrue(class_exists($className));
        $this->assertInstanceOf(PathResolverStrategyInterface::class, new $className());
    }
    
    /**
     * @return non-empty-array<array-key, array{string}|array{}>
     */
    public static function provideCustomPathResolvers(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->customPathResolverProvider());
    }
    
    /**
     * @return array<array-key, array{string}>
     */
    public function customPathResolverProvider(): array {
        return $this->getAllAttributeValuesProvider(ManifestVocabulary::ATTR_PATH_RESOLVER);
    }
    
    #[Test]
    #[DataProvider('provideCustomExecutableBuilders')]
    public function testClassImplementsExecutableBuilderStrategy(string $className): void {
        $this->assertTrue(class_exists($className));
        $this->assertInstanceOf(ExecutableBuilderStrategyInterface::class, new $className());
    }
    
    /**
     * @return non-empty-array<array-key, array{string}|array{}>
     */
    public static function provideCustomExecutableBuilders(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->customExecutableBuilderProvider());
    }
    
    /**
     * @return array<array-key, array{string}>
     */
    public function customExecutableBuilderProvider(): array {
        return $this->getAllAttributeValuesProvider(ManifestVocabulary::ATTR_EXECUTABLE_BUILDER);
    }
    
    #[Test]
    #[DataProvider('provideCustomInstructions')]
    public function testClassImplementsInstructionStrategy(string $className): void {
        $this->assertTrue(class_exists($className));
        $this->assertInstanceOf(InstructionStrategyInterface::class, new $className());
    }
    
    /**
     * @return non-empty-array<array-key, array{string}|array{}>
     */
    public static function provideCustomInstructions(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->customInstructionProvider());
    }
    
    /**
     * @return array<array-key, array{string}>
     */
    public function customInstructionProvider(): array {
        return $this->getAllAttributeValuesProvider(ManifestVocabulary::ATTR_INSTRUCTION);
    }
    
    #[Test]
    #[DataProvider('provideCustomParameterFilters')]
    public function testClassImplementsParameterFilterStrategy(string $className): void {
        $this->assertTrue(class_exists($className));
        $this->assertInstanceOf(ParameterFilterStrategyInterface::class, new $className());
    }
    
    /**
     * @return non-empty-array<array-key, array{string}|array{}>
     */
    public static function provideCustomParameterFilters(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->customParameterFilterProvider());
    }
    
    /**
     * @return array<array-key, array{string}>
     */
    public function customParameterFilterProvider(): array {
        return $this->getAllAttributeValuesProvider(ManifestVocabulary::ATTR_PARAMETER_FILTER);
    }
    
    /**
     * @return iterable<string>
     */
    private function getAllAttributeValues(string $attributeName): iterable {
        $manifestDocument = $this->getManifestDocument();
        $nodeList = $manifestDocument->getElementsByTagName('*');
        foreach ($nodeList as $node) {
            if ($node->hasAttribute($attributeName)) {
                yield $node->getAttribute($attributeName);
            }
        }
    }
    
    /**
     * @return array<array-key, array{string}>
     */
    private function getAllAttributeValuesProvider(string $attributeName): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve("getAllAttributeValuesProvider $attributeName", function () use ($attributeName) {
            $provider = [];
            foreach ($this->getAllAttributeValues($attributeName) as $className) {
                $provider[$className] ??= [
                    $className
                ];
            }
            return $provider;
        });
    }
}

