<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use OwnerPro\Nfsen\Dps\DTO\DpsData;
use OwnerPro\Nfsen\Dps\DTO\Serv\CServ;
use OwnerPro\Nfsen\Dps\DTO\Serv\Serv;
use OwnerPro\Nfsen\Dps\DTO\Toma\Toma;
use OwnerPro\Nfsen\Enums\NfseAmbiente;
use OwnerPro\Nfsen\Events\NfseEmitted;
use OwnerPro\Nfsen\Events\NfseFailed;
use OwnerPro\Nfsen\Events\NfseRejected;
use OwnerPro\Nfsen\Events\NfseRequested;
use OwnerPro\Nfsen\Exceptions\IndeterminateResultException;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Exceptions\XsdValidationException;
use OwnerPro\Nfsen\NfsenClient;
use OwnerPro\Nfsen\Operations\NfseEmitter;
use OwnerPro\Nfsen\Responses\ProcessingMessage;
use OwnerPro\Nfsen\Support\GzipCompressor;

covers(NfsenClient::class, NfseEmitter::class);

it('emitir returns success NfseResponse', function (DpsData $data) {
    Http::fake(['*' => Http::response(
        json_decode(file_get_contents(__DIR__.'/../fixtures/responses/emitir_sucesso.json'), true),
        201
    )]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->not->toBeNull();
    expect($response->xml)->toContain('<NFSe');
    expect($response->idDps)->toBe('DPS001');
    expect($response->alertas)->not->toBeEmpty();
    expect($response->tipoAmbiente)->toBe(2);
    expect($response->versaoAplicativo)->toBe('1.0.0');
    expect($response->dataHoraProcessamento)->toBe('2026-03-02T12:00:00-03:00');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse' &&
        $req->method() === 'POST' &&
        isset($req['dpsXmlGZipB64'])
    );
})->with('dpsData');

it('emitir throws IndeterminateResultException on timeout', function (DpsData $data) {
    Http::fake(['*' => function (): never {
        throw new ConnectionException('cURL error 28: Operation timed out after 30000 milliseconds with 0 bytes received');
    }]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    expect(fn () => $client->emitir($data))
        ->toThrow(IndeterminateResultException::class);
})->with('dpsData');

it('emitir throws IndeterminateResultException on 200 with unreadable body', function (DpsData $data) {
    Http::fake(['*' => Http::response('{"chaveAcesso":"NFS3550', 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    try {
        $client->emitir($data);
        test()->fail('Expected IndeterminateResultException');
    } catch (IndeterminateResultException $e) {
        expect($e->phase)->toBe('body');
    }
})->with('dpsData');

it('consultar()->nfse returns success NfseResponse', function () {
    $chave = makeChaveAcesso();
    $xmlB64 = base64_encode(gzencode('<NFSe/>'));
    Http::fake(['*' => Http::response(['nfseXmlGZipB64' => $xmlB64, 'chaveAcesso' => $chave], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->consultar()->nfse($chave);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe($chave);
    expect($response->xml)->toContain('<NFSe');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse/'.$chave &&
        $req->method() === 'GET'
    );
});

it('consultar()->dps returns success NfseResponse with chaveAcesso', function () {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_DPS_OK', 'idDps' => 'DPS001'], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->consultar()->dps('DPS123');

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('CHAVE_DPS_OK');
    expect($response->xml)->toBeNull();

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/dps/DPS123' &&
        $req->method() === 'GET'
    );
});

it('consultar()->dps keeps a 200 without chaveAcesso indeterminate', function () {
    // DpsGetResponse declara chaveAcesso required no 200: aceitar a falta
    // como sucesso encerraria a reconciliação pós-timeout sem identificador.
    Http::fake(['*' => Http::response(['idDps' => 'DPS001'], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    expect(fn () => $client->consultar()->dps('DPS123'))
        ->toThrow(IndeterminateResultException::class, 'chaveAcesso');
});

it('throws InvalidArgumentException for invalid IBGE code', function () {
    expect(fn () => NfsenClient::for(makePfxContent(), 'secret', '123'))
        ->toThrow(InvalidArgumentException::class, 'IBGE');
});

it('forStandalone creates client without Laravel container', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_STANDALONE'], 201)]);

    $client = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('CHAVE_STANDALONE');
})->with('dpsData');

it('for() falls back to forStandalone when config is null', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'STANDALONE_CHAVE'], 201)]);

    config()->offsetUnset('nfsen');

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('STANDALONE_CHAVE');
})->with('dpsData');

it('for() uses config values when config is present', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'PROD_CHAVE'], 201)]);

    config()->set('nfsen.ambiente', NfseAmbiente::PRODUCAO->value);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.nfse.gov.br/SefinNacional/nfse' &&
        $req->method() === 'POST'
    );
})->with('dpsData');

