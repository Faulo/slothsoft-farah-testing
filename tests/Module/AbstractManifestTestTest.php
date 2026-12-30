<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ParameterFilterStrategy\AllowAllParameterFilter;
use Slothsoft\Farah\Module\Asset\ParameterSupplierStrategy\NullParameterSupplier;
use Slothsoft\Farah\Module\Asset\PathResolverStrategy\PathResolverStrategyInterface;
use Slothsoft\Farah\Module\Asset\ReferenceResolverStrategy\NullReferenceResolver;

/**
 * AbstractManifestTestTest
 *
 * @see AbstractManifestTest
 *
 * @internal
 */
final class AbstractManifestTestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractManifestTest::class), 'Failed to load class ' . AbstractManifestTest::class . '.');
    }
    
    #[Test]
    public function testManifestAllowsRequiredStrategyConstructorArguments(): void {
        $resolver = new class('child') implements PathResolverStrategyInterface {
            public function __construct(private readonly string $child) {
            }
            
            /** @return list<string> */
            public function loadChildren(AssetInterface $context): iterable {
                return [$this->child];
            }
            
            public function resolvePath(AssetInterface $context, string $name): LeanElement {
                return LeanElement::createOneFromArray('fragment', ['name' => $name]);
            }
        };
        $suite = new class('testClassImplementsPathResolverStrategy') extends AbstractManifestTest {
            protected static function loadTree(): LeanElement {
                return LeanElement::createOneFromArray('assets', []);
            }
        };
        $suite->testClassImplementsPathResolverStrategy($resolver::class);
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function testParameterFilterProviderReadsManifestAttribute(): void {
        $suite = new class('testClassImplementsParameterFilterStrategy') extends AbstractManifestTest {
            protected static function loadTree(): LeanElement {
                return LeanElement::createOneFromArray('assets', [], [
                    LeanElement::createOneFromArray('fragment', ['parameter-filter' => AllowAllParameterFilter::class])
                ]);
            }
        };
        $this->assertSame([AllowAllParameterFilter::class => [AllowAllParameterFilter::class]], $suite->customParameterFilterProvider());
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function testManifestChecksParameterSuppliersAndReferenceResolversIndependently(): void {
        $suite = new class('testClassImplementsParameterSupplierStrategy') extends AbstractManifestTest {
            protected static function loadTree(): LeanElement {
                return LeanElement::createOneFromArray('assets', [], [
                    LeanElement::createOneFromArray('fragment', [
                        'parameter-supplier' => NullParameterSupplier::class,
                        'reference-resolver' => NullReferenceResolver::class
                    ])
                ]);
            }
        };
        $this->assertSame([NullParameterSupplier::class => [NullParameterSupplier::class]], $suite::provideCustomParameterSuppliers());
        $this->assertSame([NullReferenceResolver::class => [NullReferenceResolver::class]], $suite::provideCustomReferenceResolvers());
        $suite->testClassImplementsParameterSupplierStrategy(NullParameterSupplier::class);
        $suite->testClassImplementsReferenceResolverStrategy(NullReferenceResolver::class);
        
        $this->expectException(ExpectationFailedException::class);
        $suite->testClassImplementsReferenceResolverStrategy(NullParameterSupplier::class);
    }
}
