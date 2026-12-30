<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Danfse;

use OwnerPro\Nfsen\Danfse\Concerns\ReadsXmlNodes;
use SimpleXMLElement;

/**
 * @internal
 */
final readonly class InformacoesComplementaresBuilder
{
    use ReadsXmlNodes;

    private const string SEPARATOR = ' | ';

    private const string CONTRIBUTOR_INFO_LABEL = 'Inf. Cont.: ';

    // NT 008, item 2.4.5: reticências acima de 1997 caracteres, num campo de 2000.
    private const int LIMIT = 1997; // @pest-mutate-ignore IncrementInteger,DecrementInteger — declaração de constante não conta como linha coberta; os testes de corte fixam o 1997.

    public function __construct(
        private Formatter $fmt = new Formatter,
    ) {}

    /**
     * Campo "INFORMAÇÕES COMPLEMENTARES" do item 2.4.5 da NT 008 v1.03.01: a união dos
     * campos abaixo, na ordem da tabela, cada um com o rótulo que as notas 8 a 11 fixam.
     * Campo ausente some junto com o rótulo.
     *
     * A linha de totais aproximados (nota 12) é fixa e imune ao corte: o template a
     * imprime à parte. Ver `DanfseTotaisTributos::linhaNt008()`.
     */
    public function build(
        SimpleXMLElement $inf,
        SimpleXMLElement $infDps,
        SimpleXMLElement $serv,
    ): string {
        $infoCompl = $serv->infoCompl;
        $obra = $serv->obra;
        $imovel = $infDps->IBSCBS?->imovel; // @pest-mutate-ignore RemoveNullSafeOperator — IBSCBS é minOccurs=0.

        $others = $this->labelled([
            'NFS-e Subst.: ' => $this->str($infDps->subst?->chSubstda), // @pest-mutate-ignore RemoveNullSafeOperator — ?-> redundante com str(?SimpleXMLElement); defesa dupla é intencional.
            'Doc. Ref.: ' => $this->str($infoCompl?->docRef), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Obra - Cód. Obra: ' => $this->str($obra?->cObra), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Obra - CIB: ' => $this->str($obra?->cCIB), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Obra - CEP: ' => $this->str($obra?->end?->CEP), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Obra - CEP Ext.: ' => $this->str($obra?->end?->endExt?->cEndPost), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Imóvel - CIB: ' => $this->str($imovel?->cCIB), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Inf. Imóvel - CEP: ' => $this->str($imovel?->end?->CEP), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Insc. Imob.: ' => $this->firstOf($obra?->inscImobFisc, $imovel?->inscImobFisc), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Cod. Evt.: ' => $this->str($serv->atvEvento?->idAtvEvt), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Doc. Tec.: ' => $this->str($infoCompl?->idDocTec), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Núm. Ped.: ' => $this->str($infoCompl?->xPed), // @pest-mutate-ignore RemoveNullSafeOperator — idem.
            'Item Ped.: ' => $this->itensDoPedido($infoCompl),
            'Inf. A. T. Mun.: ' => $this->str($inf->xOutInf),
        ]);

        $text = $this->fitInfo($this->str($infoCompl?->xInfComp), $others); // @pest-mutate-ignore RemoveNullSafeOperator — idem.

        // Sem campo algum, o quadro leva o traço da nota 14, e não área em branco.
        return $text !== '' ? $text : '-';
    }

    /**
     * @param  array<string, string>  $fields
     * @return list<string>
     */
    private function labelled(array $fields): array
    {
        $filled = array_filter($fields, static fn (string $value): bool => $value !== '');

        return array_map(
            static fn (string $label, string $value): string => $label.$value,
            array_keys($filled),
            $filled,
        );
    }

    /**
     * Item 2.4.5: todos os campos saem por inteiro, salvo o `xInfComp`, "que deve ser
     * abreviado priorizando os demais".
     *
     * @param  list<string>  $others
     */
    private function fitInfo(string $xInfComp, array $others): string
    {
        if ($xInfComp === '') {
            return $this->fmt->limit(implode(self::SEPARATOR, $others), self::LIMIT);
        }

        $room = self::LIMIT - mb_strlen(implode(self::SEPARATOR, [self::CONTRIBUTOR_INFO_LABEL, ...$others]));
        $abbreviated = implode(self::SEPARATOR, [
            self::CONTRIBUTOR_INFO_LABEL.$this->fmt->limit($xInfComp, max(0, $room)),
            ...$others,
        ]);

        return $room < 0 ? $this->fmt->limit($abbreviated, self::LIMIT) : $abbreviated;
    }

    /**
     * Itens do pedido, que o XSD deixa repetir até 99 vezes (`gItemPed/xItemPed`).
     *
     * A NT reserva um rótulo só — "Item Ped.:" — para todos eles, então os números
     * saem numa lista; um rótulo por item consumiria a linha inteira.
     */
    private function itensDoPedido(?SimpleXMLElement $infoCompl): string
    {
        $itens = [];

        foreach ($infoCompl?->gItemPed->xItemPed ?? [] as $item) { // @pest-mutate-ignore RemoveNullSafeOperator — idem; `?? []` cobre o nó ausente.
            $value = $this->str($item);
            if ($value !== '') {
                $itens[] = $value;
            }
        }

        return implode(', ', $itens);
    }
}