it('forStandalone uses custom prefeiturasJsonPath', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CUSTOM_PATH'], 201)]);

    $tmpJson = tempnam(sys_get_temp_dir(), 'pref');
    file_put_contents($tmpJson, json_encode([
        '9999999' => ['urls' => ['sefin_staging' => 'https://custom.sefin.test']],
    ]));

    try {
        $client = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', prefeiturasJsonPath: $tmpJson);
        $client->emitir($data);

        Http::assertSent(fn (Request $req) => $req->url() === 'https://custom.sefin.test/nfse');
    } finally {
        unlink($tmpJson);
    }
})->with('dpsData');

it('forStandalone uses custom schemasPath', function (DpsData $data) {
    // Fake garante que, se o schemasPath custom for ignorado (XSD default
    // válido), a emissão completa sem lançar — falhando o toThrow rapidamente.
    Http::fake(['*' => Http::response(['chaveAcesso' => 'IGNORED'], 201)]);

    $client = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999', schemasPath: '/nonexistent/schemas');

    expect(fn () => $client->emitir($data))->toThrow(NfseException::class);
})->with('dpsData');

it('emitir returns rejection with erros array', function (DpsData $data) {
    Http::fake(['*' => Http::response(
        json_decode(file_get_contents(__DIR__.'/../fixtures/responses/emitir_rejeicao.json'), true),
        200
    )]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeFalse();
    expect($response->erros)->toBeArray();
    expect($response->erros[0])->toBeInstanceOf(ProcessingMessage::class);
    expect($response->erros[0]->descricao)->toContain('CNPJ');
    expect($response->idDps)->toBe('DPS_ERR_001');
    expect($response->tipoAmbiente)->toBe(2);
    expect($response->versaoAplicativo)->toBe('1.0.0');
    expect($response->dataHoraProcessamento)->toBe('2026-03-02T12:00:00-03:00');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse' &&
        isset($req['dpsXmlGZipB64'])
    );
})->with('dpsData');

