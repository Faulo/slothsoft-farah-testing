<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Constraints;

use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Constraint\IsEqual;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Slothsoft\Core\DOMHelper;

/**
 * DOMNodeEqualToTest
 *
 * @see DOMNodeEqualTo
 *
 * @internal
 */
final class DOMNodeEqualToTest extends TestCase {
    
    #[Test]
    public function testClassExists(): void {
        $this->assertTrue(class_exists(DOMNodeEqualTo::class), 'Failed to load class ' . DOMNodeEqualTo::class . '.');
    }
    
    #[Test]
    public function test_failureIncludesComparisonValuesAndDiff(): void {
        $expected = new DOMDocument();
        $expected->loadXML('<expected/>');
        $actual = new DOMDocument();
        $actual->loadXML('<actual/>');
        $sut = new DOMNodeEqualTo($expected);
        
        try {
            $sut->evaluate($actual, 'XML comparison');
            $this->fail('Expected the XML comparison to fail.');
        } catch (ExpectationFailedException $e) {
            $comparison = $e->getComparisonFailure();
            $this->assertNotNull($comparison);
            $this->assertSame($expected, $comparison->getExpected());
            $this->assertSame($actual, $comparison->getActual());
            $this->assertSame(DOMNodeEqualTo::stringify($expected), $comparison->getExpectedAsString());
            $this->assertSame(DOMNodeEqualTo::stringify($actual), $comparison->getActualAsString());
            $this->assertStringContainsString('-<expected', $comparison->getDiff());
            $this->assertStringContainsString('+<actual', $comparison->getDiff());
            $this->assertStringStartsWith("XML comparison\nFailed asserting", $e->getMessage());
            $this->assertStringContainsString("--- Expected\n+++ Actual\n", $e->getMessage());
            $this->assertStringContainsString('-<expected', $e->getMessage());
            $this->assertStringContainsString('+<actual', $e->getMessage());
        }
    }
    
    /** @throws \DOMException */
    #[Test]
    public function test_stringifyFragmentAndStandaloneAttribute(): void {
        $document = new DOMDocument();
        $fragment = $document->createDocumentFragment();
        $fragment->appendXML('<first/><second/>');
        $this->assertSame("<first\n >\n<second\n >", DOMNodeEqualTo::stringify($fragment));
        $document->appendChild($document->createElement('root'));
        $attribute = $document->createAttributeNS('urn:test', 'test:value');
        $attribute->value = 'content';
        $this->assertSame('urn:test value="content"', DOMNodeEqualTo::stringify($attribute));
        $this->assertSame('', DOMNodeEqualTo::stringify(new DOMDocument()));
    }
    
    #[Test]
    #[DataProvider('provideStringifiedXml')]
    public function test_stringify(string $xml, string $expected): void {
        $dom = new DOMHelper();
        $node = $dom->parse($xml);
        
        $actual = DOMNodeEqualTo::stringify($node);
        
        self::assertThat($actual, new IsEqual($expected));
    }
    
    /** @return iterable<string, array{string, string}> */
    public static function provideStringifiedXml(): iterable {
        yield 'simple element' => [
            '<data a="b"><child c="d"/></data>',
            <<<EOT
<data
 a="b"
 >
 <child
  c="d"
  >
EOT
        ];
        
        yield 'namespaced element' => [
            '<x:data y:a="b" xmlns:x="urn:foo" xmlns:y="urn:bar"/>',
            <<<EOT
<urn:foo data
 urn:bar a="b"
 >
EOT
        ];
        
        yield 'text content' => [
            '<data>  a  b  c </data>',
            <<<EOT
<data
 >
 "a b c"
EOT
        ];
        
        yield 'multiple text nodes' => [
            <<<EOT
<data>
    abc
    <![CDATA[
d  e  f
]]>
    ghi
</data>
EOT,
            <<<EOT
<data
 >
 "abc d e f ghi"
EOT
        ];
        
        yield 'processing-instruction' => [
            <<<EOT
<?xml-stylesheet href="test.css"?>
<data><?php echo 'hello'; ?></data>
EOT,
            <<<EOT
<?xml-stylesheet href="test.css"?>
<data
 >
 <?php echo 'hello'; ?>
EOT
        ];
        
        yield 'entity content' => [
            '<data>&lt;&amp;&#x20;&amp;&gt;</data>',
            <<<EOT
<data
 >
 "<& &>"
EOT
        ];
    }
    
