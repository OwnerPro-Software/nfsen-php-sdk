<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Support;

use DOMDocument;
use DOMElement;
use LibXMLError;
use OwnerPro\Nfsen\Enums\XsdViolationKind;

/**
 * Situa cada erro de schema no documento. O `LibXMLError` só traz a linha do nó,
 * então o documento a validar é uma cópia com um elemento por linha.
 *
 * @internal
 */
final readonly class XsdViolationLocator
{
    public DOMDocument $document;

    /** @var array<int, DOMElement|null> null na linha que não é de um elemento só */
    private array $elementByLine;

    public function __construct(DOMDocument $source)
    {
        $this->document = $this->withOneElementPerLine($source);
        $this->elementByLine = $this->soleElementByLine($this->document);
    }

    /**
     * @param  list<LibXMLError>  $errors  erros da validação de {@see self::$document}
     * @return list<XsdViolation>
     */
    public function locate(array $errors): array
    {
        $violations = [];

        foreach ($errors as $error) {
            $element = $this->elementByLine[$error->line] ?? null;

            if ($element instanceof DOMElement) {
                $violations[] = $this->violation($element, $error);
            }
        }

        return $violations;
    }

    private function withOneElementPerLine(DOMDocument $source): DOMDocument
    {
        $copy = clone $source;

        foreach (iterator_to_array($copy->getElementsByTagName('*')) as $element) {
            $element->before("\n");
        }

        $onePerLine = new DOMDocument;
        $onePerLine->loadXML((string) $copy->saveXML(), LIBXML_NONET); // @pest-mutate-ignore RemoveStringCast: saveXML returns string|false, cast is type-safety guard

        return $onePerLine;
    }

    /** @return array<int, DOMElement|null> */
    private function soleElementByLine(DOMDocument $document): array
    {
        $byLine = [];

        foreach ($document->getElementsByTagName('*') as $element) {
            $line = $element->getLineNo();
            $byLine[$line] = array_key_exists($line, $byLine) ? null : $element;
        }

        return $byLine;
    }

    private function violation(DOMElement $element, LibXMLError $error): XsdViolation
    {
        $message = trim($error->message);
        $kind = $this->kind($error->code, $message);
        $attribute = $this->capture("/^Element '[^']*', attribute '([^']*)'/", $message);

        return new XsdViolation(
            element: $this->localName($element),
            attribute: $attribute,
            path: $attribute === null ? $this->path($element) : $this->path($element).'/@'.$attribute,
            kind: $kind,
            constraint: $this->constraint($kind, $message),
            value: $this->value($kind, $element, $attribute),
            message: $message,
        );
    }

    private function kind(int $code, string $message): XsdViolationKind
    {
        // xmlParserErrors (libxml2, xmlerror.h): XML_SCHEMAV_CVC_*_VALID; 1871 é XML_SCHEMAV_ELEMENT_CONTENT.
        return match ($code) {
            1830 => XsdViolationKind::Length,
            1831 => XsdViolationKind::MinLength,
            1832 => XsdViolationKind::MaxLength,
            1839 => XsdViolationKind::Pattern,
            1840 => XsdViolationKind::Enumeration,
            1871 => str_contains($message, 'Missing child element(s)')
                ? XsdViolationKind::MissingElement
                : XsdViolationKind::UnexpectedElement,
            default => XsdViolationKind::Other,
        };
    }

    private function constraint(XsdViolationKind $kind, string $message): ?string
    {
        return match ($kind) {
            XsdViolationKind::Pattern => $this->capture('/.* by the pattern \'(.*)\'\.$/s', $message),
            XsdViolationKind::Enumeration => $this->capture('/.* of the set \{(.*)\}\.$/s', $message),
            XsdViolationKind::Length,
            XsdViolationKind::MinLength,
            XsdViolationKind::MaxLength => $this->capture('/ length of \'(\d+)\'\.$/', $message),
            XsdViolationKind::MissingElement,
            XsdViolationKind::UnexpectedElement => $this->expectedElements($message),
            XsdViolationKind::Other => null,
        };
    }

    private function expectedElements(string $message): ?string
    {
        $expected = $this->capture('/ Expected is (?:one of )?\( (.*) \)\.$/', $message);

        return $expected === null ? null : preg_replace('/\{[^}]*\}/', '', $expected);
    }

    private function value(XsdViolationKind $kind, DOMElement $element, ?string $attribute): ?string
    {
        return match ($kind) {
            XsdViolationKind::MissingElement,
            XsdViolationKind::UnexpectedElement,
            XsdViolationKind::Other => null,
            default => $attribute === null ? $element->textContent : $element->getAttribute($attribute),
        };
    }

    private function path(DOMElement $element): string
    {
        $parent = $element->parentNode;

        return $parent instanceof DOMElement
            ? $this->path($parent).'/'.$this->segment($element)
            : $this->segment($element);
    }

    private function segment(DOMElement $element): string
    {
        $name = $this->localName($element);
        $preceding = 0;

        for ($twin = $element->previousElementSibling; $twin instanceof DOMElement; $twin = $twin->previousElementSibling) {
            if ($this->localName($twin) === $name) {
                $preceding++;
            }
        }

        return $preceding === 0 && ! $this->hasFollowingTwin($element)
            ? $name
            : sprintf('%s[%d]', $name, $preceding + 1);
    }

    private function hasFollowingTwin(DOMElement $element): bool
    {
        for ($twin = $element->nextElementSibling; $twin instanceof DOMElement; $twin = $twin->nextElementSibling) {
            if ($this->localName($twin) === $this->localName($element)) {
                return true;
            }
        }

        return false;
    }

    private function localName(DOMElement $element): string
    {
        return $element->localName ?? $element->tagName;
    }

    private function capture(string $pattern, string $message): ?string
    {
        return preg_match($pattern, $message, $matches) === 1 ? $matches[1] : null;
    }
}