it('emitir treats an empty erro array as no error at all', function (DpsData $data) {
    // A API devolve `"erro": []` junto de um payload de sucesso. Classificar pela
    // presença da chave transformava nota autorizada em rejeição sem mensagem e
    // descartava a chaveAcesso — o caller ficava sem como reconciliar.
    Http::fake(['*' => Http::response([
        'erro' => [],
        'chaveAcesso' => 'CHAVE_AUTORIZADA',
        'idDps' => 'DPS042',
    ], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue()
        ->and($response->chave)->toBe('CHAVE_AUTORIZADA')
        ->and($response->idDps)->toBe('DPS042')
        ->and($response->erros)->toBeEmpty();
})->with('dpsData');

it('emitir dispatches NfseEmitted, not NfseRejected, when erro is an empty array', function (DpsData $data) {
    Event::fake();
    Http::fake(['*' => Http::response(['erro' => [], 'chaveAcesso' => 'CHAVE_AUTORIZADA'], 200)]);

    NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir($data);

    Event::assertDispatched(NfseEmitted::class);
    Event::assertNotDispatched(NfseRejected::class);
})->with('dpsData');

it('emitir keeps the response metadata when chaveAcesso is missing', function (DpsData $data) {
    // Sem chaveAcesso e sem envelope de erro, o idDps é o único identificador que
    // resta para reconciliar via consultar()->dps(). Este era o único dos três
    // branches de resposta que descartava tudo isso.
    Http::fake(['*' => Http::response([
        'idDps' => 'DPS_SEM_CHAVE',
        'tipoAmbiente' => 2,
        'versaoAplicativo' => '1.0.0',
        'dataHoraProcessamento' => '2026-03-02T12:00:00-03:00',
    ], 200)]);

    $response = NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir($data);

    expect($response->sucesso)->toBeFalse()
        ->and($response->chave)->toBeNull()
        ->and($response->idDps)->toBe('DPS_SEM_CHAVE')
        ->and($response->tipoAmbiente)->toBe(2)
        ->and($response->versaoAplicativo)->toBe('1.0.0')
        ->and($response->dataHoraProcessamento)->toBe('2026-03-02T12:00:00-03:00')
        ->and($response->erros[0]->descricao)->toContain('não contém chaveAcesso');
})->with('dpsData');

it('emitir accepts the uppercase idDPS spelling when chaveAcesso is missing', function (DpsData $data) {
    Http::fake(['*' => Http::response(['idDPS' => 'DPS_MAIUSCULO'], 200)]);

    $response = NfsenClient::for(makePfxContent(), 'secret', '9999999')->emitir($data);

    expect($response->sucesso)->toBeFalse()
        ->and($response->idDps)->toBe('DPS_MAIUSCULO');
})->with('dpsData');

it('emitir returns idDps from lowercase key on rejection', function (DpsData $data) {
    Http::fake(['*' => Http::response([
        'idDps' => 'DPS_LOWER',
        'erros' => [['descricao' => 'Erro', 'codigo' => 'E001']],
    ], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeFalse();
    expect($response->idDps)->toBe('DPS_LOWER');
})->with('dpsData');

it('emitir returns rejection on 4xx response with erro body', function (DpsData $data) {
    Http::fake(['*' => Http::response(['erro' => ['descricao' => 'Certificado inválido', 'codigo' => 'E401']], 401)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeFalse();
    expect($response->erros[0]->descricao)->toBe('Certificado inválido');
})->with('dpsData');

it('emitir throws IndeterminateResultException on server error', function (DpsData $data) {
    Http::fake(['*' => Http::response('Server Error', 500)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    expect(fn () => $client->emitir($data))
        ->toThrow(IndeterminateResultException::class);
})->with('dpsData');

it('emitir succeeds and reports error when event listener throws', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_OK'], 201)]);

    $reported = [];
    $this->app->bind(ExceptionHandler::class, function () use (&$reported) {
        return new class($reported) extends Handler
        {
            /** @param list<Throwable> $reported */
            public function __construct(private array &$reported)
            {
                parent::__construct(app());
            }

            public function report(Throwable $e): void
            {
                $this->reported[] = $e;
            }
        };
    });

    Event::listen(
        NfseRequested::class,
        function (): never {
            throw new RuntimeException('Listener exploded');
        }
    );

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($reported)->toHaveCount(1);
    expect($reported[0])->toBeInstanceOf(RuntimeException::class);
    expect($reported[0]->getMessage())->toBe('Listener exploded');
})->with('dpsData');

it('emitir uses Americana custom URL without operation path', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_AM'], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '3501608');
    $client->emitir($data);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://americanahomologacao.nfe.com.br/api/adn/dps/recepcao' &&
        isset($req['dpsXmlGZipB64'])
    );
})->with('dpsData');

it('emitir uses Santa Ana de Parnaiba custom URL with operation path', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_SP'], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '3547304');
    $client->emitir($data);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://producaorestrita.simplissweb.com.br/nfse' &&
        isset($req['dpsXmlGZipB64'])
    );
})->with('dpsData');

it('emitir returns rejection when response has no chaveAcesso', function (DpsData $data) {
    Http::fake(['*' => Http::response(['status' => 'ok'], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeFalse();
    expect($response->chave)->toBeNull();
    expect($response->erros[0]->descricao)->toBe('Resposta da API não contém chaveAcesso.');
})->with('dpsData');

it('emitir returns rejection with singular erro field', function (DpsData $data) {
    Http::fake(['*' => Http::response(['erro' => ['descricao' => 'Erro genérico na emissão', 'codigo' => 'E999']], 200)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeFalse();
    expect($response->erros[0]->descricao)->toBe('Erro genérico na emissão');
})->with('dpsData');

it('emitir uses producao URL when ambiente is PRODUCAO', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_PROD'], 201)]);

    $client = NfsenClient::forStandalone(
        makePfxContent(), 'secret', '9999999',
        ambiente: NfseAmbiente::PRODUCAO,
    );
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('CHAVE_PROD');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.nfse.gov.br/SefinNacional/nfse' &&
        $req->method() === 'POST'
    );
})->with('dpsData');

it('forStandalone defaults to sslVerify true', function () {
    $client = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999');

    $consulter = (new ReflectionProperty($client, 'consulter'))->getValue($client);
    $queryExecutor = (new ReflectionProperty($consulter, 'client'))->getValue($consulter);
    $httpClient = (new ReflectionProperty($queryExecutor, 'httpClient'))->getValue($queryExecutor);
    $sslVerify = (new ReflectionProperty($httpClient, 'sslVerify'))->getValue($httpClient);

    expect($sslVerify)->toBeTrue();
});

it('forStandalone uses default timeout and connectTimeout', function () {
    $client = NfsenClient::forStandalone(makePfxContent(), 'secret', '9999999');

    $consulter = (new ReflectionProperty($client, 'consulter'))->getValue($client);
    $queryExecutor = (new ReflectionProperty($consulter, 'client'))->getValue($consulter);
    $httpClient = (new ReflectionProperty($queryExecutor, 'httpClient'))->getValue($queryExecutor);
    $timeout = (new ReflectionProperty($httpClient, 'timeout'))->getValue($httpClient);
    $connectTimeout = (new ReflectionProperty($httpClient, 'connectTimeout'))->getValue($httpClient);

    expect($timeout)->toBe(30);
    expect($connectTimeout)->toBe(10);
});

it('configure enforces sslVerify true when ambiente is PRODUCAO even if config says false', function () {
    $client = NfsenClient::forStandalone(
        makePfxContent(), 'secret', '9999999',
        ambiente: NfseAmbiente::PRODUCAO,
        sslVerify: false,
    );

    $consulter = (new ReflectionProperty($client, 'consulter'))->getValue($client);
    $queryExecutor = (new ReflectionProperty($consulter, 'client'))->getValue($consulter);
    $httpClient = (new ReflectionProperty($queryExecutor, 'httpClient'))->getValue($queryExecutor);
    $sslVerify = (new ReflectionProperty($httpClient, 'sslVerify'))->getValue($httpClient);

    expect($sslVerify)->toBeTrue();
});

it('emitir accepts array and coerces to DpsData', function () {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_ARRAY'], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir([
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
            'regTrib' => [
                'opSimpNac' => '1',
                'regEspTrib' => '0',
            ],
            'xNome' => 'Empresa',
        ],
        'serv' => [
            'cServ' => [
                'cTribNac' => '010101',
                'xDescServ' => 'Serviço de Teste',
                'cNBS' => '123456789',
            ],
            'cLocPrestacao' => '3501608',
        ],
        'valores' => [
            'vServPrest' => ['vServ' => '100.00'],
            'trib' => [
                'tribMun' => [
                    'tribISSQN' => '1',
                    'tpRetISSQN' => '1',
                ],
                'indTotTrib' => '0',
            ],
        ],
    ]);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('CHAVE_ARRAY');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse' &&
        isset($req['dpsXmlGZipB64'])
    );
});

it('emitir throws when array is missing required keys', function () {
    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    expect(fn () => $client->emitir(['infDPS' => []]))
        ->toThrow(ErrorException::class);
});

it('emitir validates XML against XSD before sending', function () {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'SHOULD_NOT_REACH'], 201)]);

    $servico = new Serv(
        cServ: new CServ(
            cTribNac: 'INVALID_LONG_VALUE_THAT_WILL_FAIL_XSD',
            xDescServ: 'Serviço',
            cNBS: '123456789',
        ),
        cLocPrestacao: '3501608',
    );

    $data = new DpsData(
        infDPS: makeInfDps(),
        subst: null,
        prest: makePrestadorCnpj(),
        toma: null,
        interm: null,
        serv: $servico,
        valores: makeValoresMinimo(),
    );

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');

    expect(fn () => $client->emitir($data))
        ->toThrow(function (XsdValidationException $e): void {
            expect($e->getMessage())->toStartWith('XML inválido: ')
                ->and($e->violations[0]->path)->toBe('DPS/infDPS/serv/cServ/cTribNac');
        });

    Http::assertNothingSent();
});

