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
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\MimeTypeDictionary;
use Slothsoft\Farah\Exception\AssetPathNotFoundException;
use Slothsoft\Farah\Exception\EmptyTransformationException;
use Slothsoft\Farah\Exception\HttpDownloadException;
use Slothsoft\Farah\Exception\HttpStatusException;
use Slothsoft\Farah\Exception\MalformedUrlException;
use Slothsoft\Farah\Exception\ModuleNotFoundException;
use Slothsoft\Farah\Exception\ProtocolNotSupportedException;
use Slothsoft\Farah\FarahUrl\FarahUrl;
use Slothsoft\Farah\FarahUrl\FarahUrlAuthority;
use Slothsoft\Farah\FarahUrl\FarahUrlPath;
use Slothsoft\Farah\Http\MessageFactory;
use Slothsoft\Farah\Module\Asset\AssetInterface;
use Slothsoft\Farah\Module\Manifest\Manifest;
use Slothsoft\Farah\Module\Manifest\ManifestInterface;
use Slothsoft\Farah\Module\Module;
use Slothsoft\Farah\RequestStrategy\LookupAssetStrategy;
use Slothsoft\FarahTesting\Constraints\DOMDocumentIsValidAccordingToSchema;
use Throwable;

/**
 * Reusable checks for module assets, results, references, and links.
 */
abstract class AbstractModuleTest extends AbstractTestCase {
    
    abstract protected static function getManifestAuthority(): FarahUrlAuthority;
    
    protected function getManifest(): ManifestInterface {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('getManifest', function () {
            return Module::resolveToManifest($this->getManifestUrl());
        });
    }
    
    protected function getManifestUrl(): FarahUrl {
        return FarahUrl::createFromComponents(static::getManifestAuthority());
    }
    
    protected function getManifestAsset(): AssetInterface {
        return $this->getManifest()->lookupAsset('/');
    }
    
    protected function getManifestDocument(): DOMDocument {
        return $this->getManifestMethod('getRootElement')->toDocument();
    }
    
    protected function getManifestProperty(string $name): mixed {
        return $this->getObjectProperty($this->getManifest(), $name);
    }
    
    protected function getManifestMethod(string $name): mixed {
        return $this->getObjectMethod($this->getManifest(), $name);
    }
    
    #[Test]
    #[DataProvider('provideAssetReferences')]
    public function testAssetReferenceIsValid(string $ref, FarahUrl $context): void {
        try {
            FarahUrl::createFromReference($ref, $context);
            $this->addToAssertionCount(1);
        } catch (MalformedUrlException|ProtocolNotSupportedException $e) {
            $this->failException($e);
        }
    }
    
