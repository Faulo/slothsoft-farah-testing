<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Module;

use DOMDocument;
use Exception;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Test;
use Slothsoft\Core\DOMHelper;
use Slothsoft\Core\XML\LeanElement;
use Slothsoft\Farah\Schema\SchemaLocator;

/**
 * Reusable checks for XML manifests and their schemas.
 */
abstract class AbstractXmlManifestTest extends AbstractManifestTest {
    
    abstract protected static function getManifestDirectory(): string;
    
    protected static function getManifestFile(): string {
        return static::getManifestDirectory() . DIRECTORY_SEPARATOR . 'manifest.xml';
    }
    
    protected static function loadTree(): LeanElement {
        return LeanElement::createTreeFromDOMDocument(DOMHelper::loadDocument(static::getManifestFile()));
    }
    
    /**
     * @throws Exception
     */
    #[Test]
    #[Depends('testManifestIsValidXml')]
    public function testSchemaExists(DOMDocument $manifestDocument): string {
        $locator = new SchemaLocator();
        $path = $locator->findSchemaLocation($manifestDocument);
        $this->assertNotNull($path, 'Failed to determine schema!');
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
    public function testManifestExists(): string {
        $path = $this->getManifestFile();
        $this->assertFileExists($path, 'Asset file not found!');
        return $path;
    }
    
    #[Test]
    #[Depends('testManifestExists')]
    public function testManifestIsValidXml(string $path): DOMDocument {
        $dom = new DOMHelper();
        $document = $dom->load($path);
        $this->addToAssertionCount(1);
        return $document;
    }
    
    #[Test]
    #[Depends('testManifestIsValidXml')]
    #[Depends('testSchemaIsValidXml')]
    public function testManifestIsValidAccordingToSchema(DOMDocument $manifestDocument, DOMDocument $schemaDocument): DOMDocument {
        $this->assertNotNull($schemaDocument->documentURI);
        $this->assertSchema($manifestDocument, $schemaDocument->documentURI);
        
        return $manifestDocument;
    }
}