    #[Test]
    #[DataProvider('provideXmlComparisons')]
    public function test_matches(string $expectedXml, string $actualXml, ?string $expectedFailure = null): void {
        $expectedDoc = new DOMDocument();
        $expectedDoc->loadXML($expectedXml);
        $actualDoc = new DOMDocument();
        $actualDoc->loadXML($actualXml);
        
        $sut = new DOMNodeEqualTo($expectedDoc);
        
        if ($expectedFailure) {
            $this->expectException(ExpectationFailedException::class);
            $this->expectExceptionMessage($expectedFailure);
        }
        
        self::assertThat($actualDoc, $sut);
    }
    
    #[Test]
    public function test_diff(): void {
        $dom = new DOMHelper();
        $this->assertThat($dom->parse('<data/>'), new DOMNodeEqualTo($dom->parse('<data/>')));
    }
    
    #[Test]
    public function test_evaluate_canReturnFalseInsteadOfThrowing(): void {
        $dom = new DOMHelper();
        $sut = new DOMNodeEqualTo($dom->parse('<expected/>'));
        
        $actual = $sut->evaluate($dom->parse('<actual/>'), '', true);
        
        $this->assertFalse($actual);
    }
    
    /** @return iterable<string, array{string, string, 2?: string}> */
    public static function provideXmlComparisons(): iterable {
        yield 'identical simple element' => [
            '<data a="b"/>',
            '<data a="b"/>'
        ];
        
        yield 'different namespace but same prefix ignored' => [
            '<x:data xmlns:x="urn:foo"/>',
            '<y:data xmlns:y="urn:foo"/>'
        ];
        
        yield 'missing attribute' => [
            '<data a="b"/>',
            '<data/>',
            <<<EOT
- a="b"
EOT
        ];
        
        yield 'extra attribute' => [
            '<data/>',
            '<data a="b"/>',
            <<<EOT
+ a="b"
EOT
        ];
        
        yield 'different attribute value' => [
            '<data a="b"/>',
            '<data a="c"/>',
            <<<EOT
- a="b"
+ a="c"
EOT
        ];
        
        yield 'different attribute order is irrelevant' => [
            '<data a="b" b="c" c="d"/>',
            '<data c="d" b="c" a="b"/>'
        ];
        
        yield 'different namespace but same prefix for attribute is ignored' => [
            '<data xmlns:x="urn:foo" x:a="b"/>',
            '<data xmlns:y="urn:foo" y:a="b"/>'
        ];
        
        yield 'multiple attributes in different namespaces are allowed' => [
            '<data xmlns:x="urn:foo" xmlns:y="urn:bar" x:a="2" y:a="3" a="1"/>',
            '<data/>',
            <<<EOT
- a="1"
- urn:bar a="3"
- urn:foo a="2"
EOT
        ];
        
        yield 'different namespace URI' => [
            '<x:data xmlns:x="urn:foo"/>',
            '<y:data xmlns:y="urn:bar"/>',
            <<<EOT
-<urn:foo data
+<urn:bar data
EOT
        ];
        
        yield 'ignores xmlns declaration difference' => [
            '<data xmlns:x="urn:foo"/>',
            '<data xmlns:y="urn:bar"/>'
        ];
        
        yield 'normalize-space text equality' => [
            '<data> hello   world </data>',
            '<data>hello world</data>'
        ];
        
        yield 'missing text' => [
            '<data>foo</data>',
            '<data></data>',
            <<<EOT
- "foo"
EOT
        ];
        
        yield 'extra text' => [
            '<data></data>',
            '<data>bar</data>',
            <<<EOT
+ "bar"
EOT
        ];
        
        yield 'cdata is identical to text' => [
            '<data> t e x t </data>',
            '<data><![CDATA[t  e  x  t]]></data>'
        ];
        
        yield 'ignores empty text nodes' => [
            '<root><data>foo</data></root>',
            '<root>   <data>foo</data>   </root>'
        ];
        
        yield 'different child elements causes failure' => [
            '<root><a/></root>',
            '<root><b/></root>',
            <<<EOT
- <a
+ <b
EOT
        ];
    }
}