    /**
     * @return non-empty-array<array-key, array{string, FarahUrl}|array{}>
     */
    public static function provideAssetReferences(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->assetReferenceProvider());
    }
    
    /**
     * @return array<array-key, array{string, FarahUrl}>
     */
    public function assetReferenceProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('assetReferenceProvider', function () {
            $provider = [];
            foreach ($this->getReferencedAssetReferences() as $context => $path) {
                $key = (string) $path;
                $provider[$key] ??= [
                    $path,
                    $context
                ];
            }
            return $provider;
        });
    }
    
    /**
     * @return non-empty-array<array-key, array{FarahUrl}|array{}>
     */
    public static function provideAssetReferenceUrls(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->assetReferenceUrlProvider());
    }
    
    /**
     * @return array<array-key, array{FarahUrl}>
     */
    public function assetReferenceUrlProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('assetReferenceUrlProvider', function () {
            $provider = [];
            /**
             * @var FarahUrl $context
             * @var string $ref
             */
            foreach ($this->getReferencedAssetReferences() as $context => $ref) {
                try {
                    $url = FarahUrl::createFromReference($ref, $context);
                    $key = (string) $url;
                    $provider[$key] ??= [
                        $url
                    ];
                } catch (Throwable $e) {
                }
            }
            return $provider;
        });
    }
    
    /**
     * @return iterable<FarahUrl, string>
     */
    private function getReferencedAssetReferences(): iterable {
        $manifestDocument = $this->getManifestDocument();
        $nodeList = $manifestDocument->getElementsByTagName('*');
        foreach ($nodeList as $node) {
            if ($node->hasAttribute(Manifest::ATTR_REFERENCE)) {
                yield $this->getContextUrlForManifestNode($node) => $node->getAttribute(Manifest::ATTR_REFERENCE);
            }
        }
    }
    
    private function getContextUrlForManifestNode(DOMElement $node): FarahUrl {
        $path = [];
        while ($node->parentNode instanceof DOMElement) {
            if ($node->hasAttribute(Manifest::ATTR_NAME)) {
                $path[] = $node->getAttribute(Manifest::ATTR_NAME);
            } else {
                $path[] = '*';
            }
            $node = $node->parentNode;
        }
        $path = array_reverse($path);
        $path = FarahUrlPath::createFromSegments($path);
        return $this->getManifestUrl()->withAssetPath($path);
    }
    
    #[Test]
    #[DataProvider('provideAssetReferenceUrls')]
    public function testReferencedModuleExists(FarahUrl $url): void {
        try {
            Module::resolveToManifest($url);
            $this->addToAssertionCount(1);
        } catch (ModuleNotFoundException $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideAssetReferenceUrls')]
    public function testReferencedAssetExists(FarahUrl $url): void {
        try {
            Module::resolveToAsset($url);
            $this->addToAssertionCount(1);
        } catch (ModuleNotFoundException $e) {
            $this->addToAssertionCount(1);
        } catch (AssetPathNotFoundException $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideAssetReferenceUrls')]
    public function testReferencedExecutableExists(FarahUrl $url): void {
        try {
            Module::resolveToExecutable($url);
            $this->addToAssertionCount(1);
        } catch (ModuleNotFoundException|AssetPathNotFoundException $e) {
            $this->addToAssertionCount(1);
        } catch (Throwable $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideAssetReferenceUrls')]
    public function testReferencedResultExists(FarahUrl $url): void {
        try {
            Module::resolveToResult($url);
            $this->addToAssertionCount(1);
        } catch (Throwable $e) {
            $this->failException($e);
        }
    }
    
    /**
     * @return non-empty-array<array-key, array{FarahUrl}|array{}>
     */
    public static function provideLocalAssetUrls(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->assetLocalUrlProvider());
    }
    
    /**
     * @return array<array-key, array{FarahUrl}>
     */
    public function assetLocalUrlProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('assetLocalUrlProvider', function () {
            $provider = [];
            foreach ($this->getLocalAssetPaths() as $path) {
                try {
                    $url = $this->getManifest()
                        ->createUrl($path);
                    $key = (string) $url;
                    $provider[$key] ??= [
                        $url
                    ];
                } catch (Throwable $e) {
                }
            }
            return $provider;
        });
    }
    
    /**
     * @return iterable<FarahUrlPath>
     */
    private function getLocalAssetPaths(): iterable {
        yield from $this->buildPathIndex($this->getManifestAsset());
    }
    
    /**
     * @return iterable<FarahUrlPath>
     */
    private function buildPathIndex(AssetInterface $asset): iterable {
        if ($asset->isImportSelfInstruction()) {
            return;
        }
        if ($asset->isImportChildrenInstruction()) {
            return;
        }
        if ($asset->createUrl()->getAssetAuthority() !== static::getManifestAuthority()) {
            return;
        }
        
        yield $asset->getUrlPath();
        foreach ($asset->getAssetChildren() as $childAsset) {
            yield from $this->buildPathIndex($childAsset);
        }
    }
    
    #[Test]
    #[DataProvider('provideLocalAssetUrls')]
    public function testLocalAssetExists(FarahUrl $url): void {
        try {
            Module::resolveToAsset($url);
            $this->addToAssertionCount(1);
        } catch (ModuleNotFoundException $e) {
            $this->addToAssertionCount(1);
        } catch (AssetPathNotFoundException $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideLocalAssetUrls')]
    public function testLocalExecutableExists(FarahUrl $url): void {
        try {
            Module::resolveToExecutable($url);
            $this->addToAssertionCount(1);
        } catch (ModuleNotFoundException|AssetPathNotFoundException $e) {
            $this->addToAssertionCount(1);
        } catch (Throwable $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideLocalAssetUrls')]
    public function testLocalResultExists(FarahUrl $url): void {
        try {
            Module::resolveToResult($url);
            $this->addToAssertionCount(1);
        } catch (Throwable $e) {
            $this->failException($e);
        }
    }
    
    #[Test]
    #[DataProvider('provideLocalAssetUrls')]
    public function testLocalResultDocumentUriMatchesRealUrl(FarahUrl $url): void {
        $result = Module::resolveToResult($url);
        $mimeType = $result->lookupMimeType();
        if (! MimeTypeDictionary::isXml($mimeType) && ! MimeTypeDictionary::isHtml($mimeType)) {
            $this->markTestSkipped("Won't inspect a DOM document for non-XML/HTML resource '$url' with mime type '$mimeType'");
        }
        
        $document = $result->lookupDOMWriter()->toDocument();
        $expected = $result->createRealUrl();
        $actual = FarahUrl::createFromReference($document->documentURI);
        $this->assertSame(
            $expected->getAssetAuthority(),
            $actual->getAssetAuthority(),
            sprintf('DOM document URI for "%s" must match its resolved URL without the stream identifier.', $url)
        );
        $this->assertSame(
            $expected->getAssetPath(),
            $actual->getAssetPath(),
            sprintf('DOM document URI for "%s" must match its resolved URL without the stream identifier.', $url)
        );
        $this->assertSame(
            $expected->getQueryArguments(),
            $actual->getQueryArguments(),
            sprintf('DOM document URI for "%s" must match its resolved URL without the stream identifier.', $url)
        );
    }
    
    #[Test]
    #[Depends('testLocalResultExists')]
    #[DataProvider('provideLocalAssetUrls')]
    public function testLocalResultIsValidAccordingToSchema(FarahUrl $url): void {
        $mimeType = Module::resolveToResult($url)->lookupMimeType();
        
        if (! MimeTypeDictionary::isXml($mimeType)) {
            $this->markTestSkipped("Won't attempt to validate non-XML resource '$url' with mime type '$mimeType'");
        }
        
        $this->assertThat($url, new DOMDocumentIsValidAccordingToSchema());
    }
    
    #[Test]
    #[DataProvider('provideAssetLinks')]
    public function testAssetHasValidLink(string $context, string $link): void {
        try {
            $this->assertNotEquals('', $link, 'Link must not be empty');
            
            if (str_starts_with($link, 'mailto:')) {
                $this->assertMatchesRegularExpression('~^mailto:.+$~', $link);
                return;
            }
            
            $linkUri = new Uri($link);
            
            if ($linkUri->getScheme() === 'farah') {
                $this->assertFileExists((string) $linkUri);
                return;
            }
            
            if ($linkUri->getHost()) {
                // external links are assumed to be fine
                return;
            }
            
            if (preg_match('~^/[^/]+@[^/]+~', $linkUri->getPath())) {
                $request = MessageFactory::createCustomRequest('GET', $linkUri);
                $requestStrategy = new LookupAssetStrategy();
                $linkUri = $requestStrategy->createUrl($request);
                
                $this->assertFileExists((string) $linkUri);
                return;
            }
            
            $contextUri = new Uri($context);
            $uri = UriResolver::resolve($contextUri, $linkUri);
            
            if ($uri->getAuthority() === $contextUri->getAuthority() and $uri->getHost() === $contextUri->getHost() and $uri->getPath() === $contextUri->getPath()) {
                // we point to self
                if ($id = $linkUri->getFragment()) {
                    $id = rawurldecode($id);
                    $document = DOMHelper::loadDocument($context);
                    $xpath = DOMHelper::loadXPath($document);
                    $ids = [];
                    foreach ($xpath->evaluate('//*[@id]') as $node) {
                        $ids[] = $node->getAttribute('id');
                    }
                    $this->assertContains($id, $ids, sprintf('Expected asset "%s" to have 1 element with ID "%s".%s  IDs found: [%s]', $context, $id, PHP_EOL, implode(', ', $ids)));
                }
            }
        } catch (HttpDownloadException $e) {
            $e->getResult()
                ->lookupStreamWriter()
                ->toStream();
            $this->addToAssertionCount(1);
        } catch (HttpStatusException $e) {
            $this->assertLessThan(400, $e->getCode(), sprintf('Resolving link lead to HTTP status "%d":%s%s', $e->getCode(), PHP_EOL, $e->getMessage()));
        }
    }
    
    /**
     * @return non-empty-array<array-key, array{string, string}|array{}>
     */
    public static function provideAssetLinks(): array {
        return self::testCasesOrSkip((new static(__FUNCTION__))->assetLinkProvider());
    }
    
    /**
     * @return array<array-key, array{string, string}>
     */
    public function assetLinkProvider(): array {
        $cache = TestCache::instance(get_class($this));
        
        return $cache->retrieve('assetLinkProvider', function () {
            $provider = [];
            $localUrls = $this->assetLocalUrlProvider();
            $crawler = new LinkCrawler(new Set(array_keys($localUrls)));
            
            Module::clearAllCachedAssets();
            
            foreach ($localUrls as $asset => $args) {
                $url = $args[0];
                
                try {
                    if (file_exists($asset)) {
                        $result = Module::resolveToResult($url);
                        $mime = $result->lookupMimeType();
                        
                        if (MimeTypeDictionary::isXml($mime)) {
                            $document = $result->lookupDOMWriter()
                                ->toDocument();
                            
                            foreach ($crawler->crawlDocument($document) as $reference => $link) {
                                $provider["$asset $reference"] ??= [
                                    $asset,
                                    $link
                                ];
                            }
                        }
                    }
                } catch (EmptyTransformationException $e) {
                }
            }
            
            Module::clearAllCachedAssets();
            
            return $provider;
        });
    }
}