it('emitir preserva a chave com xml null e alerta quando nfseXmlGZipB64 vem corrompido', function (DpsData $data, string $xmlCorrompido, string $motivo) {
    // A nota foi autorizada (chaveAcesso presente): um XML ilegível não pode
    // descartar a chave nem virar exceção — perder-se-ia a prova da emissão. O
    // motivo técnico da falha vai no complemento, para o consumidor agir.
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE123', 'nfseXmlGZipB64' => $xmlCorrompido], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue()
        ->and($response->chave)->toBe('CHAVE123')
        ->and($response->xml)->toBeNull()
        ->and($response->alertas)->toHaveCount(1)
        ->and($response->alertas[0]->codigo)->toBe('XML_ILEGIVEL')
        ->and($response->alertas[0]->descricao)->toContain('consultar()->nfse')
        ->and($response->alertas[0]->complemento)->toBe($motivo);
})->with('dpsData')->with([
    'base64 inválido' => ['!!!invalid!!!', 'Falha ao decodificar base64 do XML.'],
    'gzip inválido' => [base64_encode('not-gzip-data'), 'Falha ao descomprimir XML.'],
]);

it('emitir não anexa alerta de xml ilegível quando o campo não está corrompido', function (DpsData $data, array $body, ?string $xmlEsperado) {
    // Válido → xml presente, sem alerta. Ausente/vazio → xml null, mas também sem
    // alerta: só a corrupção comprovada de um campo presente gera o XML_ILEGIVEL.
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE123', ...$body], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue()
        ->and($response->chave)->toBe('CHAVE123')
        ->and($response->xml)->toBe($xmlEsperado)
        ->and(array_filter($response->alertas, fn ($a) => $a->codigo === 'XML_ILEGIVEL'))->toBeEmpty();
})->with('dpsData')->with([
    'nfseXmlGZipB64 válido' => [['nfseXmlGZipB64' => base64_encode(gzencode('<NFSe/>'))], '<NFSe/>'],
    'nfseXmlGZipB64 ausente' => [[], null],
    'nfseXmlGZipB64 vazio' => [['nfseXmlGZipB64' => ''], null],
]);

