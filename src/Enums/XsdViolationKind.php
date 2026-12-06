<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Enums;

/**
 * O que o XSD recusou, para quem captura `XsdValidationException` escrever a
 * frase ao operador sem interpretar o texto do libxml.
 *
 * @api
 */
enum XsdViolationKind: string
{
    case Pattern = 'pattern';
    case Length = 'length';
    case MinLength = 'minLength';
    case MaxLength = 'maxLength';
    case Enumeration = 'enumeration';

    /** Falta um filho obrigatório de `element`. */
    case MissingElement = 'missingElement';

    /** `element` não cabe nessa posição — em geral porque falta o elemento que deveria vir antes. */
    case UnexpectedElement = 'unexpectedElement';

    case Other = 'other';
}
