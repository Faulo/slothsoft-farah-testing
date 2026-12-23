<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use DOMDocument;
use DOMElement;
use Ds\Set;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Constraint\IsEqual;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\MimeTypeDictionary;
use Slothsoft\Farah\Exception\EmptyTransformationException;
use Slothsoft\Farah\Exception\HttpDownloadException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\Exception\PageRedirectionException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\Kernel;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\Module\Result\ResultInterface;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\Farah\RequestStrategy\LookupPageStrategy;
use Slothsoft\Farah\Schema\SchemaLocator;
use Slothsoft\Farah\Sites\Domain;
use Throwable;

/**
 * Reusable checks for sitemap structure, page assets, and links.
 */
abstract class AbstractSitemapTest extends AbstractTestCase {
    
    private const SCHEMA_URL = 'farah://slothsoft@farah/schema/sitemap/';
    
    abstract protected static function loadSitesAsset(): AssetInterface;
    
    protected function getSitesAsset(): AssetInterface {
        $cache = TestCache::instance(get_class($this));
        
        $sitemap = $cache->retrieve('getSitesAsset', function () {
            return static::loadSitesAsset();
        });
        
        Kernel::setCurrentSitemap($sitemap->createUrl());
        
        return $sitemap;
    }
    
    protected function getSitesResult(): ResultInterface {
        return $this->getSitesAsset()
            ->lookupExecutable()
            ->lookupXmlResult();
    }
    
    protected function getSitesDocument(): DOMDocument {
        return $this->getSitesResult()
            ->lookupDOMWriter()
            ->toDocument();
    }
    
    protected function getSitesRoot(): DOMElement {
        $root = $this->getSitesDocument()->documentElement;
        $this->assertInstanceOf(DOMElement::class, $root);
        return $root;
    }
    
    /**
     * @return array<string, FarahUrl>
     */
    protected function getSitesIncludes(): array {
        $ret = [];
        $result = $this->getSitesResult();
        $url = $result->createUrl();
        $document = $result->lookupDOMWriter()->toDocument();
        $ret[(string) $url] = $url;
        $this->getSitesIncludesCrawl($ret, $url, $document);
        return $ret;
    }
    
    /**
     * @param array<string, FarahUrl> $ret
     */
    protected function getSitesIncludesCrawl(array &$ret, FarahUrl $parentUrl, DOMDocument $document): void {
        $nodeList = $document->getElementsByTagNameNS(DOMHelper::NS_FARAH_SITES, Domain::TAG_INCLUDE_PAGES);
        foreach ($nodeList as $node) {
            $url = FarahUrl::createFromReference($node->getAttribute(Domain::ATTR_REFERENCE), $parentUrl);
            $ret[(string) $url] = $url;
            trigger_error("<include-pages> is deprecated (referencing $url)", E_USER_DEPRECATED);
            try {
                $document = Module::resolveToDOMWriter($url)->toDocument();
                $this->getSitesIncludesCrawl($ret, $url, $document);
            } catch (Throwable $e) {
            }
        }
    }
    
    protected function getDomain(): Domain {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('getDomain', function () {
            return Domain::createWithDefaultSitemap();
        });
    }
    
    protected function getDomainDocument(): DOMDocument {
        return $this->getDomain()->getDocument();
    }
    
    /** @throws \Exception */
    #[Test]
    public function testDomainIsValidAccordingToSchema(): void {
        $document = $this->getDomainDocument();
        $schema = (new SchemaLocator())->findSchemaLocation($document);
        $this->assertNotNull($schema, 'The derived sitemap must identify its schema.');
        $this->assertSchema($document, $schema);
    }
    
    #[Test]
    public function testHasRootElement(): DOMElement {
        $rootElement = $this->getSitesDocument()->documentElement;
        $this->assertInstanceOf(DOMElement::class, $rootElement);
        return $rootElement;
    }
    
    #[Test]
    #[Depends('testHasRootElement')]
    public function testRootElementIsDomain(DOMElement $rootElement): void {
        $this->assertThat($rootElement->namespaceURI, new IsEqual(DOMHelper::NS_FARAH_SITES));
        $this->assertThat($rootElement->localName, new IsEqual(Domain::TAG_DOMAIN));
    }
    
    #[Test]
    #[Depends('testHasRootElement')]
    public function testSchemaExists(DOMElement $rootElement): string {
        $version = $rootElement->hasAttribute('version') ? $rootElement->getAttribute('version') : '1.0';
        $path = self::SCHEMA_URL . $version;
        $this->assertFileExists($path, 'Schema file not found!');
        return $path;
    }
    
    #[Test]
    #[Depends('testSchemaExists')]
    public function testSchemaIsValidXml(string $path): DOMDocument {
        $dom = new DOMHelper();
        $document = $dom->load($path);
        $this->addToAssertionCount(1);
        return $document;
    }
    