it('emitir dispara apenas NfseEmitted, nunca NfseFailed, quando o xml vem corrompido', function (DpsData $data) {
    Event::fake();
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE123', 'nfseXmlGZipB64' => '!!!invalid!!!'], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $client->emitir($data);

    Event::assertDispatched(NfseEmitted::class);
    Event::assertNotDispatched(NfseFailed::class);
})->with('dpsData');

it('emitir preserva os alertas da API junto ao alerta de xml ilegível', function (DpsData $data) {
    Http::fake(['*' => Http::response([
        'chaveAcesso' => 'CHAVE123',
        'nfseXmlGZipB64' => '!!!invalid!!!',
        'alertas' => [['codigo' => 'A001', 'descricao' => 'Alerta da SEFIN']],
    ], 201)]);

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999');
    $response = $client->emitir($data);

    expect($response->alertas)->toHaveCount(2)
        ->and($response->alertas[0]->codigo)->toBe('A001')
        ->and($response->alertas[1]->codigo)->toBe('XML_ILEGIVEL');
})->with('dpsData');

it('emitir throws NfseException when gzip compression fails', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'X'], 201)]);

    $compressor = Mockery::mock(GzipCompressor::class);
    $compressor->shouldReceive('__invoke')->andReturn(false);

    $client = makeNfsenClient(gzipCompressor: $compressor);

    expect(fn () => $client->emitir($data))
        ->toThrow(NfseException::class, 'comprimir XML');
})->with('dpsData');

it('for() uses ambiente override instead of config value', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_OVERRIDE'], 201)]);

    // Config is HOMOLOGACAO by default, but we override to PRODUCAO
    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999', NfseAmbiente::PRODUCAO);
    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.nfse.gov.br/SefinNacional/nfse' &&
        $req->method() === 'POST'
    );
})->with('dpsData');

it('for() ambiente override takes precedence over config', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_HOMO'], 201)]);

    config()->set('nfsen.ambiente', NfseAmbiente::PRODUCAO->value);

    // Config says PRODUCAO, but we override to HOMOLOGACAO
    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999', NfseAmbiente::HOMOLOGACAO);
    $client->emitir($data);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse');
})->with('dpsData');

