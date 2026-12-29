<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use DOMDocument;
use DOMElement;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\IO\Writable\Delegates\DOMWriterFromDocumentDelegate;
use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Exception\EmptyTransformationException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlArguments;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\Farah\Kernel;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Asset\ExecutableBuilderStrategy\ExecutableBuilderStrategyInterface;
use Slothsoft\Farah\Module\DOMWriter\DOMDocumentDOMWriter;
use Slothsoft\Farah\Module\Executable\ExecutableStrategies;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\DOMWriterResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\NullResultBuilder;
use Slothsoft\Farah\Module\Executable\ResultBuilderStrategy\ResultBuilderStrategyInterface;
use Slothsoft\Farah\Module\Manifest\AssetBuilderStrategy\DefaultAssetBuilder;
use Slothsoft\Farah\Module\Manifest\ManifestInterface;
use Slothsoft\Farah\Module\Manifest\ManifestStrategies;
use Slothsoft\Farah\Module\Manifest\ManifestVocabulary;
use Slothsoft\Farah\Module\Manifest\TreeLoaderStrategy\TreeLoaderStrategyInterface;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\Sites\Domain;

/**
 * AbstractSitemapTestTest
 *
 * @see AbstractSitemapTest
 *
 * @internal
 */
final class AbstractSitemapTestTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(AbstractSitemapTest::class), "Failed to load class 'Slothsoft\Farah\ModuleTests\AbstractSitemapTest'!");
    }
    
    private DOMDocument $sitesDocument;
    
    private function createSuT(string $version = '1.1'): StubSitemapTest {
        $siteXML = <<<EOT
        <domain xmlns="http://schema.slothsoft.net/farah/sitemap" xmlns:sfd="http://schema.slothsoft.net/farah/dictionary" name="test.slothsoft.net" vendor="slothsoft" module="test"
        	ref="domain-asset" status-active="" status-public="" sfd:languages="de-de en-us" version="$version">
        	<page name="test-page" ref="page-asset">
        		<file name="test-file" ref="file-asset" />
        	</page>
        </domain>
        EOT;
        
        $this->sitesDocument = new DOMDocument();
        $this->sitesDocument->loadXML($siteXML);
        
        $sitesBuilder = new DOMWriterResultBuilder(new DOMDocumentDOMWriter($this->sitesDocument));
        StubExecutableBuilder::$executables['/sitemap'] = $sitesBuilder;
        
        TestCache::instance(StubSitemapTest::class)->clear();
        
        $treeLoader = $this->createStub(TreeLoaderStrategyInterface::class);
        $treeLoader->method('loadTree')->willReturnCallback(function (ManifestInterface $context): LeanElement {
            $root = LeanElement::createOneFromArray(ManifestVocabulary::TAG_ASSET_ROOT, [], [
                LeanElement::createOneFromArray(ManifestVocabulary::TAG_CUSTOM_ASSET, [
                    ManifestVocabulary::ATTR_NAME => 'sitemap',
                    ManifestVocabulary::ATTR_EXECUTABLE_BUILDER => StubExecutableBuilder::class
                ]),
                LeanElement::createOneFromArray(ManifestVocabulary::TAG_CUSTOM_ASSET, [
                    ManifestVocabulary::ATTR_NAME => 'domain-asset',
                    ManifestVocabulary::ATTR_EXECUTABLE_BUILDER => StubExecutableBuilder::class
                ]),
                LeanElement::createOneFromArray(ManifestVocabulary::TAG_FRAGMENT, [
                    ManifestVocabulary::ATTR_NAME => 'page-asset',
                    ManifestVocabulary::ATTR_EXECUTABLE_BUILDER => StubExecutableBuilder::class
                ]),
                LeanElement::createOneFromArray(ManifestVocabulary::TAG_FRAGMENT, [
                    ManifestVocabulary::ATTR_NAME => 'file-asset',
                    ManifestVocabulary::ATTR_EXECUTABLE_BUILDER => StubExecutableBuilder::class
                ])
            ]);
            $context->normalizeManifestTree($root);
            return $root;
        });
        
        $module = FarahUrlAuthority::createFromVendorAndModule('slothsoft', 'test');
        
        $assetBuilder = new DefaultAssetBuilder($module);
        
        $manifest = new ManifestStrategies($treeLoader, $assetBuilder);
        
        Module::register($module, '.', $manifest);
        $sitemapUrl = FarahUrl::createFromReference('farah://slothsoft@test/sitemap');
        Kernel::setCurrentSitemap($sitemapUrl);
        StubSitemapTest::$sitesAsset = Module::resolveToAsset($sitemapUrl);
        
        return new StubSitemapTest($this->name());
    }
    
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('pageNodeProvider')]
    public function test_testPageMustHaveOneOfRefOrRedirectOrExt(string $xml, bool $isValid): void {
        $dom = new DOMHelper();
        $fragment = $dom->parse($xml);
        $pageNode = $fragment->firstChild;
        $this->assertInstanceOf(DOMElement::class, $pageNode);
        
        $sut = $this->createSuT();
        
        if (! $isValid) {
            $this->expectException(AssertionFailedError::class);
        }
        
        $sut->testPageMustHaveOneOfRefOrRedirectOrExt($pageNode);
    }
    
    /** @return iterable<string, array{string, bool}> */
    public static function pageNodeProvider(): iterable {
        yield 'page ref pass' => [
            '<page ref="/" />',
            true
        ];
        yield 'page redirect pass' => [
            '<page redirect="/" />',
            true
        ];
        yield 'page ext pass' => [
            '<page ext="/" />',
            true
        ];
        yield 'empty page raises error' => [
            '<page />',
            false
        ];
        yield 'page ref redirect raise error' => [
            '<page ref="/" redirect="/" />',
            false
        ];
        yield 'page ref ext raise error' => [
            '<page ref="/" ext="/" />',
            false
        ];
        yield 'page ext redirect raise error' => [
            '<page ext="/" redirect="/" />',
            false
        ];
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_getSitesDocument(): void {
        $sut = $this->createSuT();
        
        $this->assertEquals($this->sitesDocument, $sut->getSitesDocumentProtected());
    }
    
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('sitemapVersions')]
    public function test_pageNodeProvider(string $version): void {
        $sut = $this->createSuT($version);
        
        $actual = $sut->pageNodeProvider();
        
        $this->assertEquals([
            '/',
            '/test-page/',
            '/test-page/test-file'
        ], array_keys($actual));
    }
    
    /** @return iterable<string, array{string}> */
    public static function sitemapVersions(): iterable {
        yield 'legacy sitemap' => ['1.1'];
        yield 'runtime sitemap' => ['2.0'];
    }
    
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('sitemapVersions')]
    public function testDerivedSitemapSchema(string $version): void {
        $sut = $this->createSuT($version);
        $sut->testDomainIsValidAccordingToSchema();
        $this->addToAssertionCount(1);
    }
    
    /**
     * @param array<string, array{string, string}> $assetLinks
     */
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('pageAssetAndLinkProvider')]
    public function test_pageLinkProvider(string $assetPath, string $assetXML, array $assetLinks): void {
        $pageDocument = new DOMDocument();
        $pageDocument->loadXML($assetXML);
        StubExecutableBuilder::$executables[$assetPath] = new DOMWriterResultBuilder(new DOMDocumentDOMWriter($pageDocument));
        
        $sut = $this->createSuT();
        
        $actual = $sut->pageLinkProvider();
        
        $this->assertEquals($assetLinks, $actual);
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_pageLinkProvider_canWorkWithEmptyDocuments(): void {
        StubExecutableBuilder::$executables['/domain-asset'] = new DOMWriterResultBuilder(new DOMWriterFromDocumentDelegate(function (): DOMDocument {
            throw new EmptyTransformationException('/domain-asset');
        }));
        StubExecutableBuilder::$executables['/page-asset'] = new DOMWriterResultBuilder(new DOMWriterFromDocumentDelegate(function (): DOMDocument {
            return new DOMDocument();
        }));
        
        $sut = $this->createSuT();
        
        $actual = $sut->pageLinkProvider();
        
        $this->assertEquals([], $actual);
    }
    
    /** @return iterable<string, array{string, string, array<string, array{string, string}>}> */
    public static function pageAssetAndLinkProvider(): iterable {
        yield 'Skip links that are pages' => [
            '/page-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
            	<body>
            		<a href="/" />
            		<a href="/test-page/" />
            		<a href="/test-page/test-file" />
            	</body>
            </html>
            EOT,
            []
        ];
        
        yield 'Use XML namespace' => [
            '/file-asset',
            <<<EOT
            <html lang="">
                <img src="." alt=""/>
                <import href="." />
                <include schemaLocation="." />
            </html>
            EOT,
            []
        ];
        
        yield 'Find HTML header links' => [
            '/page-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
            	<head>
            		<link href="." />
            		<link href="" />
            		<script src="." />
            		<script src="" />
            	</head>
            </html>
            EOT,
            [
                "/test-page/ link href '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ link href ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ script src '.'" => [
                    '/test-page/',
                    '.'
                ]
            ]
        ];
        
        yield 'Find HTML body elements with required links' => [
            '/page-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
            	<body>
            		<a href="." />
            		<a href="" />
            		<img src="." alt="" />
            		<img src="" alt="" />
            		<iframe src="." />
            		<iframe src="" />
            		<source src="." />
            		<source src="" />
            		<track src="." />
            		<track src="" />
                    <embed src="." />
            		<embed src="" />
            	</body>
            </html>
            EOT,
            [
                "/test-page/ a href '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ a href ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ img src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ img src ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ iframe src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ iframe src ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ source src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ source src ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ track src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ track src ''" => [
                    '/test-page/',
                    ''
                ],
                "/test-page/ embed src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ embed src ''" => [
                    '/test-page/',
                    ''
                ]
            ]
        ];
        
        yield 'Find HTML body elements with optional links' => [
            '/page-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
            	<body>
            		<form action="." />
            		<form action="" />
            		<video src="." />
            		<video src="" />
            		<audio src="." />
            		<audio src="" />
            	</body>
            </html>
            EOT,
            [
                "/test-page/ form action '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ video src '.'" => [
                    '/test-page/',
                    '.'
                ],
                "/test-page/ audio src '.'" => [
                    '/test-page/',
                    '.'
                ]
            ]
        ];
        
        yield 'Include HTML special URIs' => [
            '/page-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
            	<body>
            		<a href="mailto:test@email" />
            		<img alt="" src="data:image/png;base64, iVBORw0KGgoAAAANSUhEUgAAAAUAAAAFCAYAAACNbyblAAAAHElEQVQI12P4//8/w38GIAXDIBKE0DHxgljNBAAO9TXL0Y4OHwAAAABJRU5ErkJggg==" />
            	</body>
            </html>
            EOT,
            [
                "/test-page/ a href 'mailto:test@email'" => [
                    '/test-page/',
                    'mailto:test@email'
                ],
                "/test-page/ img src 'data:image/png;base64, iVBORw0KGgoAAAANSUhEUgAAAAUAAAAFCAYAAACNbyblAAAAHElEQVQI12P4//8/w38GIAXDIBKE0DHxgljNBAAO9TXL0Y4OHwAAAABJRU5ErkJggg=='" => [
                    '/test-page/',
                    'data:image/png;base64, iVBORw0KGgoAAAANSUhEUgAAAAUAAAAFCAYAAACNbyblAAAAHElEQVQI12P4//8/w38GIAXDIBKE0DHxgljNBAAO9TXL0Y4OHwAAAABJRU5ErkJggg=='
                ]
            ]
        ];
        
        yield 'Find XSL links' => [
            '/file-asset',
            <<<EOT
            <stylesheet xmlns="http://www.w3.org/1999/XSL/Transform" version="1.0">
                <include href="." />
                <include href="" />
                <import href="." />
                <import href="" />
            </stylesheet>
            EOT,
            [
                "/test-page/test-file include href '.'" => [
                    '/test-page/test-file',
                    '.'
                ],
                "/test-page/test-file include href ''" => [
                    '/test-page/test-file',
                    ''
                ],
                "/test-page/test-file import href '.'" => [
                    '/test-page/test-file',
                    '.'
                ],
                "/test-page/test-file import href ''" => [
                    '/test-page/test-file',
                    ''
                ]
            ]
        ];
        
        yield 'Find XSD links' => [
            '/file-asset',
            <<<EOT
            <schema xmlns="http://www.w3.org/2001/XMLSchema">
                <include schemaLocation="." />
                <include schemaLocation="" />
                <import schemaLocation="." />
                <import schemaLocation="" />
            </schema>
            EOT,
            [
                "/test-page/test-file include schemaLocation '.'" => [
                    '/test-page/test-file',
                    '.'
                ],
                "/test-page/test-file include schemaLocation ''" => [
                    '/test-page/test-file',
                    ''
                ],
                "/test-page/test-file import schemaLocation '.'" => [
                    '/test-page/test-file',
                    '.'
                ]
            ]
        ];
        
        yield 'Find XInclude links' => [
            '/file-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" xmlns:xi="http://www.w3.org/2001/XInclude" lang="">
                <xi:include href="." />
                <xi:include href="" />
            </html>
            EOT,
            [
                "/test-page/test-file include href '.'" => [
                    '/test-page/test-file',
                    '.'
                ],
                "/test-page/test-file include href ''" => [
                    '/test-page/test-file',
                    ''
                ]
            ]
        ];
        
        yield 'Find data-* links' => [
            '/domain-asset',
            <<<EOT
            <html xmlns="http://www.w3.org/1999/xhtml" lang="">
                <a data-href="." />
                <img data-src="." alt="" />
            </html>
            EOT,
            [
                "/ a href '.'" => [
                    '/',
                    '.'
                ],
                "/ img src '.'" => [
                    '/',
                    '.'
                ]
            ]
        ];
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_pageLinkProvider_doesNotTouchSitemap(): void {
        $sut = $this->createSuT();
        
        $expectedSource = $this->sitesDocument->saveXML();
        $derived = Domain::createWithDefaultSitemap()->getDocument();
        $expectedDerived = $derived->saveXML();
        $this->assertNotSame($this->sitesDocument, $derived);
        
        $sut->pageLinkProvider();
        
        $this->assertSame($expectedSource, $this->sitesDocument->saveXML(), 'pageLinkProvider changed the source sitemap!');
        $this->assertSame($expectedDerived, $derived->saveXML(), 'pageLinkProvider changed the derived sitemap!');
    }
    
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('pageLinkProvider')]
    public function test_testPageHasValidLink(string $context, string $link, bool $isValid): void {
        $sut = $this->createSuT();
        
        if (! $isValid) {
            $this->expectException(AssertionFailedError::class);
        }
        
        $sut->testPageHasValidLink($context, $link);
    }
    
    /** @return iterable<string, array{string, string, bool}> */
    public static function pageLinkProvider(): iterable {
        yield '/ does exist' => [
            '/',
            '/',
            true
        ];
        yield '/test-page/ does exist' => [
            '/',
            '/test-page/',
            true
        ];
        yield '/test-page/test-file does exist' => [
            '/',
            '/test-page/test-file',
            true
        ];
        yield '/missing does not exist' => [
            '/',
            '/missing',
            false
        ];
        yield 'empty string does not exist' => [
            '/',
            '',
            false
        ];
        yield 'farah://slothsoft@test/ does exist' => [
            '/',
            'farah://slothsoft@test/',
            true
        ];
        yield 'farah://slothsoft@test/missing does not exist' => [
            '/',
            'farah://slothsoft@test/missing',
            false
        ];
        yield 'farah://slothsoft@test-missing/ does not exist' => [
            '/',
            'farah://slothsoft@test-missing/',
            false
        ];
        yield 'external host does exist' => [
            '/',
            'https://slothsoft.net/',
            true
        ];
        yield '/test-page has a missing slash' => [
            '/',
            '/test-page',
            false
        ];
        yield '/ => test-page does exist' => [
            '/',
            'test-page/',
            true
        ];
        yield '/test-page => test-file does exist' => [
            '/test-page/',
            'test-file',
            true
        ];
        yield '/test-page => .. does exist' => [
            '/test-page/',
            '..',
            true
        ];
        yield '/test-page/. does exist' => [
            '/test-page/',
            '.',
            true
        ];
        yield 'short mailto works' => [
            '/',
            'mailto:daniel.lio.schulz@gmail.com',
            true
        ];
        yield 'long mailto works' => [
            '/',
            'mailto:Daniel Schulz <daniel.lio.schulz@gmail.com>',
            true
        ];
    }
    
    /**
     * @param array<string, string|string[]> $headers
     */
    #[Test]
    #[RunInSeparateProcess]
    #[DataProvider('redirectLocationProvider')]
    public function test_testPageHasValidLink_checksRedirectLocation(array $headers, ?string $failureMessage = null): void {
        $builder = $this->createStub(ResultBuilderStrategyInterface::class);
        $builder->method('normalizeStreamIdentifier')->willReturnArgument(1);
        $builder->method('buildResultStrategies')->willThrowException(new HttpStatusException('Redirect', 302, null, $headers));
        StubExecutableBuilder::$executables['/page-asset'] = $builder;
        $sut = $this->createSuT();
        
        if ($failureMessage !== null) {
            $this->expectException(ExpectationFailedException::class);
            $this->expectExceptionMessage($failureMessage);
        }
        
        $sut->testPageHasValidLink('/', '/test-page/');
    }
    
    /** @return iterable<string, array{array<string, string|string[]>, 1?: string}> */
    public static function redirectLocationProvider(): iterable {
        yield 'string location' => [['location' => 'https://example.test/']];
        yield 'single array location' => [['location' => ['https://example.test/']]];
        yield 'relative location' => [['location' => ['/test-page/']], 'redirecting to another page on the server'];
        yield 'missing location' => [[], 'missing the "location" header'];
        yield 'empty location array' => [['location' => []], 'Expected exactly one "location" header value'];
        yield 'multiple locations' => [['location' => ['https://example.test/', 'https://other.test/']], 'Expected exactly one "location" header value'];
        yield 'malformed location' => [['location' => 'https:///'], 'malformed "location" header'];
    }
    
    #[Test]
    #[RunInSeparateProcess]
    public function test_testPageHasValidLink_decodesFragments(): void {
        try {
            StubExecutableBuilder::$executables['/page-page/'] = new DOMWriterResultBuilder(new DOMWriterFromDocumentDelegate(function (): DOMDocument {
                $doc = new DOMDocument();
                $doc->loadXML(<<<EOT
<document>
    <section id="foo/bar" />
</document>
EOT
                );
                return $doc;
            }));
            
            $sut = $this->createSuT();
            $sut->testPageHasValidLink('/test-page/', '#foo%2Fbar');
        } catch (ExpectationFailedException $e) {
            $this->fail("Should not have thrown: " . PHP_EOL . $e);
        }
    }
}

/**
 * Supplies executable strategies for sitemap regression fixtures.
 *
 * @internal
 */
final class StubExecutableBuilder implements ExecutableBuilderStrategyInterface {
    
    /** @var array<string, ResultBuilderStrategyInterface> */
    public static array $executables = [];
    
    public function buildExecutableStrategies(AssetInterface $context, FarahUrlArguments $args, mixed $typedArgs = null): ExecutableStrategies {
        return new ExecutableStrategies(self::$executables[(string) $context->getUrlPath()] ?? new NullResultBuilder());
    }
}

/**
 * StubSitemapTest
 *
 * @see AbstractSitemapTest
 *
 * @internal
 */
final class StubSitemapTest extends AbstractSitemapTest {
    
    public static AssetInterface $sitesAsset;
    
    protected static function loadSitesAsset(): AssetInterface {
        return self::$sitesAsset;
    }
    
    public function getSitesDocumentProtected(): DOMDocument {
        return $this->getSitesDocument();
    }
}