    #[Test]
    #[Depends('testSchemaIsValidXml')]
    public function testSitesIsValidAccordingToSchema(DOMDocument $schemaDocument): DOMDocument {
        $document = $this->getSitesDocument();
        $this->assertNotNull($schemaDocument->documentURI);
        $this->assertSchema($document, $schemaDocument->documentURI);
        return $document;
    }
    
    #[Test]
    #[DataProvider('provideIncludes')]
    public function testIncludeExists(FarahUrl $url): void {
        try {
            $document = Module::resolveToDOMWriter($url)->toDocument();
            $this->assertInstanceOf(DOMElement::class, $document->documentElement);
        } catch (Throwable $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[Depends('testIncludeExists')]
    #[DataProvider('provideIncludes')]
    public function testIncludeIsValidAccordingToSchema(FarahUrl $url): void {
        $document = Module::resolveToDOMWriter($url)->toDocument();
        $this->assertInstanceOf(DOMElement::class, $document->documentElement);
        $schema = $this->testSchemaExists($document->documentElement);
        $this->assertSchema($document, $schema);
    }
    
    /**
     * @return non-empty-array<array-key, array{FarahUrl}|array{}>
     */
    public static function provideIncludes(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->includeProvider());
    }
    
    /**
     * @return array<string, array{FarahUrl}>
     */
    public function includeProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('includeProvider', function () {
            $provider = [];
            foreach ($this->getSitesIncludes() as $key => $url) {
                $provider[$key] ??= [
                    $url
                ];
            }
            return $provider;
        });
    }
    
