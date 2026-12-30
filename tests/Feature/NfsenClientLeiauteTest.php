<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use OwnerPro\Nfsen\Dps\DTO\DpsData;
use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;
use OwnerPro\Nfsen\Enums\CodigoJustificativaSubstituicao;
use OwnerPro\Nfsen\Enums\Leiaute;
use OwnerPro\Nfsen\Enums\NfseAmbiente;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\NfsenClient;
use OwnerPro\Nfsen\Xml\DpsBuilder;
use OwnerPro\Nfsen\Xml\Nt009Scope;

covers(NfsenClient::class, DpsBuilder::class, Nt009Scope::class);

function fakeEmissionAccepted(): void
{
    Http::fake(['*' => Http::response(
        json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/emitir_sucesso.json'), true),
        201,
    )]);
}

/** @return array<string, mixed> */
function consumerShapedPayload(bool $withIbsCbs): array
{
    $payload = [
        'infDPS' => [
            'tpAmb' => '2',
            'dhEmi' => '2026-02-27T10:00:00-03:00',
            'verAplic' => '1.0',
            'serie' => '1',
            'nDPS' => '1',
            'dCompet' => '2026-02-27',
            'tpEmit' => '1',
            'cLocEmi' => '3501608',
        ],
        'prest' => [
            'CNPJ' => '12345678000195',
            'regTrib' => ['opSimpNac' => '1', 'regEspTrib' => '0'],
        ],
        'toma' => ['CNPJ' => '11222333000181', 'xNome' => 'Tomador Ltda'],
        'serv' => [
            'cLocPrestacao' => '3501608',
            'cServ' => ['cTribNac' => '010101', 'xDescServ' => 'Serviço', 'cNBS' => '123456789'],
        ],
        'valores' => [
            'vServPrest' => ['vServ' => '100.00'],
            'trib' => [
                'tribMun' => ['tribISSQN' => '1', 'tpRetISSQN' => '1'],
                'indTotTrib' => '0',
            ],
        ],
    ];

    if ($withIbsCbs) {
        $payload['IBSCBS'] = [
            'finNFSe' => '0',
            'indFinal' => '0',
            'cIndOp' => '010101',
            'indDest' => '0',
            'valores' => ['trib' => ['gIBSCBS' => ['CST' => '000', 'cClassTrib' => '000001']]],
        ];
    }

    return $payload;
}

it('sends the production layout by default', function () {
    fakeEmissionAccepted();

    NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999')->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->not->toContain('finNFSe');
    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS/n:IBSCBS'))->toContain('finNFSe');
});

it('sends the NT 009 layout when asked', function () {
    fakeEmissionAccepted();

    NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', leiaute: Leiaute::V102)->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->toContain('finNFSe', 'indDest');
});

it('follows nfsen.leiaute from the Laravel config', function () {
    fakeEmissionAccepted();
    config(['nfsen.leiaute' => 'v1.02']);

    NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->toContain('finNFSe');
});

it('lets the leiaute argument override the config', function () {
    fakeEmissionAccepted();
    config(['nfsen.leiaute' => 'v1.02']);

    NfsenClient::for(makePfxContent(), 'secret', '9999999', leiaute: Leiaute::V101)->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->not->toContain('finNFSe');
});

it('falls back to the production layout when the config has no leiaute key', function () {
    fakeEmissionAccepted();
    $config = config('nfsen');
    unset($config['leiaute']);
    config(['nfsen' => $config]);

    NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->not->toContain('finNFSe');
});

it('uses the leiaute argument when there is no Laravel config', function () {
    fakeEmissionAccepted();
    config(['nfsen' => null]);

    NfsenClient::for(makePfxContent(), 'secret', '9999999', leiaute: Leiaute::V102)->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->toContain('finNFSe');
});

it('falls back to the production layout when there is no Laravel config', function () {
    fakeEmissionAccepted();
    config(['nfsen' => null]);

    NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir(makeDpsNucleo());

    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS'))->not->toContain('finNFSe');
});

it('rejects an unknown leiaute in the config', function () {
    config(['nfsen.leiaute' => 'v2']);

    expect(fn () => NfsenClient::for(makePfxContent(), 'secret', '9999999'))
        ->toThrow(InvalidArgumentException::class, "Leiaute NFSe inválido: 'v2'.");
});

