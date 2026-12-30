<?php
declare(strict_types = 1);

namespace Slothsoft\FarahTesting\Constraints;

use DOMAttr;
use DOMDocument;
use DOMDocumentFragment;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use LogicException;
use PHPUnit\Framework\Constraint\Constraint;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\StrictUnifiedDiffOutputBuilder;

/**
 * Compares {@see DOMNode} instances by normalizing their XML representation.
 *
 * Element and attribute names are compared by namespace URI and local name, not
 * by namespace prefix. Attribute order is ignored. Text, CDATA, and entity
 * reference content are compared after whitespace normalization. XML namespace
 * declaration attributes, comments, doctypes, notation declarations, and entity
 * declarations are ignored.
 */
final class DOMNodeEqualTo extends Constraint {
    
    private readonly DOMNode $expected;
    
    private readonly string $expectedText;
    
    public function __construct(DOMNode $expected) {
        $this->expected = $expected;
        $this->expectedText = self::stringify($expected);
    }
    
    public function toString(): string {
        return 'is XML-equal to the expected node';
    }
    
    public function evaluate(mixed $other, string $description = '', bool $returnResult = false): bool {
        if ($this->expected === $other) {
            return true;
        }
        
        $otherText = $other instanceof DOMNode
            ? self::stringify($other)
            : (string) $other;
        
        if ($this->expectedText === $otherText) {
            return true;
        }
        
        if ($returnResult) {
            return false;
        }
        
        $this->failWithComparison($other, $description, $otherText);
    }
    
    private function failWithComparison(mixed $other, string $description, string $otherText): never {
        // PHPUnit's PHAR scopes its comparator classes. Use the type required by
        // the running Constraint, even when Composer's comparator is also loaded.
        try {
            $fail = new ReflectionMethod(Constraint::class, 'fail');
            $type = $fail->getParameters()[2]->getType();
            if (! $type instanceof ReflectionNamedType or $type->isBuiltin()) {
                throw new LogicException('Cannot determine PHPUnit comparison failure class.');
            }
            $className = $type->getName();
            $comparison = new $className($this->expected, $other, $this->expectedText, $otherText);
            $fail->invoke($this, $other, $description, $comparison);
        } catch (ReflectionException $e) {
            throw new LogicException('Failed to invoke PHPUnit comparison failure.', 0, $e);
        }
        throw new LogicException('PHPUnit Constraint::fail() unexpectedly returned.');
    }
    
    protected function failureDescription(mixed $other): string {
        return 'the provided DOMNode ' . $this->toString();
    }
    
    protected function additionalFailureDescription(mixed $other): string {
        $otherText = $other instanceof DOMNode
            ? self::stringify($other)
            : (string) $other;
        
        $builder = new StrictUnifiedDiffOutputBuilder(['fromFile' => 'Expected', 'toFile' => 'Actual']);
        return (new Differ($builder))->diff($this->expectedText, $otherText);
    }
    
    public static function stringify(DOMNode $node): string {
        return implode("\n", iterator_to_array(self::stringifyIterator($node), false));
    }
    
    /**
     * @return iterable<string>
     */
    private static function stringifyIterator(DOMNode $node, int $depth = 0): iterable {
        switch (true) {
            case $node instanceof DOMDocument:
                if ($node->documentElement) {
                    yield from self::stringifyIterator($node->documentElement, $depth);
                }
                break;
            case $node instanceof DOMDocumentFragment:
                foreach ($node->childNodes as $child) {
                    yield from self::stringifyIterator($child, $depth);
                }
                break;
            case $node instanceof DOMElement:
                yield sprintf('%s<%s', self::printDepth($depth), self::printName($node));
                $depth++;
                
                $attributes = [];
                foreach ($node->attributes as $child) {
                    $attributes[self::printName($child)] = $child;
                }
                ksort($attributes);
                foreach ($attributes as $child) {
                    yield from self::stringifyIterator($child, $depth);
                }
                
                yield sprintf('%s>', self::printDepth($depth));
                
                $buffer = '';
                
                foreach ($node->childNodes as $child) {
                    switch ($child->nodeType) {
                        case XML_TEXT_NODE:
                        case XML_CDATA_SECTION_NODE:
                        case XML_ENTITY_REF_NODE:
                            $buffer .= $child->nodeValue;
                            break;
                        default:
                            $buffer = self::normalizeSpace($buffer);
                            if ($buffer !== '') {
                                yield sprintf('%s%s', self::printDepth($depth), json_encode($buffer));
                                $buffer = '';
                            }
                            
                            yield from self::stringifyIterator($child, $depth);
                    }
                }
                
                $buffer = self::normalizeSpace($buffer);
                if ($buffer !== '') {
                    yield sprintf('%s%s', self::printDepth($depth), json_encode($buffer));
                }
                break;
            case $node instanceof DOMAttr:
                yield sprintf('%s%s=%s', self::printDepth($depth), self::printName($node), json_encode($node->nodeValue));
                break;
            case $node->nodeType === XML_TEXT_NODE:
            case $node->nodeType === XML_CDATA_SECTION_NODE:
            case $node->nodeType === XML_ENTITY_REF_NODE:
                $text = self::normalizeSpace($node->nodeValue);
                if ($text !== '') {
                    yield sprintf('%s%s', self::printDepth($depth), json_encode($text));
                }
                break;
            case $node instanceof DOMProcessingInstruction:
                yield sprintf('%s<?%s %s?>', self::printDepth($depth), $node->target, $node->data);
                break;
            default:
                break;
        }
    }
    
    private static function printName(DOMElement|DOMAttr $node): string {
        if ($node->localName === null) {
            throw new LogicException('XML elements and attributes must have a local name.');
        }
        return $node->namespaceURI
            ? "$node->namespaceURI $node->localName"
            : $node->localName;
    }
    
    private static function printDepth(int $depth): string {
        return str_pad('', $depth, '  ');
    }
    
    private static function normalizeSpace(?string $text): string {
        $text = (string) $text;
        $text = preg_replace('~[ \t\r\n]+~', ' ', $text);
        if ($text === null) {
            throw new LogicException('Failed to normalize XML whitespace: ' . preg_last_error_msg());
        }
        return trim($text, ' ');
    }
}
