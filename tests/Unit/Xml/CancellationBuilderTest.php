<?php

use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;
use OwnerPro\Nfsen\Enums\EventoCancelamento;
use OwnerPro\Nfsen\Enums\Leiaute;
use OwnerPro\Nfsen\Enums\XsdViolationKind;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Exceptions\XsdValidationException;
use OwnerPro\Nfsen\Support\XmlDocumentLoader;
use OwnerPro\Nfsen\Support\XsdValidator;
use OwnerPro\Nfsen\Xml\Builders\CancellationBuilder;

covers(CancellationBuilder::class);

function buildCancelamento(Leiaute $leiaute, string $chave): string
{
    return (new CancellationBuilder(makeXsdValidator($leiaute), $leiaute))->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '11222333000181',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    );
}

function parseCancelamentoXml(string $xml): DOMXPath
{
    $doc = new DOMDocument;
    $doc->loadXML($xml);
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('n', 'http://www.sped.fazenda.gov.br/nfse');

    return $xpath;
}

it('builds valid cancelamento xml with CNPJ author', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());
    $chave = '12345678901234567890123456789012345678901234567890';

    $xml = $builder->build(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    );

    $xpath = parseCancelamentoXml($xml);

    expect($xpath->query('//n:pedRegEvento')->length)->toBe(1)
        ->and($xpath->query('//n:pedRegEvento')->item(0)->getAttribute('versao'))->toBe('1.01')
        ->and($xpath->query('//n:pedRegEvento')->item(0)->getAttribute('xmlns'))->toBe('http://www.sped.fazenda.gov.br/nfse')
        ->and($xpath->query('//n:infPedReg')->item(0)->getAttribute('Id'))
        ->toBe('PRE'.$chave.'101101')
        ->and($xpath->evaluate('string(//n:tpAmb)'))->toBe('2')
        ->and($xpath->evaluate('string(//n:verAplic)'))->toBe('1.0')
        ->and($xpath->evaluate('string(//n:dhEvento)'))->toBe('2026-03-01T10:00:00-03:00')
        ->and($xpath->evaluate('string(//n:CNPJAutor)'))->toBe('12345678000195')
        ->and($xpath->query('//n:CPFAutor')->length)->toBe(0)
        ->and($xpath->evaluate('string(//n:chNFSe)'))->toBe($chave)
        ->and($xpath->query('//n:e101101')->length)->toBe(1)
        ->and($xpath->evaluate('string(//n:e101101/n:xDesc)'))->toBe('Cancelamento de NFS-e')
        ->and($xpath->evaluate('string(//n:e101101/n:cMotivo)'))->toBe('1')
        ->and($xpath->evaluate('string(//n:e101101/n:xMotivo)'))->toBe('Erro na emissao da nota fiscal');
});

it('builds valid cancelamento xml with CPF author', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());
    $chave = '12345678901234567890123456789012345678901234567890';

    $xml = $builder->build(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: null,
        cpfAutor: '12345678901',
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ServicoNaoPrestado,
        descricao: 'Servico nao foi prestado',
    );

    $xpath = parseCancelamentoXml($xml);

    expect($xpath->query('//n:CNPJAutor')->length)->toBe(0)
        ->and($xpath->evaluate('string(//n:CPFAutor)'))->toBe('12345678901')
        ->and($xpath->evaluate('string(//n:e101101/n:cMotivo)'))->toBe('2');
});

it('validates against pedRegEvento XSD', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());
    $chave = '12345678901234567890123456789012345678901234567890';

    $xml = $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    );

    $xpath = parseCancelamentoXml($xml);

    expect($xml)->toContain('<pedRegEvento')
        ->and($xpath->query('//n:infPedReg')->item(0)->getAttribute('Id'))
        ->toBe('PRE'.$chave.'101101');
});

it('throws when both cnpjAutor and cpfAutor are set', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->build(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: '12345678901',
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(InvalidArgumentException::class, 'não ambos');
});

it('throws when neither cnpjAutor nor cpfAutor is set', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->build(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: null,
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(InvalidArgumentException::class, 'obrigatório');
});

it('builds xml without formatting or newlines', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    $xml = $builder->build(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    );

    expect($xml)->not->toContain("\n");
});

it('builds the fiscal analysis request against the XSD', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());
    $chave = '12345678901234567890123456789012345678901234567890';

    $xml = $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Prazo de cancelamento direto expirado',
        evento: EventoCancelamento::SolicitacaoAnaliseFiscal,
    );

    $xpath = parseCancelamentoXml($xml);

    expect($xpath->query('//n:infPedReg')->item(0)->getAttribute('Id'))->toBe('PRE'.$chave.'101103')
        ->and($xpath->query('//n:e101101')->length)->toBe(0)
        ->and($xpath->query('//n:e101103')->length)->toBe(1)
        ->and($xpath->evaluate('string(//n:e101103/n:xDesc)'))->toBe('Solicitação de Análise Fiscal para Cancelamento de NFS-e')
        ->and($xpath->evaluate('string(//n:e101103/n:cMotivo)'))->toBe('1')
        ->and($xpath->evaluate('string(//n:e101103/n:xMotivo)'))->toBe('Prazo de cancelamento direto expirado');
});