    #[Test]
    #[Depends('testIncludeExists')]
    #[DataProvider('providePageNodes')]
    public function testPageMustHaveOneOfRefOrRedirectOrExt(DOMElement $node): void {
        if ($node->hasAttribute('ref')) {
            $this->assertFalse($node->hasAttribute('redirect'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertFalse($node->hasAttribute('ext'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertNotEmpty($node->getAttribute('ref'), '<page> ref must not be empty.');
            return;
        }
        
        if ($node->hasAttribute('redirect')) {
            $this->assertFalse($node->hasAttribute('ref'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertFalse($node->hasAttribute('ext'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertNotEmpty($node->getAttribute('redirect'), '<page> redirect must not be empty.');
            return;
        }
        
        if ($node->hasAttribute('ext')) {
            $this->assertFalse($node->hasAttribute('ref'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertFalse($node->hasAttribute('redirect'), '<page> must only have one of [ref, redirect, ext].');
            $this->assertNotEmpty($node->getAttribute('ext'), '<page> ext must not be empty.');
            return;
        }
        
        $this->fail('<page> must have either ref or redirect or ext attribute.' . PHP_EOL . $node->ownerDocument?->saveXML($node));
    }
    
    /**
     * @deprecated
     */
    #[Test]
    #[Depends('testPageMustHaveOneOfRefOrRedirectOrExt')]
    #[DataProvider('providePageNodes')]
    public function testPageResultExists(DOMElement $node): void {
        $path = $node->getAttribute('uri');
        if ($node->hasAttribute('ref')) {
            $this->assertEquals($node, $this->getDomain()
                ->lookupPageNode($path));
            
            $this->getDomain()->setCurrentPageNode($node);
            $url = $this->getDomain()->lookupAssetUrl($node);
            $this->assertAsset($url);
        } else {
            $this->expectException(PageRedirectionException::class);
            $this->getDomain()->lookupPageNode($path);
        }
    }
    
    private function assertAsset(FarahUrl $url): void {
        try {
            $result = Module::resolveToResult($url);
            $mimeType = $result->lookupMimeType();
        } catch (Throwable $e) {
            $this->failException($e);
            return;
        }
        
        $this->assertNotEquals('', $mimeType, "Asset '$url' did not produce a mime type!");
    }
    
    private function loadAsset(FarahUrl $url): ?ResultInterface {
        try {
            $result = Module::resolveToResult($url);
            $mimeType = $result->lookupMimeType();
            return $mimeType === '' ? null : $result;
        } catch (Throwable $e) {
            return null;
        }
    }
    
    #[Test]
    #[DataProvider('providePageLinks')]
    public function testPageHasValidLink(string $context, string $link): void {
        try {
            $this->assertNotEquals('', $link, 'Link must not be empty');
            
            if (str_starts_with($link, 'mailto:')) {
                $this->assertMatchesRegularExpression('~^mailto:.+$~', $link);
                return;
            }
            
            $uri = UriResolver::resolve(new Uri($context), new Uri($link));
            
            if ($uri->getScheme() === 'farah') {
                $this->assertFileExists((string) $uri);
                return;
            }
            
            if ($uri->getHost()) {
                // external links are assumed to be fine
                return;
            }
            
            $request = MessageFactory::createCustomRequest('GET', $uri);
            
            if (preg_match('~^/[^/]+@[^/]+~', $uri->getPath())) {
                $requestStrategy = new LookupAssetStrategy();
            } else {
                $requestStrategy = new LookupPageStrategy();
            }
            
            $url = $requestStrategy->createUrl($request);
            $result = Module::resolveToResult($url);
            if ($id = $uri->getFragment()) {
                $id = rawurldecode($id);
                $xpath = DOMHelper::loadXPath($result->lookupDOMWriter()->toDocument());
                $ids = [];
                foreach ($xpath->evaluate('//*[@id]') as $node) {
                    $ids[] = $node->getAttribute('id');
                }
                $this->assertContains($id, $ids, sprintf('Expected page "%s" to have 1 element with ID "%s".%s  IDs found: [%s]', $context, $id, PHP_EOL, implode(', ', $ids)));
            }
        } catch (HttpDownloadException $e) {
            $e->getResult()
                ->lookupStreamWriter()
                ->toStream();
            $this->addToAssertionCount(1);
        } catch (HttpStatusException $e) {
            $message = sprintf('Resolving link lead to HTTP status "%d":%s%s', $e->getCode(), PHP_EOL, $e->getMessage());
            switch ($e->getCode()) {
                case 302:
                case 307:
                case 308:
                    $headers = $e->getAdditionalHeaders();
                    $this->assertArrayHasKey('location', $headers, $message . PHP_EOL . 'But was missing the "location" header!');
                    $location = $headers['location'];
                    if (is_array($location)) {
                        $this->assertCount(1, $location, $message . PHP_EOL . 'Expected exactly one "location" header value!');
                        $location = array_values($location)[0];
                    }
                    $host = parse_url($location, PHP_URL_HOST);
                    $this->assertNotFalse($host, $message . PHP_EOL . 'But had a malformed "location" header!');
                    $this->assertNotNull($host, $message . PHP_EOL . 'But was redirecting to another page on the server!');
                    break;
                default:
                    $this->assertLessThan(400, $e->getCode(), $message);
                    break;
            }
        }
    }
    
    private const PAGE_NODE_TAGS = [
        Domain::TAG_DOMAIN,
        Domain::TAG_PAGE,
        Domain::TAG_FILE
    ];
    
    /**
     * @return non-empty-array<array-key, array{DOMElement}|array{}>
     */
    public static function providePageNodes(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->pageNodeProvider());
    }
    
    /**
     * @return array<array-key, array{DOMElement}>
     */
    public function pageNodeProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('pageNodeProvider', function () {
            $provider = [];
            $document = $this->getDomainDocument();
            $namespace = $document->documentElement->namespaceURI ?? DOMHelper::NS_FARAH_SITES;
            foreach (self::PAGE_NODE_TAGS as $tag) {
                foreach ($document->getElementsByTagNameNS($namespace, $tag) as $node) {
                    $uri = $node->getAttribute('uri');
                    $provider[$uri] ??= [
                        $node
                    ];
                }
            }
            return $provider;
        });
    }
    
    /**
     * @return non-empty-array<array-key, array{int|string, string}|array{}>
     */
    public static function providePageLinks(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->pageLinkProvider());
    }
    
    /**
     * @return array<string, array{int|string, string}>
     */
    public function pageLinkProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('pageLinkProvider', function () {
            $provider = [];
            $pages = $this->pageNodeProvider();
            $crawler = new LinkCrawler(new Set(array_keys($pages)));
            foreach ($pages as $page => $args) {
                $node = $args[0];
                
                if ($node->hasAttribute('ref')) {
                    Module::clearAllCachedAssets();
                    
                    $this->getDomain()
                        ->setCurrentPageNode($node);
                    
                    $url = $this->getDomain()
                        ->lookupAssetUrl($node);
                    
                    try {
                        if (file_exists((string) $url) and $result = $this->loadAsset($url)) {
                            $mime = $result->lookupMimeType();
                            
                            if (MimeTypeDictionary::isXml($mime)) {
                                $document = $result->lookupDOMWriter()
                                    ->toDocument();
                                
                                foreach ($crawler->crawlDocument($document) as $reference => $link) {
                                    $provider["$page $reference"] ??= [
                                        $page,
                                        $link
                                    ];
                                }
                            }
                        }
                    } catch (EmptyTransformationException $e) {
                    }
                    
                    $this->getDomain()
                        ->clearCurrentPageNode();
                    
                    Module::clearAllCachedAssets();
                }
            }
            return $provider;
        });
    }
}

