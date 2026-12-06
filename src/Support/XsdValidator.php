<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Support;

use DOMDocument;
use LibXMLError;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Exceptions\XsdValidationException;

final readonly class XsdValidator
{
    public function __construct(
        private string $schemasPath,
        private XmlDocumentLoader $xmlDocumentLoader = new XmlDocumentLoader,
    ) {}

    public function validate(string $xmlFragment, string $xsdFilename): void
    {
        $xsdPath = $this->schemasPath.'/'.$xsdFilename;
        if (! file_exists($xsdPath)) {
            throw new NfseException(sprintf("Schema XSD não encontrado: '%s' em '%s'.", $xsdFilename, $this->schemasPath));
        }

        $xmlWithDecl = '<?xml version="1.0" encoding="UTF-8"?>'.$xmlFragment; // @pest-mutate-ignore ConcatRemoveLeft: declaration is defensive, loadXML handles fragments without it
        $doc = ($this->xmlDocumentLoader)($xmlWithDecl);

        if ($doc === false) {
            throw new NfseException('XML inválido: falha ao carregar documento.');
        }

        $errors = $this->schemaErrors($doc, $xsdPath);

        if ($errors === null) {
            return;
        }

        throw new XsdValidationException(
            'XML inválido: '.implode('; ', array_map(fn (LibXMLError $e): string => trim($e->message), $errors)),
            $this->violations($doc, $xsdPath),
        );
    }

    /** @return list<LibXMLError>|null null quando o schema aprova o documento */
    private function schemaErrors(DOMDocument $doc, string $xsdPath): ?array
    {
        $prev = libxml_use_internal_errors(true);

        try {
            $valid = $doc->schemaValidate($xsdPath);
            $errors = libxml_get_errors();
            libxml_clear_errors();
        } finally {
            libxml_use_internal_errors($prev);
        }

        return $valid ? null : $errors;
    }

    /** @return list<XsdViolation> */
    private function violations(DOMDocument $doc, string $xsdPath): array
    {
        $locator = new XsdViolationLocator($doc);

        return $locator->locate($this->schemaErrors($locator->document, $xsdPath) ?? []);
    }
}
