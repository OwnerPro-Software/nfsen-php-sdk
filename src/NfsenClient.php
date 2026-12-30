<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen;

use OwnerPro\Nfsen\Adapters\BaconQrCodeGenerator;
use OwnerPro\Nfsen\Adapters\CertificateManager;
use OwnerPro\Nfsen\Adapters\DanfseDataBuilder;
use OwnerPro\Nfsen\Adapters\DanfseHtmlRenderer;
use OwnerPro\Nfsen\Adapters\DompdfHtmlToPdfConverter;
use OwnerPro\Nfsen\Adapters\NfseHttpClient;
use OwnerPro\Nfsen\Adapters\PrefeituraResolver;
use OwnerPro\Nfsen\Adapters\XmlSigner;
use OwnerPro\Nfsen\Contracts\Driving\CancelsNfse;
use OwnerPro\Nfsen\Contracts\Driving\ConsultsNfse;
use OwnerPro\Nfsen\Contracts\Driving\DistributesNfse;
use OwnerPro\Nfsen\Contracts\Driving\EmitsNfse;
use OwnerPro\Nfsen\Contracts\Driving\QueriesDistribuicao;
use OwnerPro\Nfsen\Contracts\Driving\QueriesNfse;
use OwnerPro\Nfsen\Contracts\Driving\RendersDanfse;
use OwnerPro\Nfsen\Contracts\Driving\SubstitutesNfse;
use OwnerPro\Nfsen\Dps\DTO\DpsData;
use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;
use OwnerPro\Nfsen\Enums\CodigoJustificativaSubstituicao;
use OwnerPro\Nfsen\Enums\Leiaute;
use OwnerPro\Nfsen\Enums\NfseAmbiente;
use OwnerPro\Nfsen\Operations\Decorators\ConsulterWithDanfse;
use OwnerPro\Nfsen\Operations\Decorators\EmitterWithDanfse;
use OwnerPro\Nfsen\Operations\Decorators\SubstitutorWithDanfse;
use OwnerPro\Nfsen\Operations\NfseCanceller;
use OwnerPro\Nfsen\Operations\NfseConsulter;
use OwnerPro\Nfsen\Operations\NfseDanfseRenderer;
use OwnerPro\Nfsen\Operations\NfseDistributor;
use OwnerPro\Nfsen\Operations\NfseEmitter;
use OwnerPro\Nfsen\Operations\NfseSubstitutor;
use OwnerPro\Nfsen\Pipeline\NfseRequestPipeline;
use OwnerPro\Nfsen\Pipeline\NfseResponsePipeline;
use OwnerPro\Nfsen\Responses\NfseResponse;
use OwnerPro\Nfsen\Support\GzipCompressor;
use OwnerPro\Nfsen\Support\XsdValidator;
use OwnerPro\Nfsen\Xml\Builders\CancellationBuilder;
use OwnerPro\Nfsen\Xml\DpsBuilder;
use SensitiveParameter;

/**
 * @phpstan-import-type DpsDataArray from DpsData
 *
 * @api
 */
