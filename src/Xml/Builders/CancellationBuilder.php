<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Xml\Builders;

use DOMDocument;
use InvalidArgumentException;
use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;
use OwnerPro\Nfsen\Enums\EventoCancelamento;
use OwnerPro\Nfsen\Enums\Leiaute;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Support\XsdValidator;

final readonly class CancellationBuilder
{
    use CreatesTextElements;

    private const string XMLNS = 'http://www.sped.fazenda.gov.br/nfse';

    public function __construct(
        private XsdValidator $xsdValidator,
        private Leiaute $leiaute = Leiaute::V101,
    ) {}

    public function buildAndValidate(
        string $tpAmb,
        string $verAplic,
        string $dhEvento,
        ?string $cnpjAutor,
        ?string $cpfAutor,
        string $chNFSe,
        CodigoJustificativaCancelamento $codigoMotivo,
        string $descricao,
        EventoCancelamento $evento = EventoCancelamento::Cancelamento,
    ): string {
        $this->validateDescricao($descricao);

        $xml = $this->build(
            $tpAmb, $verAplic, $dhEvento, $cnpjAutor, $cpfAutor,
            $chNFSe, $codigoMotivo, $descricao, $evento,
        );
        $this->xsdValidator->validate($xml, $this->leiaute->schemaFile('pedRegEvento'));

        return $xml;
    }

    public function build(
        string $tpAmb,
        string $verAplic,
        string $dhEvento,
        ?string $cnpjAutor,
        ?string $cpfAutor,
        string $chNFSe,
        CodigoJustificativaCancelamento $codigoMotivo,
        string $descricao,
        EventoCancelamento $evento = EventoCancelamento::Cancelamento,
    ): string {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false; // @pest-mutate-ignore FalseToTrue: only affects XML parsing, not serialization
        $doc->formatOutput = false;

        $root = $doc->createElement('pedRegEvento');
        $root->setAttribute('versao', $this->leiaute->versao());
        $root->setAttribute('xmlns', self::XMLNS);

        $infPedReg = $doc->createElement('infPedReg');
        $infPedReg->setAttribute('Id', $this->generateId($chNFSe, $evento));

        $infPedReg->appendChild($this->text($doc, 'tpAmb', $tpAmb));
        $infPedReg->appendChild($this->text($doc, 'verAplic', $verAplic));
        $infPedReg->appendChild($this->text($doc, 'dhEvento', $dhEvento));

        if ($cnpjAutor !== null && $cpfAutor !== null) {
            throw new InvalidArgumentException('Apenas CNPJAutor ou CPFAutor deve ser informado, não ambos.');
        }

        if ($cnpjAutor !== null) {
            $infPedReg->appendChild($this->text($doc, 'CNPJAutor', $cnpjAutor));
        } elseif ($cpfAutor !== null) {
            $infPedReg->appendChild($this->text($doc, 'CPFAutor', $cpfAutor));
        } else {
            throw new InvalidArgumentException('CNPJAutor ou CPFAutor é obrigatório para o pedido de registro de evento.');
        }

        $infPedReg->appendChild($this->text($doc, 'chNFSe', $chNFSe));

        $eventoElement = $doc->createElement($evento->tag());
        $eventoElement->appendChild($this->text($doc, 'xDesc', $evento->xDesc()));
        $eventoElement->appendChild($this->text($doc, 'cMotivo', $codigoMotivo->value));
        $eventoElement->appendChild($this->text($doc, 'xMotivo', $descricao));

        $infPedReg->appendChild($eventoElement);

        $root->appendChild($infPedReg);
        $doc->appendChild($root);

        return (string) $doc->saveXML($doc->documentElement); // @pest-mutate-ignore RemoveStringCast: saveXML returns string|false, cast is type-safety guard
    }

    private function validateDescricao(string $descricao): void
    {
        $length = mb_strlen($descricao);

        if ($length < 15 || $length > 255) {
            throw new NfseException('O campo descricao deve ter entre 15 e 255 caracteres.');
        }
    }

    private function generateId(string $chNFSe, EventoCancelamento $evento): string
    {
        return 'PRE'.$chNFSe.$evento->value;
    }
}
