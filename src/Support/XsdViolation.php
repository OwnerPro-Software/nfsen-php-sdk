<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Support;

use OwnerPro\Nfsen\Enums\XsdViolationKind;

/**
 * Uma recusa do XSD, situada no documento.
 *
 * @api
 */
final readonly class XsdViolation
{
    /**
     * @param  string  $element  nome local do elemento, sem namespace
     * @param  string|null  $attribute  nome do atributo de `element`, quando o recusado é o atributo
     * @param  string  $path  caminho do elemento desde a raiz (`DPS/infDPS/toma/end/xCpl`); irmãos de
     *                        mesmo nome levam a posição (`docDedRed[2]`) e o atributo vem ao fim (`@Id`)
     * @param  string|null  $constraint  a expressão em `Pattern`; o tamanho em `Length`, `MinLength` e
     *                                   `MaxLength`; os valores aceitos em `Enumeration`; os elementos
     *                                   esperados em `MissingElement` e `UnexpectedElement`
     * @param  string|null  $value  valor recusado, nas violações de valor
     * @param  string  $message  mensagem crua do libxml, para log
     */
    public function __construct(
        public string $element,
        public ?string $attribute,
        public string $path,
        public XsdViolationKind $kind,
        public ?string $constraint,
        public ?string $value,
        public string $message,
    ) {}
}