it('emits a consumer-shaped array payload in both layouts', function (Leiaute $leiaute, bool $withIbsCbs) {
    fakeEmissionAccepted();

    $response = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', leiaute: $leiaute)
        ->emitir(consumerShapedPayload($withIbsCbs));

    expect($response->sucesso)->toBeTrue();
    expect(in_array('finNFSe', childNames(sentDpsXml(), '/n:DPS/n:infDPS'), true))->toBe($leiaute === Leiaute::V102);
})->with([
    'produção, com IBSCBS' => [Leiaute::V101, true],
    'produção, sem IBSCBS' => [Leiaute::V101, false],
    'NT 009, com IBSCBS' => [Leiaute::V102, true],
    'NT 009, sem IBSCBS' => [Leiaute::V102, false],
]);

it('builds the replacement DPS in the NT 009 layout', function () {
    Http::fake(['*' => Http::response(['chaveAcesso' => makeChaveAcesso(), 'nfseXmlGZipB64' => base64_encode((string) gzencode('<NFSe/>'))], 201)]);

    NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', leiaute: Leiaute::V102)->substituir(
        makeChaveAcesso(),
        new DpsData(makeInfDps(), makePrestadorCnpj(), makeServicoMinimo(), makeValoresMinimo()),
        CodigoJustificativaSubstituicao::DesenquadramentoSimplesNacional,
    );

    expect(nameAfter(sentDpsXml(), '/n:DPS/n:infDPS', 'tpEmit'))->toBe('finNFSe');
    expect(nameAfter(sentDpsXml(), '/n:DPS/n:infDPS', 'cLocEmi'))->toBe('subst');
});

it('reports a custom schemasPath that has no v1.02 directory', function () {
    fakeEmissionAccepted();
    $client = NfsenClient::forStandalone(
        makePfxContent(), 'secret', '9999999',
        schemasPath: __DIR__.'/../fixtures',
        leiaute: Leiaute::V102,
    );

    expect(fn () => $client->emitir(makeDpsNucleo()))
        ->toThrow(NfseException::class, "Schema XSD não encontrado: 'DPS_v1.02.xsd' em '".__DIR__."/../fixtures/v1.02'.");
});

it('reads the NT 009 schemas from the v1.02 directory of a custom schemasPath', function () {
    fakeEmissionAccepted();
    $client = NfsenClient::forStandalone(
        makePfxContent(), 'secret', '9999999',
        schemasPath: __DIR__.'/../../storage/schemes',
        leiaute: Leiaute::V102,
    );

    expect($client->emitir(makeDpsNucleo())->sucesso)->toBeTrue();
});

it('keeps cancelling with the NT 009 layout selected', function () {
    Http::fake(['*' => Http::response(
        json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/cancelar_sucesso.json'), true),
        201,
    )]);

    $response = NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', leiaute: Leiaute::V102)
        ->cancelar(makeChaveAcesso(), CodigoJustificativaCancelamento::ErroEmissao, 'Erro na emissão da nota');

    expect($response->sucesso)->toBeTrue();
});

it('emits a consumer-shaped payload without cIndOp in the NT 009 layout', function () {
    fakeEmissionAccepted();
    $payload = consumerShapedPayload(withIbsCbs: true);
    unset($payload['IBSCBS']['cIndOp']);
    $payload['IBSCBS']['valores']['trib']['gIBSCBS'] = ['CST' => '410', 'cClassTrib' => '410001'];

    $response = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', leiaute: Leiaute::V102)->emitir($payload);

    expect($response->sucesso)->toBeTrue();
    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS/n:IBSCBS'))->toBe(['indFinal', 'valores']);
    expect(childNames(sentDpsXml(), '/n:DPS/n:infDPS/n:IBSCBS/n:valores/n:trib'))->toBe(['CST', 'cClassTrib']);
});

it('declares in the DPS the version of the layout in use', function (Leiaute $leiaute, string $versao) {
    fakeEmissionAccepted();

    NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', leiaute: $leiaute)->emitir(makeDpsNucleo());

    expect(xpathValue(sentDpsXml(), '/n:DPS/@versao'))->toBe($versao);
})->with([
    'v1.01' => [Leiaute::V101, '1.01'],
    'v1.02' => [Leiaute::V102, '1.02'],
]);