final readonly class NfsenClient implements CancelsNfse, EmitsNfse, QueriesDistribuicao, QueriesNfse, SubstitutesNfse
{
    private const int DEFAULT_TIMEOUT = 30; // @pest-mutate-ignore IncrementInteger,DecrementInteger — declaração de constante não conta como linha coberta; os testes fixam os 30 segundos.

    public function __construct(
        private EmitsNfse $emitter,
        private CancelsNfse $canceller,
        private SubstitutesNfse $substitutor,
        private ConsultsNfse $consulter,
        private DistributesNfse $distributor,
    ) {}

    /**
     * @param  bool|null  $danfse  `true`/`false` forçam ligar ou desligar o auto-render;
     *                             `null` (default) segue `config('nfsen.auto_danfse')`
     * @param  Leiaute|null  $leiaute  `null` (default) segue `config('nfsen.leiaute')`
     * @param  int|null  $timeout  em segundos, só para este cliente; `null` (default) segue
     *                             `config('nfsen.timeout')`
     */
    public static function for(
        #[SensitiveParameter] string $pfxContent,
        #[SensitiveParameter] string $senha,
        string $prefeitura,
        ?NfseAmbiente $ambiente = null,
        ?bool $danfse = null,
        ?Leiaute $leiaute = null,
        ?int $timeout = null,
    ): self {
        $danfse ??= function_exists('config') && config('nfsen.auto_danfse');

        return self::buildFor($pfxContent, $senha, $prefeitura, $ambiente, $danfse, $leiaute, $timeout);
    }

    private static function buildFor(
        #[SensitiveParameter] string $pfxContent,
        #[SensitiveParameter] string $senha,
        string $prefeitura,
        ?NfseAmbiente $ambiente,
        bool $danfse,
        ?Leiaute $leiaute,
        ?int $timeout,
    ): self {
        if (function_exists('config') && config('nfsen') !== null) {
            /** @var array{ambiente: int|string, timeout: int, connect_timeout: int, signing_algorithm: string, ssl_verify: bool, validate_identity: bool, auto_danfse?: bool, leiaute?: string} $config */
            $config = config('nfsen');

            return self::forStandalone(
                pfxContent: $pfxContent,
                senha: $senha,
                prefeitura: $prefeitura,
                ambiente: $ambiente ?? NfseAmbiente::fromConfig($config['ambiente']),
                timeout: $timeout ?? $config['timeout'],
                signingAlgorithm: $config['signing_algorithm'],
                sslVerify: $config['ssl_verify'],
                connectTimeout: $config['connect_timeout'],
                validateIdentity: $config['validate_identity'],
                danfse: $danfse,
                leiaute: $leiaute ?? Leiaute::fromConfig($config['leiaute'] ?? Leiaute::V101->value),
            );
        }

        return self::forStandalone(
            pfxContent: $pfxContent,
            senha: $senha,
            prefeitura: $prefeitura,
            ambiente: $ambiente ?? NfseAmbiente::HOMOLOGACAO,
            timeout: $timeout ?? self::DEFAULT_TIMEOUT,
            danfse: $danfse,
            leiaute: $leiaute ?? Leiaute::V101,
        );
    }

    /**
     * @param  bool  $danfse  anexa o DANFSe em PDF às respostas de emissão, substituição
     *                        e consulta
     */
    public static function forStandalone(
        #[SensitiveParameter] string $pfxContent,
        #[SensitiveParameter] string $senha,
        string $prefeitura,
        NfseAmbiente $ambiente = NfseAmbiente::HOMOLOGACAO,
        int $timeout = self::DEFAULT_TIMEOUT,
        string $signingAlgorithm = 'sha1',
        bool $sslVerify = true,
        ?string $prefeiturasJsonPath = null,
        ?string $schemasPath = null,
        int $connectTimeout = 10,
        bool $validateIdentity = true,
        bool $danfse = false,
        Leiaute $leiaute = Leiaute::V101,
    ): self {
        $jsonPath = $prefeiturasJsonPath ?? __DIR__.'/../storage/prefeituras.json';
        $schemasPath ??= __DIR__.'/../storage/schemes';

        $prefeituraResolver = new PrefeituraResolver($jsonPath, leiaute: $leiaute);
        $xsdValidator = new XsdValidator($leiaute->schemasPath($schemasPath));
        $certManager = new CertificateManager($pfxContent, $senha);
        $effectiveSslVerify = $ambiente === NfseAmbiente::PRODUCAO || $sslVerify;
        $httpClient = new NfseHttpClient($certManager->getCertificate(), $timeout, $connectTimeout, $effectiveSslVerify);

        $signer = new XmlSigner($certManager->getCertificate(), $signingAlgorithm);

        $pipeline = new NfseRequestPipeline(
            ambiente: $ambiente,
            prefeituraResolver: $prefeituraResolver,
            gzipCompressor: new GzipCompressor,
            signer: $signer,
            authorIdentity: $certManager,
            prefeitura: $prefeitura,
            httpClient: $httpClient,
            validateIdentity: $validateIdentity,
        );

        $queryExecutor = new NfseResponsePipeline($httpClient);
        $seFinUrl = $prefeituraResolver->resolveSeFinUrl($prefeitura, $ambiente);
        $adnUrl = $prefeituraResolver->resolveAdnUrl($prefeitura, $ambiente);
        $identity = $certManager->extract();
        $cnpjAutor = $identity['cnpj'] ?? ''; // @pest-mutate-ignore CoalesceRemoveLeft,EmptyStringToNotEmpty — cnpj may be null for CPF-only certs

        $dpsBuilder = new DpsBuilder($xsdValidator, $leiaute);
        $emitter = new NfseEmitter($pipeline, $dpsBuilder);
        $canceller = new NfseCanceller($pipeline, new CancellationBuilder($xsdValidator, $leiaute), $ambiente);
        $substitutor = new NfseSubstitutor($emitter);
        $distributor = new NfseDistributor($httpClient, $prefeituraResolver, $prefeitura, $adnUrl, $cnpjAutor);
        $consulter = new NfseConsulter($queryExecutor, $seFinUrl, $adnUrl, $prefeituraResolver, $prefeitura, $distributor);

        if (! $danfse) {
            return new self(
                emitter: $emitter,
                canceller: $canceller,
                substitutor: $substitutor,
                consulter: $consulter,
                distributor: $distributor,
            );
        }

        $renderer = self::buildDanfseRenderer();

        return new self(
            emitter: new EmitterWithDanfse($emitter, $renderer),
            canceller: $canceller,
            substitutor: new SubstitutorWithDanfse($substitutor, $renderer),
            consulter: new ConsulterWithDanfse($consulter, $renderer),
            distributor: $distributor,
        );
    }

    /** @phpstan-param DpsData|DpsDataArray $data */
    public function emitir(DpsData|array $data): NfseResponse
    {
        return $this->emitter->emitir($data);
    }

    /** @phpstan-param DpsData|DpsDataArray $data */
    public function emitirDecisaoJudicial(DpsData|array $data): NfseResponse
    {
        return $this->emitter->emitirDecisaoJudicial($data);
    }

    public function cancelar(string $chave, CodigoJustificativaCancelamento|string $codigoMotivo, string $descricao): NfseResponse
    {
        return $this->canceller->cancelar($chave, $codigoMotivo, $descricao);
    }

    public function solicitarAnaliseFiscalCancelamento(string $chave, CodigoJustificativaCancelamento|string $codigoMotivo, string $descricao): NfseResponse
    {
        return $this->canceller->solicitarAnaliseFiscalCancelamento($chave, $codigoMotivo, $descricao);
    }

    /** @phpstan-param DpsData|DpsDataArray $dps */
    public function substituir(string $chave, DpsData|array $dps, CodigoJustificativaSubstituicao|string $codigoMotivo, ?string $descricao = null): NfseResponse
    {
        return $this->substitutor->substituir($chave, $dps, $codigoMotivo, $descricao);
    }

    public function consultar(): ConsultsNfse
    {
        return $this->consulter;
    }

    public function distribuicao(): DistributesNfse
    {
        return $this->distributor;
    }

    /**
     * O DANFSe não tem customização: o layout inteiro vem da NT 008 e do XML da NFS-e.
     */
    public function danfse(): RendersDanfse
    {
        return self::buildDanfseRenderer();
    }

    private static function buildDanfseRenderer(): RendersDanfse
    {
        return new NfseDanfseRenderer(
            new DanfseDataBuilder,
            new DanfseHtmlRenderer(new BaconQrCodeGenerator),
            new DompdfHtmlToPdfConverter,
        );
    }
}
