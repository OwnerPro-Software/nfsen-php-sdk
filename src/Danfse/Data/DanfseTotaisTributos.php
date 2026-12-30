<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Danfse\Data;

/**
 * @api
 */
final readonly class DanfseTotaisTributos
{
    public function __construct(
        public string $federais,
        public string $estaduais,
        public string $municipais,
        public ?string $simplesNacional = null,
    ) {}

    /**
     * Linha fixa da nota 12 do item 2.4.5 da NT 008 v1.03.01, impressa dentro de
     * "Informações Complementares" e fora do alcance do corte delas. O texto e a
     * pontuação das duas formas vêm transcritos da nota.
     */
    public function linhaNt008(): string
    {
        if ($this->simplesNacional !== null) {
            return 'Alíquota no Simples Nacional: '.$this->simplesNacional;
        }

        return sprintf(
            'Totais Aproximados dos Tributos cfe. Lei nº 12.741/2012: Federais: %s ; Estaduais: %s ; Municipais: %s',
            $this->federais,
            $this->estaduais,
            $this->municipais,
        );
    }
}