it('accepts descricao with exactly 15 characters', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    $xml = $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: str_repeat('A', 15),
    );

    expect($xml)->toContain('<pedRegEvento');
});

it('accepts descricao with exactly 255 characters', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    $xml = $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: str_repeat('A', 255),
    );

    expect($xml)->toContain('<pedRegEvento');
});

it('throws NfseException when descricao has 14 characters', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: str_repeat('A', 14),
    ))->toThrow(NfseException::class, 'O campo descricao deve ter entre 15 e 255 caracteres.');
});

it('throws NfseException when descricao has 256 characters', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: str_repeat('A', 256),
    ))->toThrow(NfseException::class, 'O campo descricao deve ter entre 15 e 255 caracteres.');
});

it('throws XsdValidationException when the XSD refuses the pedRegEvento', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: '12345678901234567890123456789012345678901234567890',
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(function (XsdValidationException $e): void {
        expect($e->violations[0]->path)->toBe('pedRegEvento/infPedReg/verAplic')
            ->and($e->violations[0]->kind)->toBe(XsdViolationKind::MinLength);
    });
});

it('throws NfseException when scheme file does not exist', function (): void {
    $builder = new CancellationBuilder(new XsdValidator('/nonexistent/path'));
    $chave = '12345678901234567890123456789012345678901234567890';

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(NfseException::class, 'Schema XSD não encontrado');
});

it('throws NfseException when XML loading fails', function (): void {
    $loader = Mockery::mock(XmlDocumentLoader::class);
    $loader->shouldReceive('__invoke')->andReturn(false);

    $builder = new CancellationBuilder(new XsdValidator(__DIR__.'/../../../storage/schemes', xmlDocumentLoader: $loader));
    $chave = '12345678901234567890123456789012345678901234567890';

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(NfseException::class, 'falha ao carregar documento');
});

it('validates a pedido whose author and chave carry an alphanumeric CNPJ', function (): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    $xml = $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: makeAlphanumericCnpj(),
        cpfAutor: null,
        chNFSe: makeAlphanumericChaveAcesso(),
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    );

    $xpath = parseCancelamentoXml($xml);

    expect($xpath->query('//n:infPedReg')->item(0)->getAttribute('Id'))->toBe('PRE'.makeAlphanumericChaveAcesso().'101101')
        ->and($xpath->evaluate('string(//n:CNPJAutor)'))->toBe('12ABC34501DE35')
        ->and($xpath->evaluate('string(//n:chNFSe)'))->toBe(makeAlphanumericChaveAcesso());
});

it('refuses a chave with a letter outside the inscrição federal', function (string $chave): void {
    $builder = new CancellationBuilder(makeXsdValidator());

    expect(fn () => $builder->buildAndValidate(
        tpAmb: 2,
        verAplic: '1.0',
        dhEvento: '2026-03-01T10:00:00-03:00',
        cnpjAutor: '12345678000195',
        cpfAutor: null,
        chNFSe: $chave,
        codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
        descricao: 'Erro na emissao da nota fiscal',
    ))->toThrow(NfseException::class, "attribute 'Id'");
})->with([
    'letra na posição 9' => ['33033021A'.'12345678000195'.'000000000000126010000010000'],
    'letra na posição 24' => ['330330212'.'12345678000195'.'A00000000000126010000010000'],
]);

it('declares the version of the layout in the pedido', function (Leiaute $leiaute, string $versao): void {
    $xpath = parseCancelamentoXml(buildCancelamento($leiaute, makeAlphanumericChaveAcesso()));

    expect($xpath->evaluate('string(/n:pedRegEvento/@versao)'))->toBe($versao);
})->with([
    'v1.01' => [Leiaute::V101, '1.01'],
    'v1.02' => [Leiaute::V102, '1.02'],
]);

it('validates a pedido for a chave with letters in the random code in the v1.02 layout', function (): void {
    $xpath = parseCancelamentoXml(buildCancelamento(Leiaute::V102, makeV102ChaveAcesso()));

    expect($xpath->query('//n:infPedReg')->item(0)->getAttribute('Id'))->toBe('PRE'.makeV102ChaveAcesso().'101101');
});

it('refuses a chave with letters in the random code in the v1.01 layout, whose schema has no such chave', function (): void {
    expect(fn () => buildCancelamento(Leiaute::V101, makeV102ChaveAcesso()))->toThrow(XsdValidationException::class);
});
