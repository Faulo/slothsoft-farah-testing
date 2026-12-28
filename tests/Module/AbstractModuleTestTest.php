<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\Farah\Module\Module;

/**
 * AbstractModuleTestTest
 *
 * @see AbstractModuleTest
 *
 * @internal
 */
final class AbstractModuleTestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractModuleTest::class), "Failed to load class 'Slothsoft\FarahTesting\Module\AbstractModuleTest'!");
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function testValidAssetReferenceCountsAsAnAssertion(): void {
        $sut = $this->createModuleTest();
        $context = FarahUrl::createFromReference('farah://slothsoft@farah/');
        
        $sut->testAssetReferenceIsValid('schema/', $context);
        
        $this->assertSame(1, $sut->numberOfAssertionsPerformed());
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function testInvalidAssetReferenceStillFails(): void {
        $sut = $this->createModuleTest();
        $context = FarahUrl::createFromReference('farah://slothsoft@farah/');
        
        $this->expectException(AssertionFailedError::class);
        
        $sut->testAssetReferenceIsValid('https://example.com/', $context);
    }
    
    #[Test]
    public function testAssetHasValidLinkPercentDecodesFragmentId(): void {
        $context = temp_file(__NAMESPACE__);
        
        file_put_contents($context, <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<document>
    <section id="foo/bar" />
</document>
XML
        );
        
        try {
            $sut = $this->createModuleTest();
            $sut->testAssetHasValidLink($context, '#foo%2Fbar');
        } catch (ExpectationFailedException $e) {
            $this->fail("Should not have thrown: " . PHP_EOL . $e);
        } finally {
            unlink($context);
        }
    }
    
    #[Test]
    #[TestWith(['example-domain?unknown=value', 'example-domain'])]
    #[TestWith(['xsl/html?includes=embed', 'xsl/html?includes=embed'])]
    #[RunInSeparateProcess]
    public function testDocumentUriCheckUsesSanitizedArguments(string $reference, string $canonical): void {
        $sut = $this->createModuleTest();
        $url = FarahUrl::createFromReference('farah://slothsoft@farah/' . $reference);
        
        $sut->testLocalResultDocumentUriMatchesRealUrl($url);
        
        $this->assertSame('farah://slothsoft@farah/' . $canonical, (string) Module::resolveToResult($url)->createRealUrl());
    }
    
    #[Test]
    #[TestWith(['example-page#html'])]
    #[TestWith(['current-sitemap/json'])]
    #[TestWith(['example-page#xsl-source'])]
    #[RunInSeparateProcess]
    public function testDocumentUriCheckSkipsNonXmlAndNamedStreams(string $reference): void {
        $url = FarahUrl::createFromReference('farah://slothsoft@farah/' . $reference);
        try {
            $this->createModuleTest()->testLocalResultDocumentUriMatchesRealUrl($url);
            $this->fail("Expected the URI check to skip '$url'.");
        } catch (SkippedTest $skip) {
            $this->assertStringContainsString((string) $url, $skip->getMessage());
        }
    }
    
    #[Test]
    #[TestWith([null])]
    #[TestWith(['file:///cache/document.xml'])]
    #[TestWith(['farah://other@module/document'])]
    #[TestWith(['farah://slothsoft@farah/example-domain#xml'])]
    #[RunInSeparateProcess]
    public function testDocumentUriCheckRejectsWrongIdentity(?string $uri): void {
        $sut = $this->createModuleTest();
        $url = FarahUrl::createFromReference('farah://slothsoft@farah/example-domain');
        $document = Module::resolveToDOMWriter($url)->toDocument();
        $document->documentURI = $uri;
        
        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('must match its canonical default XML URL');
        
        $sut->testLocalResultDocumentUriMatchesRealUrl($url);
    }
    
    private function createModuleTest(): AbstractModuleTest {
        return new class ($this->name()) extends AbstractModuleTest {
            protected static function getManifestAuthority(): FarahUrlAuthority {
                return FarahUrlAuthority::createFromVendorAndModule('slothsoft', 'farah');
            }
        };
    }
}
