<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Exceptions;

use OwnerPro\Nfsen\Support\XsdViolation;

/**
 * O documento foi montado e reprovado pelo XSD localmente, antes de assinar e
 * antes de qualquer requisição: nada foi enviado, e a mesma chamada com os
 * mesmos dados falha igual. Corrija o que `violations` aponta e chame de novo.
 *
 * @api
 */
final class XsdValidationException extends NfseException
{
    /**
     * @param  list<XsdViolation>  $violations  na ordem do libxml; fica de fora a recusa que o SDK não
     *                                          consegue situar (documento com mais de 65 534 linhas),
     *                                          que segue presente na mensagem
     */
    public function __construct(string $message, public readonly array $violations)
    {
        parent::__construct($message);
    }
}