it('for() uses ambiente override even when config is absent', function (DpsData $data) {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_NO_CONFIG'], 201)]);

    config()->offsetUnset('nfsen');

    $client = NfsenClient::for(makePfxContent(), 'secret', '9999999', NfseAmbiente::PRODUCAO);
    $client->emitir($data);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://sefin.nfse.gov.br/SefinNacional/nfse');
})->with('dpsData');

it('emitir throws when certificate cnpj does not match prestador cnpj', function (): void {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'SHOULD_NOT_REACH'], 201)]);

    $client = NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999');

    $data = new DpsData(
        infDPS: makeInfDps(),
        prest: makePrestadorCnpj(CNPJ: '99999999000199'),
        serv: makeServicoMinimo(),
        valores: makeValoresMinimo(),
    );

    expect(fn () => $client->emitir($data))
        ->toThrow(NfseException::class, 'CNPJ do certificado');

    Http::assertNothingSent();
});

it('emitir skips identity validation when validateIdentity is false', function (): void {
    Http::fake(['*' => Http::response(['chaveAcesso' => 'CHAVE_SKIP_VALID'], 201)]);

    $client = NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', validateIdentity: false);

    $data = new DpsData(
        infDPS: makeInfDps(),
        prest: makePrestadorCnpj(CNPJ: '99999999000199'),
        serv: makeServicoMinimo(),
        valores: makeValoresMinimo(),
    );

    $response = $client->emitir($data);

    expect($response->sucesso)->toBeTrue();
    expect($response->chave)->toBe('CHAVE_SKIP_VALID');
});

it('emitir sends a DPS on behalf of a prestador with an alphanumeric CNPJ', function (): void {
    Http::fake(['*' => Http::response(
        json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/emitir_sucesso.json'), true),
        201
    )]);

    $client = NfsenClient::forStandalone(makeIcpBrPfxContent(), 'secret', '9999999', validateIdentity: false);
    $client->emitir(new DpsData(
        infDPS: makeInfDps(),
        subst: null,
        prest: makePrestadorCnpj(CNPJ: makeAlphanumericCnpj()),
        toma: new Toma(CNPJ: makeAlphanumericCnpj(), xNome: 'Tomador Ltda'),
        interm: null,
        serv: makeServicoMinimo(),
        valores: makeValoresMinimo(),
    ));

    Http::assertSent(function (Request $req): bool {
        $xml = (string) gzdecode((string) base64_decode($req['dpsXmlGZipB64']));

        return str_contains($xml, 'Id="DPS3501608212ABC34501DE3500001000000000000001"')
            && str_contains($xml, '<prest><CNPJ>12ABC34501DE35</CNPJ>')
            && str_contains($xml, '<toma><CNPJ>12ABC34501DE35</CNPJ>');
    });
});

it('emitir validates the identity of a certificate whose CNPJ is alphanumeric', function (): void {
    Http::fake(['*' => Http::response(
        json_decode((string) file_get_contents(__DIR__.'/../fixtures/responses/emitir_sucesso.json'), true),
        201
    )]);

    $client = NfsenClient::for(makeAlphanumericIcpBrPfxContent(), 'secret', '9999999');
    $client->emitir(new DpsData(
        infDPS: makeInfDps(),
        prest: makePrestadorCnpj(CNPJ: makeAlphanumericCnpj()),
        serv: makeServicoMinimo(),
        valores: makeValoresMinimo(),
    ));

    Http::assertSent(function (Request $req): bool {
        $xml = (string) gzdecode((string) base64_decode($req['dpsXmlGZipB64']));

        return str_contains($xml, '<prest><CNPJ>12ABC34501DE35</CNPJ>');
    });
});

it('emitir refuses a prestador whose CNPJ differs from the alphanumeric one in the certificate', function (): void {
    Http::fake();

    $client = NfsenClient::for(makeAlphanumericIcpBrPfxContent(), 'secret', '9999999');

    expect(fn () => $client->emitir(new DpsData(
        infDPS: makeInfDps(),
        prest: makePrestadorCnpj(CNPJ: '12ABC34501DE43'),
        serv: makeServicoMinimo(),
        valores: makeValoresMinimo(),
    )))->toThrow(NfseException::class, 'CNPJ do certificado (12ABC34501DE35) não corresponde ao CNPJ do Prestador, que emite a DPS (12ABC34501DE43).');

    Http::assertNothingSent();
});