it('emits the v1.02 layout to the v2 address in production', function () {
    fakeEmissionAccepted();

    NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', ambiente: NfseAmbiente::PRODUCAO, leiaute: Leiaute::V102)
        ->emitir(makeDpsNucleo());

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sefin.nfse.gov.br/v2/nfse');
});

it('keeps emitting the v1.01 layout to the first production address', function () {
    fakeEmissionAccepted();

    NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', ambiente: NfseAmbiente::PRODUCAO)
        ->emitir(makeDpsNucleo());

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://sefin.nfse.gov.br/SefinNacional/nfse');
});

it('cancels in the v1.02 layout a NFS-e whose chave has letters in the random code', function () {
    Http::fake(['*' => Http::response(
        json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/cancelar_sucesso.json'), true),
        201,
    )]);

    NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', ambiente: NfseAmbiente::PRODUCAO, leiaute: Leiaute::V102)
        ->cancelar(makeV102ChaveAcesso(), CodigoJustificativaCancelamento::ErroEmissao, 'Erro na emissão da nota');

    Http::assertSent(function (Request $request): bool {
        $xml = (string) gzdecode((string) base64_decode((string) $request['pedidoRegistroEventoXmlGZipB64'], true));

        return $request->url() === 'https://sefin.nfse.gov.br/v2/nfse/'.makeV102ChaveAcesso().'/eventos'
            && preg_match('|<pedRegEvento [^>]*versao="1.02"|', $xml) === 1
            && str_contains($xml, '<chNFSe>'.makeV102ChaveAcesso().'</chNFSe>');
    });
});

it('keeps querying the distribution at the only ADN address that serves it, in the v1.02 layout', function () {
    Http::fake(['*' => Http::response(['StatusProcessamento' => 'NENHUM_DOCUMENTO_LOCALIZADO', 'LoteDFe' => []], 404)]);

    NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', ambiente: NfseAmbiente::PRODUCAO, leiaute: Leiaute::V102)
        ->distribuicao()->documentos(1);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://adn.nfse.gov.br/contribuintes/DFe/1'));
});

/** @return array{url: string, timeout: int|float, connect_timeout: int|float} */
function consultaObservada(Closure $consulta): array
{
    $observado = [];
    Http::fake(function (Request $request, array $options) use (&$observado) {
        $observado = ['url' => $request->url(), 'timeout' => $options['timeout'], 'connect_timeout' => $options['connect_timeout']];

        return Http::response(json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/consultar_nfse.json'), true), 200);
    });

    $consulta();

    return $observado;
}

it('gives one client its own timeout and keeps everything else from the configuration, leiaute included', function () {
    config(['nfsen.leiaute' => 'v1.02', 'nfsen.timeout' => 45, 'nfsen.connect_timeout' => 7]);

    $observado = consultaObservada(fn () => NfsenClient::for(makeIcpBrPfxContent(), 'secret', '9999999', NfseAmbiente::PRODUCAO, timeout: 8)
        ->consultar()->nfse(makeV102ChaveAcesso()));

    expect($observado)->toBe([
        'url' => 'https://sefin.nfse.gov.br/v2/nfse/'.makeV102ChaveAcesso(),
        'timeout' => 8,
        'connect_timeout' => 7,
    ]);
});

it('follows nfsen.timeout when for() is given no timeout', function () {
    config(['nfsen.timeout' => 45]);

    $observado = consultaObservada(fn () => NfsenClient::for(makeIcpBrPfxContent(), 'secret', '9999999')->consultar()->nfse(makeChaveAcesso()));

    expect($observado['timeout'])->toBe(45);
});

it('uses the timeout argument, or 30 seconds without it, when there is no Laravel config', function (?int $timeout, int $expected) {
    config(['nfsen' => null]);

    $observado = consultaObservada(fn () => NfsenClient::for(makeIcpBrPfxContent(), 'secret', '9999999', timeout: $timeout)->consultar()->nfse(makeChaveAcesso()));

    expect($observado['timeout'])->toBe($expected);
})->with([
    'com o argumento' => [8, 8],
    'sem o argumento' => [null, 30],
]);
