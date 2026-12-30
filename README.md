# NFSe Nacional

[![CI](https://github.com/OwnerPro-Software/nfsen-php-sdk/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/OwnerPro-Software/nfsen-php-sdk/actions)
[![PHPStan Level 10](https://img.shields.io/badge/PHPStan-level%2010-brightgreen.svg)](https://phpstan.org/)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/ownerpro/nfsen-php-sdk.svg)](https://packagist.org/packages/ownerpro/nfsen-php-sdk)
[![PHP Version](https://img.shields.io/packagist/php-v/ownerpro/nfsen-php-sdk.svg)](https://packagist.org/packages/ownerpro/nfsen-php-sdk)
[![License](https://img.shields.io/packagist/l/ownerpro/nfsen-php-sdk.svg)](LICENSE)

Pacote PHP para emissão, cancelamento, substituição e consulta de **NFSe Padrão Nacional** ([nfse.gov.br](https://www.nfse.gov.br/)) via API REST. Funciona com Laravel 11/12/13 ou standalone (sem framework).

## Funcionalidades

- Emissão de NFSe (`emitir`)
- Cancelamento de NFSe (`cancelar`) e solicitação de análise fiscal quando o prazo do município expirou (`solicitarAnaliseFiscalCancelamento`)
- Substituição de NFSe (`substituir`)
- Consulta por chave de acesso, DPS, eventos e verificação de DPS
- Distribuição de documentos fiscais via ADN — consulta em lote por NSU (`distribuicao`)
- Assinatura digital XML com certificado A1 (PFX/P12)
- Validação XSD dos documentos
- Geração local do DANFSe (PDF/HTML) em conformidade com a NT 008 — DANFSe v2.1, com os blocos de Destinatário e IBS/CBS da reforma tributária
- Eventos Laravel opcionais (`NfseEmitted`, `NfseCancelled`, `NfseRejected`, etc.)
- mTLS sem escrita nomeada em disco
- 100% de cobertura de testes e tipos

## Requisitos

- PHP 8.3+
- Extensões: `curl`, `dom`, `zlib`, `openssl`, `mbstring`, `libxml`
- Laravel 11, 12 ou 13 (opcional — funciona standalone)

## Instalação

```bash
composer require ownerpro/nfsen-php-sdk
```

## Configuração

### Laravel

Publique o arquivo de configuração:

```bash
php artisan vendor:publish --tag=nfsen-config
```

Adicione as variáveis de ambiente no `.env`:

```env
NFSE_AMBIENTE=2                   # 1 = Producao, 2 = Homologacao (aceita: 'producao', 'production', 'homologacao', 'homologation')
NFSE_PREFEITURA=3550308           # Codigo IBGE do municipio (7 digitos)
NFSE_CERT_PATH=/caminho/cert.pfx  # Caminho do certificado PFX/P12
NFSE_CERT_SENHA=senha             # Senha do certificado
NFSE_TIMEOUT=30
NFSE_CONNECT_TIMEOUT=10
NFSE_SIGNING_ALGORITHM=sha1
NFSE_SSL_VERIFY=true
NFSE_VALIDATE_IDENTITY=true          # Valida CNPJ/CPF do certificado contra o prestador da DPS
NFSE_LEIAUTE=v1.01                   # v1.01 (padrao) ou v1.02 (NT 009, SEFIN v2 em producao)
```

A variavel `NFSE_VALIDATE_IDENTITY` (padrao: `true`) controla se o SDK verifica que o CNPJ ou CPF do certificado digital corresponde ao prestador informado na DPS antes de enviar a requisicao. Desative (`false`) apenas quando um representante legal (contador ou procurador com procuracao eletronica) emite notas em nome de terceiros.

#### Timeout por cliente

`NFSE_TIMEOUT` vale para todos os clientes. Para um cliente só, por exemplo o da consulta
feita logo depois de um timeout na emissão, passe `timeout:` a `for()`:

```php
$client = NfsenClient::for($pfxContent, $senha, $prefeitura, timeout: 8);
```

Todo o resto continua vindo da configuração, o leiaute incluído. Não use
`forStandalone()` para isso: ele não lê a configuração e assume `Leiaute::V101`, o que
em produção é outro endereço da SEFIN (ver "Leiaute 1.02 (NT 009)").

### Standalone (sem Laravel)

```php
use OwnerPro\Nfsen\Enums\NfseAmbiente;
use OwnerPro\Nfsen\NfsenClient;

$client = NfsenClient::forStandalone(
    pfxContent: file_get_contents('/caminho/certificado.pfx'),
    senha: 'senha_certificado',
    prefeitura: '3550308',
    ambiente: NfseAmbiente::HOMOLOGACAO,
);
```

A validação de identidade confere o certificado contra o **emitente** da DPS, que
`infDPS/tpEmit` designa — o prestador (1), o tomador (2) ou o intermediário (3).
Com `tpEmit` 2 ou 3, quem assina é o tomador ou o intermediário, e é o CNPJ/CPF
dele que precisa bater. Certificado e emitente que se identificam por documentos
de tipos diferentes (e-CPF contra emitente que só declara CNPJ, ou o inverso)
também são recusados: não há como conferir se são a mesma pessoa.

Para desabilitar a validacao de identidade (representante legal / contador):

```php
$client = NfsenClient::forStandalone(
    pfxContent: file_get_contents('/caminho/certificado.pfx'),
    senha: 'senha_certificado',
    prefeitura: '3550308',
    ambiente: NfseAmbiente::HOMOLOGACAO,
    validateIdentity: false,
);
```

## Uso

### Emitir NFSe

```php
$response = $client->emitir([
    'infDPS' => [
        'tpAmb'    => '2',                          // 1 = Producao, 2 = Homologacao
        'dhEmi'    => gmdate('Y-m-d\TH:i:sP'),      // Data/hora emissao (UTC: TSDateTimeUTC exige offset de minuto zero)
        'verAplic' => 'MeuSistema_v1.0',
        'serie'    => '1',
        'nDPS'     => '1',
        'dCompet'  => date('Y-m-d'),                // Data de competencia
        'tpEmit'   => '1',                          // 1 = Prestador
        'cLocEmi'  => '3550308',                    // Codigo IBGE 7 digitos
    ],
    'prest' => [
        'CNPJ'    => '00000000000000',
        'fone'    => '11999999999',
        'regTrib' => [
            'opSimpNac'   => '2',                   // 1 = Nao Optante, 2 = MEI, 3 = ME/EPP
            'regEspTrib'  => '0',                   // 0 = Nenhum
        ],
    ],
    'toma' => [
        'xNome' => 'Tomador Exemplo Ltda',
        'CPF'   => '00000000000',
        'end'   => [
            'xLgr'   => 'Rua Exemplo',
            'nro'    => '100',
            'xBairro' => 'Centro',
            'endNac' => [
                'cMun' => '3550308',
                'CEP'  => '01001000',
            ],
        ],
    ],
    'serv' => [
        'cLocPrestacao' => '3550308',
        'cServ' => [
            'cTribNac'    => '010101',
            'xDescServ'   => 'Desenvolvimento de software sob encomenda',
            'cNBS'        => '116030000',
            'cIntContrib' => '1234',
        ],
    ],
    'valores' => [
        'vServPrest' => ['vServ' => '1000.00'],
        'trib' => [
            'tribMun' => [
                'tribISSQN'  => '1',               // 1 = Operacao tributavel
                'tpRetISSQN' => '1',               // 1 = Nao retido
            ],
            'indTotTrib' => '0',
        ],
    ],
]);

if ($response->sucesso) {
    echo "Chave: {$response->chave}\n";
    echo "XML: {$response->xml}\n";
} else {
    foreach ($response->erros as $erro) {
        echo "[{$erro->codigo}] {$erro->mensagem} - {$erro->descricao}";
    }
}
```

### Tomador sem endereço ou sem identificação

O grupo `toma` e o endereço dentro dele são opcionais no XSD (`minOccurs="0"` em
`infDPS/toma` e em `TCInfoPessoa/end`), nos dois leiautes:

```php
// Tomador identificado, sem endereço
'toma' => [
    'xNome' => 'Fulano de Tal',
    'CPF'   => '00000000000',
],

// Tomador não identificado: deixe a chave 'toma' de fora
```

Não existe tomador só com nome: `TCInfoPessoa` exige um entre `CNPJ`, `CPF`, `NIF` e
`cNaoNIF`. Um `toma` sem nenhum deles é recusado antes do envio com `InvalidDpsArgument`
(`[infDPS/toma] Somente 1 dos seguintes campos deve ser informado: CNPJ, CPF, NIF, código
de não NIF (cNaoNIF). Nenhum foi informado.`). Para emitir sem CPF/CNPJ, omita o grupo
inteiro; no DANFSe o bloco do tomador sai como "não identificado".

As regras de negócio da SEFIN voltam a exigir a identificação e o endereço em alguns
cenários (Anexo VI v1.04.01, aba de regras de negócio da DPS, regras 329, 348 a 351 e 356):

| Quando | A SEFIN exige | Rejeição |
|---|---|---|
| ISSQN retido pelo tomador (`tpRetISSQN = 2`) | `CNPJ` ou `CPF` e `end/endNac` | E0204, E0237, E0241 |
| `cTribNac` com incidência do ISSQN no município do tomador | `CNPJ` ou `CPF` e `end/endNac` | E0241 |
| `cClassTrib` com tributação de IBS/CBS e `cIndOp` com incidência no endereço do tomador | `CNPJ` ou `CPF` e `end/endNac` | E0239, E0243 |
| Tomador identificado por `NIF` ou `cNaoNIF` | `end/endExt` | E0242 |

O terceiro caso inclui o código residual de serviços. Pelo Anexo VII v1.03.00, o local
de incidência do IBS é o endereço do tomador nos `cIndOp` `010106`, `100101`, `100301` e
`100501`, e o do destinatário — que com `indDest = 0` é o próprio tomador — nos
`010103`, `100102`, `100201`, `100302`, `100401`, `100502` e `100601`. O `100301` é o
código residual da tabela ("demais serviços, em operações onerosas"): com ele e com
tributação de IBS/CBS, a nota sem tomador, ou com tomador sem endereço nacional, é
rejeitada.

O SDK não aplica essas regras: a DPS é enviada e a rejeição chega em `$response->erros`.
A regra E0235 (endereço obrigatório para tomador com CNPJ) só é executada no
compartilhamento de NFS-e dos municípios com o ADN, não na DPS enviada à SEFIN.

Pela NT 009 (item 2.10; regras 353 e 354, ainda com código `EXXX`), o `cMun` do endereço
informado precisa ser o do cadastro CNPJ/CPF do tomador, em qualquer serviço, ou a DPS é
rejeitada. O item entrou na Produção Restrita em 25/11/2026 e não tem data para a
produção. O SDK não consulta o cadastro: quem emite com endereço digitado ou
desatualizado precisa tratar essa rejeição.

### CNPJ alfanumérico

O SDK aceita o CNPJ alfanumérico — 14 posições, as doze primeiras com dígitos ou
letras maiúsculas e as duas últimas numéricas — nos campos de CNPJ da DPS e do
pedido de evento, no identificador da DPS, na chave de acesso e no DANFSe.

Informe o CNPJ **sem máscara e em maiúsculas**: `12ABC34501DE35`, não
`12.ABC.345/01DE-35` nem `12abc34501de35`. Qualquer outra forma é recusada antes
do envio:

| Onde | O que é aceito | Exceção |
|------|----------------|---------|
| CNPJ de quem emite a DPS (`DpsId::generate()`) | `[0-9A-Z]{12}[0-9]{2}` | `InvalidDpsArgument` |
| Demais CNPJs (tomador, intermediário, autor do evento) | `[0-9A-Z]{14}` (`TSCNPJ`) | `XsdValidationException` |
| Chave de acesso | 50 posições numéricas, com letras só na inscrição federal (posições 10 a 23) e no código aleatório do leiaute 1.02 (posições 46 a 49) | `InvalidArgumentException` |

O leiaute embarcado em `storage/schemes/` continua sendo o de produção
(`esquemas-xsd-v1.01-20260209.zip`). Do pacote de Produção Restrita
`esquemas-xsd-producao-restrita-20261124.zip` vieram os padrões de identificador
(`TSCNPJ`, `TSIdDPS`, `TSIdNFSe`, `TSChaveNFe` e os Ids de evento) e três ajustes
de `tiposSimples_v1.01.xsd` que mudam o que a validação local aceita:

- `TSSerieDPS`: a série da DPS de 90000 a 99999 passa a ser recusada.
- `TSDesc2000`: `xDescServ` e `xOutInf` só com espaços em branco passam a ser
  recusados.
- `TSDateTimeUTC`: a vírgula deixa de valer como dígito de mês e como sinal de fuso.

O leiaute 1.02, da NT 009, é opcional e fica em diretório próprio (ver "Leiaute 1.02
(NT 009)"). No leiaute `v1.01`, dois pontos divergem do pacote de propósito, e estão
marcados no próprio XSD:

- `TSChaveNFSe` admite letras nas posições 10 a 23, onde a regra de formação
  descrita em `TSIdNFSe` põe a inscrição federal. O pacote admite nas posições 7 a
  20, o que recusaria a chave de um CNPJ com letra na 12ª posição.
- `TSIdPedRegEvt`, `TSIdEvento` e `TSIdNumEvento` não exigem tipo de inscrição 1 ou
  2 na 9ª posição da chave, para não recusar localmente um cancelamento que hoje é
  enviado. `TSIdNumEvento` mantém ainda as 59 posições do pacote de produção, que o
  pacote novo reduz para 56.

O suporte segue o XSD e a NT 009 (item 2.1); ainda não foi exercitado contra a
SEFIN com um CNPJ alfanumérico real.

### Leiaute 1.02 (NT 009)

Desde 08/12/2026 a Produção tem dois ambientes em paralelo, cada um com o seu leiaute e
os seus endereços. O SDK carrega os dois e a escolha é de quem configura. O que o SDK
implementa de cada nota técnica da reforma está em
[`docs/notas-tecnicas.md`](docs/notas-tecnicas.md).

| Valor | Leiaute | XSD | SEFIN em produção | ADN em produção |
|---|---|---|---|---|
| `v1.01` (padrão) | NT 004 e NT 007 | `storage/schemes/` | `sefin.nfse.gov.br/SefinNacional` | `adn.nfse.gov.br` |
| `v1.02` | NT 009 v1.02, Releases 1 a 3 | `storage/schemes/v1.02/` | `sefin.nfse.gov.br/v2` | `adn.nfse.gov.br` |

```php
use OwnerPro\Nfsen\Enums\Leiaute;

$client = NfsenClient::for($pfxContent, $senha, $prefeitura, leiaute: Leiaute::V102);
```

Sem o argumento, `for()` segue `NFSE_LEIAUTE`; `forStandalone()` recebe `leiaute:` e usa
`Leiaute::V101` por padrão. `NFSE_LEIAUTE=nt009`, o nome que este leiaute tinha antes de
virar a versão 1.02, continua aceito e equivale a `v1.02`.

O leiaute escolhido vale para o cliente inteiro: a DPS e o pedido de cancelamento saem
com `versao="1.02"`, validados pelo pacote `esquemas-xsd-v1.02-20261208`, e emissão,
consulta e cancelamento usam a SEFIN v2. A distribuição segue em `adn.nfse.gov.br`: o
ADN v2 só recebe lotes de documentos (`ADN-v2-Recepcao-swagger.json`) e não tem rota
para o contribuinte. O portal avisa que os
endereços do primeiro ambiente seguem no ar "durante o período de transição", com a data
de desligamento a sair em nota técnica própria. Quem precisa dos dois ambientes ao mesmo
tempo, por exemplo para cancelar uma nota emitida no primeiro, cria um cliente por
leiaute.

Na Produção Restrita há um endereço só, o mesmo nos dois leiautes. O município que
declara endereço próprio em `storage/prefeituras.json` também o mantém nos dois.

> **Não exercitado contra a SEFIN.** A conferência do leiaute 1.02 é a do XSD publicado, e
> a das rotas, a do swagger: `storage/schemes/SefinNacional-v2-swagger.json`, lido em
> 29/12/2026, declara as mesmas rotas e as mesmas respostas do primeiro ambiente, sob
> `/v2/`. A única diferença de contrato é a mensagem de erro, que perde o campo
> `mensagem` e fica com `codigo`, `descricao` e `complemento`. Nenhum documento foi
> enviado. Segue sem resposta se a SEFIN v2 aceita evento de uma nota emitida no primeiro
> ambiente, e se a distribuição traz as notas dos dois.

**Chave de acesso (item 2.17).** No leiaute 1.02, os nove dígitos aleatórios da chave
viram a série da DPS (5) e um código de 4 posições que aceita letras maiúsculas. A chave
continua com 50 posições. Consulta, cancelamento, substituição e distribuição aceitam
os dois formatos em qualquer leiaute. O que leva a chave dentro de um XML, o pedido de
cancelamento e a DPS de substituição, só valida com letras no código no leiaute `v1.02`,
porque o XSD do `v1.01` não conhece essa chave.

A mesma entrada serve aos dois leiautes. No `v1.02`, o SDK reposiciona:

| Entrada | XML no leiaute `v1.02` |
|---|---|
| `IBSCBS.finNFSe` | `infDPS/finNFSe`. Sem o grupo `IBSCBS`, `0` |
| `IBSCBS.indDest`, `IBSCBS.dest` | `infDPS/indDest` e `infDPS/dest`. Sem o grupo `IBSCBS`, `indDest = 0` |
| `cServ.xDescServ` | último filho de `cServ` |
| `trib.gIBSCBS.CST`, `.cClassTrib` | `IBSCBS/valores/trib/CST` e `/cClassTrib`, antes de `gIBSCBS` |
| `trib.gIBSCBS` | emitido sempre que `IBSCBS.cIndOp` é informado, vazio quando só `CST` e `cClassTrib` vieram |
| `IBSCBS.cIndOp` ausente | `cIndOp` e `gIBSCBS` não são emitidos (ver abaixo) |
| `vDedRed.pDR`, `vDedRed.vDR` | `valores/vAjusteBC/pAjusteBCISSQN` e `/vAjusteBCISSQN` |

Quatro grupos mudaram de forma na NT 009 e ainda são recusados no leiaute `v1.02`, com
`InvalidDpsArgument` antes de qualquer envio (`O grupo serv/comExt ainda não é suportado
no leiaute da NT 009.`): `serv/comExt`, `IBSCBS/imovel`, `IBSCBS/valores/gReeRepRes` e
`valores/vDedRed/documentos`.

**Classificação sem tributação a declarar (item 2.16).** No leiaute `v1.02`, as regras
694/695 e 781/782 do Anexo VI v1.04.01 tratam `cIndOp` e `gIBSCBS` como um par: os dois
são obrigatórios quando o `cClassTrib` indica tributação e os dois são proibidos quando
não indica. O critério é o indicador `ind_gIBSCBS` da Tabela CST e Classificação
Tributária, consultado por `cClassTrib` e data de competência; a NT cita os CST 400, 410
e 820 "em particular", não como lista fechada. O SDK não conhece essa tabela, então quem
decide é quem chama: **deixe `cIndOp` de fora** (`null` no DTO, chave ausente no array) e o SDK omite
`cIndOp` e `gIBSCBS`. Um `gIBSCBS` com `cCredPres`, `gTribRegular` ou `gDif` é emitido
mesmo sem `cIndOp`, para nada sumir em silêncio. No leiaute `v1.01` o `cIndOp` continua
obrigatório, e a falta dele é recusada com `IBSCBS/cIndOp é obrigatório no leiaute v1.01.`

Ficam de fora:

- **Simples Nacional** (`opSimpNac` 4, `regApIBSCBSSN`, `cAtvSN`; item 2.4) e **notas de
  ajuste** (`finNFSe` 1 e 2; item 2.2): a NT os descreve, mas o XSD de 08/12/2026 não os
  traz. O cronograma do portal dá o Simples Nacional como Release 4, em desenvolvimento.
- **Grupos e campos do XSD** sem entrada no DTO: `bensMoveis`, `condominios`,
  `atvEvento/cMun` e os campos novos de `comExt`.
- **`emitRepres`** (item 2.18): grupo que a SEFIN gera na NFS-e emitida por representante
  ou procurador. O SDK não o lê, e a NT 008 não o imprime.

O diretório `v1.02/` é cópia sem alteração do pacote `esquemas-xsd-v1.02-20261208.zip`,
que é idêntico, byte a byte, ao `esquemas-xsd-producao-restrita-20261208.zip`.

Quem passa `schemasPath` próprio a `forStandalone()` precisa ter o subdiretório `v1.02/`
dentro dele, com os arquivos de `storage/schemes/v1.02/`. Sem isso, a emissão no leiaute
`v1.02` falha com `Schema XSD não encontrado: 'DPS_v1.02.xsd' em '<schemasPath>/v1.02'.`

### Emitir NFSe por decisão judicial — não suportado

`emitirDecisaoJudicial()` existe na interface, mas lança `NfseException` na entrada, antes
de qualquer evento ou requisição. A operação não é implementável a partir de uma DPS:

```php
$client->emitirDecisaoJudicial($dps);   // NfseException
```

O `decisao-judicial/nfse` recebe o **documento NFS-e completo**, não a DPS — o corpo é
`NFSeBypassPostRequest.xmlGZipB64`, descrito no `SefinNacional-swagger.json` como "Documento
XML da NFSe compactado no padrão GZIP". Em `TCInfNFSe` a `DPS` é apenas o último filho, ao
lado de campos que só o gerador da nota preenche — `nNFSe`, `nDFSe`, `cStat` (102 = NFS-e de
Decisão Judicial), `dhProc` e os valores já apurados (`vBC`, `pAliqAplic`, `vISSQN`). O
`ambGer` (`TSAmbGeradorNFSe`) admite apenas `1-Prefeitura` e `2-Sistema Nacional da NFS-e`:
não há valor para contribuinte, e `tpEmis` 2 descreve "emissão original em leiaute próprio do
município com transcrição para o modelo nacional".

Emitir por decisão judicial cabe, portanto, a quem gera a NFS-e. Se você detém essa
autorização e já monta o XML da nota, a chamada é um POST direto ao endpoint — este SDK não
constrói nem assina documentos `NFSe`.

### Cancelar NFSe

```php
use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;

$response = $client->cancelar(
    chave: '00000000000000000000000000000000000000000000000000',
    codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
    descricao: 'Erro na emissao da nota fiscal',
);
```

Codigos de cancelamento: `ErroEmissao`, `ServicoNaoPrestado`, `Outros`.

### Solicitar análise fiscal para cancelamento

Cada município parametriza o prazo de cancelamento direto. Passado esse prazo, a SEFIN
rejeita `cancelar()` com o código `E0822` ("O prazo para o cancelamento da NFS-e expirou,
conforme parametrização do município emissor da NFS-e") e o único caminho é pedir análise
fiscal — o evento `e101103`, mesmo fluxo que o portal nacional oferece.

```php
use OwnerPro\Nfsen\Enums\CodigoJustificativaCancelamento;

$response = $client->solicitarAnaliseFiscalCancelamento(
    chave: '00000000000000000000000000000000000000000000000000',
    codigoMotivo: CodigoJustificativaCancelamento::ErroEmissao,
    descricao: 'Prazo de cancelamento direto expirado',
);
```

Os códigos de motivo são os mesmos do cancelamento: `ErroEmissao`, `ServicoNaoPrestado`,
`Outros`.

Sucesso aqui significa **pedido registrado**, não nota cancelada: a NFS-e segue válida até
o fisco decidir. O SDK dispara `NfseFiscalAnalysisRequested`, nunca `NfseCancelled`.

#### Acompanhar a análise

`TStat` (situação da NFS-e) não tem estado para análise em curso — a nota continua
"Gerada" o tempo todo. O que muda são os eventos vinculados à chave, e
`situacaoCancelamento()` os resume numa chamada ao ADN:

```php
use OwnerPro\Nfsen\Enums\SituacaoCancelamento;

$situacao = $client->consultar()->situacaoCancelamento($chave);

// SemPedido | EmAnalise | Deferido | Indeferido
if ($situacao === SituacaoCancelamento::EmAnalise) {
    // "cancelamento sob análise fiscal" — mesmo estado que o portal nacional exibe
}
```

Vence o evento de maior NSU, então um pedido novo depois de um indeferimento volta a
reportar `EmAnalise`. Consulta rejeitada pelo ADN lança `NfseException`: rejeição não é
situação da nota.

Se você já consome `distribuicao()->documentos($nsu)`, os eventos `105104`/`105105` chegam
nesse fluxo por NSU — o desfecho vem por lote, sem varrer nota a nota.

### Substituir NFSe

O método `substituir()` emite uma DPS com o grupo `subst` preenchido automaticamente. O ADN (Ambiente de Dados Nacional) cancela a nota original ao processar a DPS substituta — uma única requisição.

> **Nota:** O registro do evento de cancelamento por substituição (`e105102`) via API Eventos (`POST /nfse/{chave}/eventos`) é restrito a sistemas municipais conveniados com o ADN — o autor desse evento é o município emissor (MEmis), não o contribuinte. O cancelamento da nota original ocorre automaticamente ao emitir a DPS com o grupo `subst` preenchido.

```php
use OwnerPro\Nfsen\Enums\CodigoJustificativaSubstituicao;

$response = $client->substituir(
    chave: '00000000000000000000000000000000000000000000000000',
    dps: $dpsSubstituta, // DPS da nota substituta (mesma estrutura do emitir)
    codigoMotivo: CodigoJustificativaSubstituicao::Outros,
    descricao: 'Substituicao por correcao de dados',
);

// NfseResponse (mesmo retorno do emitir)
if ($response->sucesso) {
    echo "Chave substituta: {$response->chave}";
} else {
    foreach ($response->erros as $erro) {
        echo "[{$erro->codigo}] {$erro->descricao}\n";
    }
}
```

Codigos de substituição: `DesenquadramentoSimplesNacional`, `EnquadramentoSimplesNacional`, `InclusaoRetroativaImunidadeIsencao`, `ExclusaoRetroativaImunidadeIsencao`, `RejeicaoTomadorIntermediario`, `Outros`.

### Consultas

```php
use OwnerPro\Nfsen\Enums\TipoEvento;

// Consultar NFSe por chave de acesso
$response = $client->consultar()->nfse($chave);
// sucesso: true apenas em HTTP 2xx com corpo legível e com `nfseXmlGZipB64`
// presente (um 2xx sem ele não ocorre em operação normal e lança
// IndeterminateResultException — nunca vira sucesso com xml: null). Qualquer
// outro status (401, 404, 429, 5xx…) lança HttpException — inclusive quando o
// corpo é um JSON de gateway sem o envelope `erros`/`erro` da SEFIN. Um 5xx
// que traz o envelope é rejeição definitiva e volta como sucesso: false.

// Consultar DPS por ID
$response = $client->consultar()->dps($idDps);
// Quando a SEFIN responde 404 (DPS inexistente), a resposta traz um erro
// dedicado: $response->erros[0]->codigo === NfseResponse::DPS_NOT_FOUND.
// Sinal inequívoco de "não existe" — distinto de erros transitórios
// (401/403/429/5xx lançam HttpException, pois consulta não altera estado;
// falha de transporte lança IndeterminateResultException). Um 2xx sem
// `chaveAcesso` não ocorre em operação normal e lança
// IndeterminateResultException (nunca vira sucesso com chave: null).

// Obter PDF do DANFSE
$response = $client->consultar()->danfse($chave);
// $response->pdf contém o conteúdo binário do PDF
file_put_contents('danfse.pdf', $response->pdf);

// Consultar eventos (tipoEvento é obrigatório)
$response = $client->consultar()->eventos(
    chave: $chave,
    tipoEvento: TipoEvento::Cancelamento, // e101101
    nSequencial: 1,
);
// Tipos disponíveis (nome — código, conforme tiposEventos_v1.01.xsd):
// Cancelamento — 101101                          SolicitacaoCancelamentoAnaliseFiscal — 101103
// CancelamentoPorSubstituicao — 105102           CancelamentoDeferidoAnaliseFiscal — 105104
// CancelamentoIndeferidoAnaliseFiscal — 105105   ConfirmacaoPrestador — 202201
// RejeicaoPrestador — 202205                     ConfirmacaoTomador — 203202
// RejeicaoTomador — 203206                       ConfirmacaoIntermediario — 204203
// RejeicaoIntermediario — 204207                 ConfirmacaoTacita — 205204
// AnulacaoRejeicao — 205208                      CancelamentoPorOficio — 305101
// BloqueioPorOficio — 305102                     DesbloqueioPorOficio — 305103
// InclusaoNfseDan — 467201                       TributosNfseRecolhidos — 907201
//
// No sucesso, $response->eventos traz um EventoConsultado por item devolvido e
// $response->xml repete o XML do primeiro:
foreach ($response->eventos as $evento) {
    $evento->tipoEvento;                  // TipoEvento|null
    $evento->numeroPedidoRegistroEvento;  // int|null
    $evento->dataHoraRecebimento;         // string|null
    $evento->xml;                         // string|null, já descomprimido
    $evento->parseError;                  // string|null — por que o item não pôde ser lido
}
//
// Quando a SEFIN responde 404 (evento inexistente), a resposta traz um erro
// dedicado: $response->erros[0]->codigo === EventsResponse::EVENT_NOT_FOUND.
// Sinal inequívoco de "não existe" — qualquer outro sucesso: false é
// inconclusivo. Um 2xx que não traga nem a lista `eventos` nem o
// `eventoXmlGZipB64` de topo lança IndeterminateResultException (nunca vira
// sucesso silencioso). Já um evento cujo XML não pôde ser lido mantém
// sucesso: true, com xml: null e o motivo em $evento->parseError.

// Situação do cancelamento por análise fiscal (uma chamada ao ADN, resume os
// eventos 101103/105104/105105 da nota)
$situacao = $client->consultar()->situacaoCancelamento($chave);
// SituacaoCancelamento::SemPedido | EmAnalise | Deferido | Indeferido

// Verificar se DPS foi processada
// true em HTTP 200; false APENAS em HTTP 404 (comprovadamente não existe).
// Qualquer outro status (401, 403, 429, redirect, 5xx…) lança HttpException;
// falha de transporte lança IndeterminateResultException — nesses casos a
// existência é indeterminada e NÃO é seguro re-emitir.
$processada = $client->consultar()->verificarDps($idDps); // true ou false
```

#### Gerar o ID da DPS sem montar o XML

O identificador de 45 posições da DPS (`TSIdDPS`) pode ser calculado fora da
emissão — útil para reconciliar após um timeout, consultando a DPS antes de
qualquer retry:

```php
use OwnerPro\Nfsen\Support\DpsId;

// "DPS" + cLocEmi(7) + tpInsc(1=CPF|2=CNPJ) + inscrição(14, zero-pad)
//       + série(5, zero-pad) + nDPS(15, zero-pad)
$idDps = DpsId::generate(
    cLocEmi: '3550308',
    cnpj: '12345678000195',
    cpf: null,
    serie: '1',
    nDps: '42',
);
// => "DPS3550308212345678000195000010000000000000042"
```

`DpsId` é a fonte única da regra fiscal de formação do ID — o mesmo código usado
internamente na construção do XML da DPS. O retorno é validado contra o padrão
`DPS[0-9]{7}(1[0-9]{14}|2[0-9A-Z]{14})[0-9]{20}` do schema nacional; entrada
inválida lança `InvalidDpsArgument`. `cLocEmi`, `cnpj` e `cpf` são conferidos na
largura exata do schema (7, 14 e 11 posições, sem máscara; só o CNPJ admite
letras, maiúsculas e nas doze primeiras): como entram no ID com largura fixa, um valor de tamanho
errado seria acomodado — cortado ou preenchido com zeros — e produziria um
identificador bem formado apontando para outro município ou outra inscrição.
Informe o **mesmo** CNPJ ou CPF usado na emissão — ambos `null` lança
`InvalidDpsArgument` (inscrição zerada só é válida para prestador estrangeiro
com NIF/cNaoNIF, via `allowEmptyInscricao: true`).

#### Reconciliação após resultado indeterminado na emissão

```php
use OwnerPro\Nfsen\Exceptions\IndeterminateResultException;
use OwnerPro\Nfsen\Responses\NfseResponse;
use OwnerPro\Nfsen\Support\DpsId;

try {
    $response = $client->emitir($payload);
} catch (IndeterminateResultException $e) {
    // O SDK não conseguiu ler o resultado — a nota pode ou não ter sido emitida.
    $idDps = DpsId::generate($cLocEmi, $cnpj, null, $serie, (string) $nDps);

    $lookup = $client->consultar()->dps($idDps);

    if ($lookup->sucesso) {
        // A nota FOI emitida: salvar chave e continuar o fluxo normal.
    } elseif (($lookup->erros[0]->codigo ?? null) === NfseResponse::DPS_NOT_FOUND) {
        // A emissão NÃO aconteceu: seguro re-emitir com o mesmo nDPS.
    }
}
```

#### Reconciliação após resultado indeterminado no cancelamento

Mesma régua da emissão, ancorada na consulta de eventos:

```php
use OwnerPro\Nfsen\Enums\TipoEvento;
use OwnerPro\Nfsen\Exceptions\IndeterminateResultException;
use OwnerPro\Nfsen\Responses\EventsResponse;

try {
    $response = $client->cancelar($chave, $codigoMotivo, $descricao);
} catch (IndeterminateResultException $e) {
    $lookup = $client->consultar()->eventos(
        chave: $chave,
        tipoEvento: TipoEvento::Cancelamento,
        nSequencial: 1,
    );

    if ($lookup->sucesso) {
        // O cancelamento REGISTROU: siga o fluxo normal com $lookup->xml.
    } elseif (($lookup->erros[0]->codigo ?? null) === EventsResponse::EVENT_NOT_FOUND) {
        // O cancelamento NÃO registrou: seguro reenviar.
    } else {
        // Inconclusivo (401/429/5xx com corpo estruturado): aguarde e tente de novo.
    }
}
```

### Distribuição (ADN Contribuinte)

Consulta em lote de documentos fiscais via NSU (Número Sequencial Único) através do ADN (Ambiente de Dados Nacional). Útil para importação em massa de NFS-e.

```php
// Buscar lote de documentos a partir do NSU 0
$response = $client->distribuicao()->documentos(0);

if ($response->sucesso) {
    foreach ($response->lote as $doc) {
        // Um item que o SDK não conseguiu interpretar por completo não interrompe o
        // lote: os campos afetados vêm null e parseError diz o que faltou. O nsu é
        // sempre preservado, então dá para refazer a busca daquele documento.
        if ($doc->parseError !== null) {
            echo "NSU {$doc->nsu} incompleto: {$doc->parseError}\n";

            continue;
        }

        echo "NSU: {$doc->nsu} | Tipo: {$doc->tipoDocumento->value} | Chave: {$doc->chaveAcesso}\n";
        // $doc->arquivoXml contém o XML já descomprimido
    }
}

// Buscar documento unitário pelo NSU
$response = $client->distribuicao()->documento(42);

// Buscar todos os eventos de uma NFS-e
$response = $client->distribuicao()->eventos($chave);

// Consultar outro CNPJ: mesma raiz do certificado, ou outra mediante procuração
$response = $client->distribuicao()->documentos(0, '99999999000100');

// Consultar uma pessoa física, mediante procuração
$response = $client->distribuicao()->documentos(0, cpfConsulta: '12345678909');

// Como o ADN autorizou a consulta
$response->tipoConsulta; // 'InscricaoCertificado', 'CnpjBase', 'Procuracao' ou null
```

Por padrão o `cnpjConsulta` vem do certificado. Com um e-CPF não há CNPJ a
enviar, e o parâmetro — opcional no contrato do ADN — é omitido da URL; informe-o
explicitamente se a consulta precisar dele.

A consulta em nome de terceiros segue o [manual das APIs do ADN][manual-adn], v1.2, de
09/12/2026 (item 1.1.1.a):

| Consulta | Parâmetro | Procuração |
|---|---|---|
| Do próprio titular do certificado | nenhum | Não |
| CNPJ com a mesma raiz do certificado | `cnpjConsulta` | Não |
| CNPJ com outra raiz | `cnpjConsulta` | Sim; sem ela, o ADN rejeita com `E2245` |
| CPF diferente do certificado | `cpfConsulta` | Sim; idem |

Os dois parâmetros juntos são recusados pelo SDK com `InvalidArgumentException`, antes
de qualquer requisição: o ADN os rejeitaria com `E2244`.

`cpfConsulta` e `TipoConsulta` vêm só do manual. O `ADN-Contribuinte-swagger.json`
embutido não os traz, e nada disso foi exercitado contra o ADN. `tipoConsulta` é o valor
como veio, sem enum, e fica `null` quando a resposta não o traz. Ao consultar em nome de
terceiros, confira-o antes de atribuir os documentos à inscrição pedida.

[manual-adn]: storage/schemes/manual-contribuintes-api-adn-snnfse-v1-2-20261209.pdf

O fluxo típico de importação:

1. Comece com NSU `0`
2. Chame `documentos($nsu)` — receba um lote
3. Guarde o maior NSU do lote
4. Repita com o próximo NSU até `statusProcessamento` ser `NenhumDocumentoLocalizado`

### Laravel Facade

```php
use OwnerPro\Nfsen\Facades\Nfsen;

// Emitir
$response = Nfsen::emitir($dps);

// Cancelar
$response = Nfsen::cancelar($chave, $motivo, $descricao);

// Pedir análise fiscal quando o prazo de cancelamento do município já passou
$response = Nfsen::solicitarAnaliseFiscalCancelamento($chave, $motivo, $descricao);

// Consultar
$response = Nfsen::consultar()->nfse($chave);
$danfse   = Nfsen::consultar()->danfse($chave);

// Usar certificado diferente por requisicao
$client = Nfsen::for($pfxContent, $senha, '3550308');
$response = $client->emitir($dps);

// Sobrescrever ambiente (ignorar config)
use OwnerPro\Nfsen\Enums\NfseAmbiente;

$client = Nfsen::for($pfxContent, $senha, '3550308', NfseAmbiente::PRODUCAO);
$response = $client->emitir($dps);
```

## Eventos

O pacote dispara eventos Laravel que podem ser escutados na sua aplicação:

| Evento | Propriedades | Descricao |
|--------|-------------|-----------|
| `NfseEmitted` | `chave` | NFSe emitida com sucesso |
| `NfseCancelled` | `chave` | NFSe cancelada com sucesso |
| `NfseFiscalAnalysisRequested` | `chave` | Pedido de análise fiscal para cancelamento registrado (a NFS-e segue válida até o fisco decidir) |
| `NfseSubstituted` | `chave`, `chaveSubstituta` | NFSe substituída com sucesso |
| `NfseQueried` | `operacao` | Consulta realizada |
| `NfseRequested` | `operacao`, `metadata` | Operação iniciada |
| `NfseRejected` | `operacao`, `codigoErro`, `mensagemErro`, `correcao` | Operação rejeitada pela API (`mensagemErro` e `correcao` ficam `null` quando a API não retorna os campos correspondentes ou no fallback `SEM_CHAVE`) |
| `NfseFailed` | `operacao`, `mensagem`, `throwable` | Falha na operação |

**Substituição:** como `substituir` delega ao `emitir` internamente, a sequência de eventos disparados é:
`NfseRequested('emitir')` → `NfseEmitted` → `NfseSubstituted`

## Objetos de Resposta

Cada operação retorna um DTO tipado e imutável:

### `NfseResponse`

Retornado por `emitir()`, `cancelar()`, `substituir()`, `consultar()->nfse()` e `consultar()->dps()`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `sucesso` | `bool` | Se a operação foi aceita |
| `chave` | `?string` | Chave de acesso da NFSe (50 posições; a inscrição federal pode ter letras) |
| `xml` | `?string` | XML da NFSe processada |
| `idDps` | `?string` | Identificador da DPS |
| `alertas` | `list<ProcessingMessage>` | Alertas não-bloqueantes |
| `erros` | `list<ProcessingMessage>` | Erros de processamento |
| `tipoAmbiente` | `?int` | 1 = Produção, 2 = Homologação |
| `versaoAplicativo` | `?string` | Versão do aplicativo da SEFIN |
| `dataHoraProcessamento` | `?string` | Data/hora do processamento |
| `raw` | `?array` | Corpo JSON decodificado, como a SEFIN o devolveu — ver [Corpo bruto](#corpo-bruto) |

### `DanfseResponse`

Retornado por `consultar()->danfse()`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `sucesso` | `bool` | Se o PDF foi obtido |
| `pdf` | `?string` | Conteúdo binário do PDF |
| `erros` | `list<ProcessingMessage>` | Erros de processamento |

> **A API remota de DANFSe foi sobrestada em 03/08/2026.** A Nota Técnica nº 008
> (`storage/danfse/nt-008-se-cgnfse-danfse-20261215-v1-03-01.pdf`, seção 1), desde a
> v1.02, de 14/07/2026, suspendeu `https://adn.nfse.gov.br/danfse` e transferiu a geração do documento para
> o emissor. Toda falha de `consultar()->danfse()` passa a trazer, além do erro
> original, uma mensagem com o código `DanfseResponse::API_SOBRESTADA`.
>
> Gere o documento localmente a partir do XML da NFS-e:
>
> ```php
> $pdf = $client->danfse()->toPdf($response->xml);
> ```

### `EventsResponse`

Retornado por `consultar()->eventos()`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `sucesso` | `bool` | Se a consulta teve sucesso |
| `xml` | `?string` | XML do primeiro evento de `eventos`, já descomprimido |
| `erros` | `list<ProcessingMessage>` | Erros de processamento |
| `tipoAmbiente` | `?int` | 1 = Produção, 2 = Homologação |
| `versaoAplicativo` | `?string` | Versão do aplicativo da SEFIN |
| `dataHoraProcessamento` | `?string` | Data/hora do processamento |
| `raw` | `?array` | Corpo JSON decodificado, como a SEFIN o devolveu — ver [Corpo bruto](#corpo-bruto) |
| `eventos` | `list<EventoConsultado>` | Os eventos devolvidos para o par `(tipoEvento, nSequencial)` |

Constante `EventsResponse::EVENT_NOT_FOUND`: presente em `erros[0]->codigo`
quando a SEFIN responde 404 — o evento comprovadamente não existe (distinto de
erro transitório, que permanece `sucesso: false` sem esse código).

### `EventoConsultado`

Um item de `EventsResponse::$eventos`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `chaveAcesso` | `?string` | Chave de acesso da NFS-e a que o evento se vincula |
| `tipoEvento` | `?TipoEvento` | `null` quando o código não consta no enum |
| `numeroPedidoRegistroEvento` | `?int` | Sequencial do pedido de registro |
| `dataHoraRecebimento` | `?string` | Quando a SEFIN recebeu o evento |
| `xml` | `?string` | XML do evento, já descomprimido |
| `parseError` | `?string` | Por que o evento não pôde ser interpretado por completo; `null` quando íntegro |

Um item que não pôde ser lido por completo não interrompe a resposta: os campos
afetados vêm `null` e `parseError` diz o que faltou.

### `DistribuicaoResponse`

Retornado por `distribuicao()->documentos()`, `distribuicao()->documento()` e `distribuicao()->eventos()`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `sucesso` | `bool` | `true` quando `statusProcessamento` é `DocumentosLocalizados` |
| `statusProcessamento` | `StatusDistribuicao` | Status: `Rejeicao`, `NenhumDocumentoLocalizado`, `DocumentosLocalizados` |
| `lote` | `list<DocumentoFiscal>` | Documentos fiscais retornados |
| `alertas` | `list<ProcessingMessage>` | Alertas não-bloqueantes |
| `erros` | `list<ProcessingMessage>` | Erros de processamento |
| `tipoAmbiente` | `?int` | 1 = Produção, 2 = Homologação |
| `versaoAplicativo` | `?string` | Versão do aplicativo |
| `dataHoraProcessamento` | `?string` | Data/hora do processamento |
| `raw` | `?array` | Corpo JSON decodificado, como o ADN o devolveu — ver [Corpo bruto](#corpo-bruto) |
| `tipoConsulta` | `?string` | Como o ADN autorizou a consulta (`TipoConsulta`), no valor em que veio; `null` quando a resposta não traz |

### `DocumentoFiscal`

Cada item do lote na `DistribuicaoResponse`.

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `nsu` | `?int` | Número Sequencial Único |
| `chaveAcesso` | `?string` | Chave de acesso da NFS-e |
| `tipoDocumento` | `?TipoDocumentoFiscal` | Tipo: `Nfse`, `Dps`, `Evento`, `Cnc`, `PedidoRegistroEvento`, `Nenhum`. `null` quando ausente ou desconhecido — veja `parseError` |
| `tipoEvento` | `?TipoEventoDistribuicao` | Tipo do evento (quando `tipoDocumento` é `Evento`). `null` quando ausente ou desconhecido |
| `arquivoXml` | `?string` | XML do documento (já descomprimido). `null` quando ausente ou indecodificável |
| `dataHoraGeracao` | `?string` | Data/hora de geração |
| `parseError` | `?string` | Por que o documento não pôde ser interpretado por completo; `null` quando íntegro. Nenhum campo de `DistribuicaoNSU` é obrigatório no contrato do ADN, e o governo pode emitir tipos que esta versão do SDK ainda não conhece — campo ausente ou com valor desconhecido entra no lote com aquele campo em `null` e o motivo aqui, em vez de derrubar o lote inteiro. O mesmo vale, por precaução, para valor fora do tipo que o swagger declara |

### `ProcessingMessage`

Representa uma mensagem de erro ou alerta da API:

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `mensagem` | `?string` | Mensagem principal |
| `codigo` | `?string` | Código do erro/alerta |
| `descricao` | `?string` | Descrição detalhada |
| `complemento` | `?string` | Informação complementar |
| `parametros` | `list<string>` | Parâmetros adicionais da mensagem |

### Corpo bruto

`NfseResponse`, `EventsResponse` e `DistribuicaoResponse` carregam em `raw` o corpo JSON
decodificado, exatamente como a API o devolveu — em sucesso e em rejeição. É o que
sobrevive quando a normalização não alcança a resposta: envelope renomeado, campo novo,
mensagem em forma que o SDK ainda não conhece.

```php
$response = $client->cancelar($chave, $motivo, $descricao);

if (! $response->sucesso && $response->erros === []) {
    logger()->warning('NFSe: rejeição fora do contrato', ['raw' => $response->raw]);
}
```

O conteúdo vem da API sem filtro nenhum: decida o que registrar antes de mandar para o
log. `raw` é `[]` quando o corpo não trouxe JSON legível (5xx de gateway, 204) e `null`
apenas em respostas construídas à mão. `DanfseResponse` não tem o campo — o corpo dela é
o PDF binário, que já está em `pdf`.

A SEFIN envia o envelope de erro em três formas — `erros: [...]`, `erro: {...}` e
`erro: [...]` (lista, confirmada em produção com `SefinNacional_1.6.0`) —, e o SDK
normaliza as três nesta lista. Se a mensagem vier sem nenhuma chave conhecida, `codigo`
recebe a constante `ProcessingMessage::FORMATO_DESCONHECIDO` e `complemento` carrega o
item original em JSON, para que um formato novo da API não chegue vazio ao consumidor.

## Exceções

| Exceção | Pai | Quando |
|---------|-----|--------|
| `NfseException` | `RuntimeException` | Erros gerais (falha de compressão, schema XSD ausente, etc.) |
| `XsdValidationException` | `NfseException` | **Reprovado pelo XSD**: a DPS ou o pedido de evento foi montado e recusado pelo schema localmente, antes de assinar e de qualquer requisição. Nada foi enviado; repetir a chamada com os mesmos dados falha igual. `violations` diz qual campo corrigir (veja abaixo) |
| `CommunicationException` | `NfseException` | Base abstrata das falhas de comunicação (nenhuma resposta completa e legível). Capture-a para tratar tudo como indeterminado; capture as subclasses para distinguir |
| `IndeterminateResultException` | `CommunicationException` | **Resultado indeterminado**: a requisição pode ou não ter sido processada pela SEFIN. Reconcilie antes de retry (veja abaixo). `phase` indica a fase da falha quando detectável (`connect`, `dns`, `read`, `tls`, `transfer`, `body`); é `null` quando a resposta chegou inteira e o que falta é evidência de processamento, como num 5xx sem rejeição da SEFIN |
| `RequestNotDeliveredException` | `CommunicationException` | **Não entregue**: a falha ocorreu comprovadamente antes de qualquer byte HTTP ser enviado (`phase`: `dns`, `connect` ou `tls`). A operação não foi processada — retry direto é seguro, sem reconciliação |
| `HttpException` | `NfseException` | Resposta HTTP de erro recebida sem corpo estruturado (redirect, 4xx vazio, 5xx em consulta; status inesperado em `verificarDps()`/`dps()`). Acesse `getResponseBody()` para detalhes. **Num 5xx a operações que alteram estado** (`emitir`, `cancelar`, `substituir`) o SDK lança `IndeterminateResultException`, não esta |
| `CertificateExpiredException` | `NfseException` | Certificado PFX/P12 expirado (`validTo` no passado) |
| `CertificateNotYetValidException` | `NfseException` | Certificado PFX/P12 com início de vigência no futuro (`validFrom` à frente do relógio) — renovação antecipada ou host com clock skew |
| `InvalidDpsArgument` | `InvalidArgumentException` | Campos mutuamente exclusivos ou obrigatórios violados na DPS; ID de DPS fora do padrão `TSIdDPS` |

```php
use OwnerPro\Nfsen\Exceptions\CertificateExpiredException;
use OwnerPro\Nfsen\Exceptions\HttpException;
use OwnerPro\Nfsen\Exceptions\IndeterminateResultException;
use OwnerPro\Nfsen\Exceptions\InvalidDpsArgument;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Exceptions\RequestNotDeliveredException;
use OwnerPro\Nfsen\Exceptions\XsdValidationException;

try {
    $response = $client->emitir($dps);
} catch (CertificateExpiredException $e) {
    // Certificado expirado -- renovar
} catch (InvalidDpsArgument $e) {
    // Dados da DPS inválidos -- corrigir payload
} catch (XsdValidationException $e) {
    // Reprovado pelo XSD, nada foi enviado -- corrigir os campos de $e->violations
} catch (RequestNotDeliveredException $e) {
    // Nada chegou à SEFIN -- retry direto seguro.
} catch (IndeterminateResultException $e) {
    // Resultado INDETERMINADO -- a nota pode ou não ter sido emitida.
    // NUNCA re-emita sem antes reconciliar com consultar()->dps($idDps).
} catch (HttpException $e) {
    // Resposta HTTP recebida com erro -- $e->getCode() para status, $e->getResponseBody() para corpo
} catch (NfseException $e) {
    // Outros erros (compressão, etc.)
}
```

**Contrato de indeterminação:** capturar `IndeterminateResultException`
significa que a SEFIN pode ou não ter recebido e processado a requisição. Ela
cobre cinco situações:

1. **Falha antes de qualquer resposta** (timeout, DNS, conexão recusada, TLS)
   — a requisição pode nem ter chegado ao servidor;
2. **Falha no meio da transferência** (conexão resetada, corpo truncado) — o
   servidor processou, mas o resultado não pôde ser lido;
3. **Resposta 2xx com corpo ilegível** (JSON inválido ou vazio) — o servidor
   confirmou o processamento, mas o resultado não pôde ser interpretado;
4. **Resposta com JSON válido porém sem o campo obrigatório da operação** —
   um 2xx de `consultar()->nfse()` sem `nfseXmlGZipB64`, de
   `consultar()->eventos()` sem `eventos` nem `eventoXmlGZipB64`, ou de
   `consultar()->dps()` sem `chaveAcesso`, ou a resposta ao POST do evento em
   `cancelar()` sem rejeição estruturada nem o recibo `eventoXmlGZipB64`,
   qualquer que seja o status — shape que não ocorre em operação normal;
   ausência comprovada é sinalizada por HTTP 404, nunca por corpo vazio;
5. **Resposta 5xx a uma operação que altera estado** (`emitir`,
   `cancelar`, `substituir`) **sem rejeição estruturada
   da SEFIN no corpo** — o erro pode ter vindo de um proxy antes da SEFIN, ou da
   própria SEFIN depois de gravar a nota, e nada no corpo distingue os dois. Um
   5xx que **traz** `erros`/`erro` preenchido é rejeição definitiva: prova que a
   requisição chegou e foi processada. Em consultas, 5xx continua lançando
   `HttpException` — não há estado a reconciliar.

> **204 não entra nesta lista.** "No Content" define corpo vazio, então a ausência
> de JSON ali é a resposta correta e não estado indeterminado — `distribuicao()`
> devolve `sucesso: false` com o código `EMPTY_RESPONSE`.

**A exceção carrega a resposta que a motivou**, para que o diagnóstico saia do log
em vez de exigir reproduzir a chamada:

| Propriedade | Tipo | Descricao |
|-------------|------|-----------|
| `phase` | `?string` | Fase da falha de transporte (`dns`, `connect`, `tls`, `transfer`, `read`, `body`), quando detectável |
| `statusCode` | `?int` | Status HTTP, quando a resposta chegou |
| `body` | `?string` | Corpo cru, truncado em 8 KiB |
| `raw` | `?array` | Corpo JSON decodificado, sem truncar |

Preenche-se o que o ponto da falha tinha em mãos: `body`/`statusCode` ficam `null`
nas rotas em que o SDK só recebe o JSON já decodificado, e `raw` fica `null` quando
não houve JSON legível (é justamente a causa) ou quando a falha antecedeu a
resposta. O mesmo objeto chega ao listener em `NfseFailed::$throwable`.

Nos cinco casos a ação é a mesma: **nunca faça retry cego de emissão** (a NFS-e
pode já existir e um retry causaria dupla emissão). Calcule o ID com
`DpsId::generate()` e consulte `consultar()->dps($id)`: se encontrou, a nota
foi emitida; se retornar `NfseResponse::DPS_NOT_FOUND`, é seguro re-emitir com
o mesmo nDPS. Qualquer outra exceção ou resposta do SDK é uma resposta
definitiva do servidor.

**Distinguindo "não entregue" de "indeterminado"**: falhas de DNS, conexão TCP e
handshake TLS acontecem **antes** de qualquer byte HTTP ser enviado — a
requisição comprovadamente não chegou à SEFIN e o retry direto é seguro, sem
reconciliação. Esses casos lançam `RequestNotDeliveredException` em vez de
`IndeterminateResultException`:

```php
try {
    $response = $client->emitir($payload);
} catch (RequestNotDeliveredException $e) {
    // Nada chegou à SEFIN ($e->phase: dns|connect|tls) — repetir o envio direto.
} catch (IndeterminateResultException $e) {
    // Pode ter sido processada — reconciliar antes de qualquer retry.
}
```

A classificação usa apenas o errno do cURL (evidência inequívoca: 6, 7, 35,
58, 60); qualquer ambiguidade — incluindo **todo** timeout (cURL 28, cuja fase
não é provável em conexões keep-alive reutilizadas) — permanece indeterminada.
Vale para todas as operações do SDK (emissão, cancelamento, consultas,
distribuição), não apenas `emitir()`. O default é `false` para não alterar
catches existentes de `IndeterminateResultException`;
`catch (CommunicationException)` cobre os dois tipos e equivale a tratar tudo
como indeterminado (sempre seguro).

> Nota: com a flag ativa, um timeout de connect (cURL 28) reporta
> `phase: 'read'` na `IndeterminateResultException` — a fase de um timeout não
> é provável por errno, então ele nunca vira "não entregue". Com a flag
> desativada, a fase legada vinda do texto da mensagem (`'connect'`) é mantida.
> Não use `phase` para decidir retry; ela é apenas diagnóstico.

**Reprovação pelo XSD:** `XsdValidationException` significa que o documento — a
DPS ou o pedido de evento — foi montado e recusado pelo schema localmente, antes
de assinar e antes de qualquer requisição. Nada foi enviado, e a mesma chamada
com os mesmos dados falha igual: o caminho é corrigir o dado, não tentar de novo.
`getMessage()` continua sendo `XML inválido: …` com o texto do libxml, bom para
log; para dizer ao operador qual campo corrigir, leia `violations`, uma lista de
`XsdViolation`:

| Propriedade | Tipo | Descrição |
|-------------|------|-----------|
| `element` | `string` | Nome local do elemento, sem namespace (`cTribNac`) |
| `attribute` | `?string` | Nome do atributo de `element`, quando o recusado é o atributo (`Id`) |
| `path` | `string` | Caminho do elemento desde a raiz (`DPS/infDPS/serv/cServ/cTribNac`). É o que separa o `xCpl` do tomador (`DPS/infDPS/toma/end/xCpl`) do `xCpl` do intermediário (`DPS/infDPS/interm/end/xCpl`). Irmãos de mesmo nome levam a posição (`…/documentos/docDedRed[2]/chNFSe`) e o atributo vem ao fim (`DPS/infDPS/@Id`) |
| `kind` | `XsdViolationKind` | `Pattern`, `Length`, `MinLength`, `MaxLength`, `Enumeration`, `MissingElement`, `UnexpectedElement` ou `Other` |
| `constraint` | `?string` | A restrição violada: a expressão em `Pattern` (`[0-9]{6}`); o tamanho em `Length`, `MinLength` e `MaxLength` (`300`); os valores aceitos em `Enumeration` (`'1', '2'`); os elementos esperados em `MissingElement` e `UnexpectedElement` (`CNPJ, CPF`). `null` em `Other` e quando o libxml não a informa |
| `value` | `?string` | O valor recusado (`1712`) nas violações de valor; `null` em `MissingElement`, `UnexpectedElement` e `Other` |
| `message` | `string` | Mensagem crua do libxml, para log |

```php
try {
    $response = $client->emitir($dps);
} catch (XsdValidationException $e) {
    foreach ($e->violations as $violation) {
        // $violation->path        'DPS/infDPS/serv/cServ/cTribNac'
        // $violation->kind        XsdViolationKind::Pattern
        // $violation->constraint  '[0-9]{6}'
        // $violation->value       '1712'
    }
}
```

Em `MissingElement`, `element` e `path` são do elemento **pai**, a quem falta o
filho listado em `constraint`. Em `UnexpectedElement` são do elemento fora de
lugar — em geral porque falta o que deveria vir antes dele, que é o que
`constraint` lista.

O `path` segue o leiaute em uso: no `v1.02` alguns grupos mudam de lugar (`CST` e
`cClassTrib`, por exemplo, saem de `gIBSCBS`). As violações vêm na ordem do
libxml. Fica fora de `violations` — e segue na mensagem — a recusa que o SDK não
consegue situar, o que só acontece num documento com mais de 65 534 linhas.

## Renderização local do DANFSE

O SDK gera o DANFSE (PDF ou HTML) localmente a partir do XML da NFS-e autorizada.

> **Este é o único caminho desde 03/08/2026.** A [Nota Técnica nº 008][nt008], desde a v1.02, de
> 14/07/2026, sobrestou a API de geração do DANFSe (`https://adn.nfse.gov.br/danfse`)
> e transferiu a geração para o emissor. `consultar()->danfse()`, que chama aquele
> endpoint, passa a devolver falha com o código `DanfseResponse::API_SOBRESTADA`.

[nt008]: storage/danfse/nt-008-se-cgnfse-danfse-20261215-v1-03-01.pdf

### Uso básico

```php
use OwnerPro\Nfsen\NfsenClient;

$client = NfsenClient::for($pfx, $senha, $prefeitura);
$response = $client->emitir($dps);

$pdf = $client->danfse()->toPdf($response->xml);
file_put_contents('danfse.pdf', $pdf->pdf);
```

### Sem customização

`danfse()` não recebe argumentos, e é de propósito. O layout inteiro vem da
[NT 008][nt008] e o conteúdo, do XML da NFS-e — o item 2.1 é explícito: "não poderão
ser impressas informações que não constem do arquivo da NFS-e".

Isso vale também para as duas imagens que um DANFSe pode sugerir. A NT reserva um único
quadro para logomarca, no canto esquerdo do cabeçalho, e o item 2.4.3 diz de quem ele é:
da **NFS-e**, com o arquivo oficial indicado em gov.br. Ele vem embarcado no pacote
(`storage/danfse/logo-nfse.png`) e é sempre impresso. Não há quadro reservado à marca do
emitente nem à identificação da prefeitura em lugar nenhum do documento.

### NFS-e cancelada ou substituída

Os itens 2.5.1 e 2.5.2 da [NT 008][nt008] exigem marca d'água diagonal — "CANCELADA"
ou "SUBSTITUÍDA" — no DANFSe da nota que saiu de vigência. Passe-a como segundo
argumento:

```php
use OwnerPro\Nfsen\Enums\MarcaDagua;

$pdf = $client->danfse()->toPdf($xmlDaNotaCancelada, MarcaDagua::Cancelada);
$pdf = $client->danfse()->toPdf($xmlDaNotaSubstituida, MarcaDagua::Substituida);
```

A marca **não sai do XML**, e por isso não é inferida: `infNFSe/cStat` só descreve como
a nota foi gerada (Gerada, Decisão Judicial, Avulsa, MEI), enquanto cancelamento e
substituição chegam depois, como evento separado. Quem consultou os eventos é quem
sabe — omitir o argumento imprime o DANFSe sem marca, como nota vigente.

### Debug: obter o HTML intermediário

```php
$html = $client->danfse()->toHtml($response->xml);
file_put_contents('danfse.html', $html);
```

Diferente de `toPdf()`, que devolve `DanfseResponse` com `sucesso: false` em caso de
falha, `toHtml()` retorna `string` e portanto **propaga** a exceção: `XmlParseException`
quando o XML está malformado ou não traz algum grupo obrigatório da NFS-e.

### NFS-e no leiaute 1.02 (NT 009)

O DANFSe lê a NFS-e nos dois leiautes, sem configuração: procura `finNFSe`, `indDest`,
`dest`, `CST` e `cClassTrib` na posição da NT 009 e, se ausentes, na anterior.

A NT 008 v1.03.01 nomeia as tags do leiaute 1.02. Para a NFS-e do leiaute 1.01, o SDK
lê as tags que a v1.02 da nota nomeava e imprime o mesmo modelo:

- **Total de ajustes (deduções/reduções):** `vAjusteBCISSQN + vCalcAjusteBCISSQN` no
  leiaute 1.02; `vDR` ou `vCalcDR + vCalcReeRepRes` no 1.01.
- **Ajustes da base de cálculo (IBS/CBS):** `vCalcAjusteBCIBSCBS` e
  `vAjusteBCIBSCBSComExt` no leiaute 1.02; `vCalcReeRepRes` no 1.01.

Uma lacuna na leitura do leiaute novo: de uma NFS-e com o grupo `imovel` da NT 009, que
passou a guardar os dados em `gUnidImob`, saem com traço `Insc. Imob.` e as linhas
`Inf. Imóvel`.

### Conformidade com a NT 008 (DANFSe v2.1)

O layout segue a [Nota Técnica nº 008][nt008], na versão 1.03.01, de 15/12/2026, que
define o **DANFSe v2.1** (seção 2, "DANFSe padrão"). A seção 2.4.5 dela tabula 101
campos, cada um com o caminho no XML de onde sai, e 94 são lidos. A tabela está
versionada em `tests/fixtures/nt008/campos-2.4.5.json`, extraída por
`tools/extract-nt008.py`, e um teste confere a cada execução que cada caminho dela ainda
existe no XSD e que o builder continua lendo todos.

Os sete campos que faltam são os do **Simples Nacional**: `regApIBSCBSSN`, `cAtvSN` e o
bloco "Simples Nacional" (`vReceitaBrutaSN`, `pIBSSN`, `vIBSSN`, `pCBSSN`, `vCBSSN`). A
nota manda imprimi-los, mas nenhum pacote de XSD publicado traz essas tags, então
nenhuma NFS-e as carrega. Enquanto isso:

- "Reg. Apur. Tributária pelo SN para IBS/CBS" sai com o traço que a nota 14 manda pôr em
  campo sem informação;
- a linha "Código da Atividade do Simples Nacional" e o bloco "Simples Nacional" não são
  impressos, como a nota 6 e o Anexo I permitem para linha sem dado.

O mesmo teste que confere a tabela contra o XSD falha no dia em que um pacote trouxer
uma dessas tags, e é ele que cobra a leitura.

O **DANFSe Especial** (seção 3 da nota), dos novos fatos geradores dos subitens 99.02 a
99.05, não é gerado: uma NFS-e desses subitens sai no modelo padrão.

Blocos do documento, na ordem do Anexo I:

| Bloco | Origem no XML |
|-------|---------------|
| Dados da NFS-e | `infNFSe/` + `infDPS/` |
| Prestador / Fornecedor | `infDPS/prest/`, com `infNFSe/emit/` de reserva |
| Tomador / Adquirente | `infDPS/toma/` |
| Destinatário da Operação | `infDPS/IBSCBS/dest/` |
| Intermediário da Operação | `infDPS/interm/` |
| Serviço Prestado | `infDPS/serv/` |
| Tributação Municipal (ISSQN) | `infDPS/valores/trib/tribMun/` + `infNFSe/valores/` |
| Tributação Federal | `infDPS/valores/trib/tribFed/` |
| Tributação IBS / CBS | `infDPS/IBSCBS/` + `infNFSe/IBSCBS/` |
| Valor Total da NFS-e | `infNFSe/valores/` + `infNFSe/IBSCBS/totCIBS/` |
| Informações Complementares | dez campos espalhados pelo leiaute (ver abaixo) |

Comportamentos que valem conhecer:

- **Prestador sai de `prest`, não de `emit`.** É o que a NT determina. Como `xNome`,
  `end`, `fone`, `email` e `IM` são opcionais em `TCInfoPrestador` e obrigatórios em
  `TCEmitente`, cada campo cai em `emit` quando a DPS o omite — comum, já que o
  cadastro completo costuma vir do fisco.
- **Destinatário tem três estados.** Bloco completo; "O DESTINATÁRIO É O PRÓPRIO
  TOMADOR/ADQUIRENTE DA OPERAÇÃO" quando `indDest = 0`; ou "NÃO IDENTIFICADO" quando
  não há dados. NFS-e anterior à reforma não traz `IBSCBS` e cai no terceiro.
- **Duas linhas do bloco ISSQN somem quando vazias** (imunidade/suspensão e
  benefício/ajustes), como a nota 6 do item 2.4.5 permite. Um único campo preenchido
  traz a linha inteira de volta.
- **"Informações Complementares" não é o `xInfComp`.** O item 2.4.5 manda unir os campos
  abaixo, cada um com seu rótulo, na ordem da tabela e separados por ` | `:

  | Rótulo | Tag |
  |--------|-----|
  | `Inf. Cont.:` | `serv/infoCompl/xInfComp` |
  | `NFS-e Subst.:` | `subst/chSubstda` (nota 8) |
  | `Doc. Ref.:` | `serv/infoCompl/docRef` |
  | `Inf. Obra - Cód. Obra:` | `serv/obra/cObra` (nota 9) |
  | `Inf. Obra - CIB:` | `serv/obra/cCIB` (nota 9) |
  | `Inf. Obra - CEP:` | `serv/obra/end/CEP` (nota 9) |
  | `Inf. Obra - CEP Ext.:` | `serv/obra/end/endExt/cEndPost` (nota 9) |
  | `Inf. Imóvel - CIB:` | `IBSCBS/imovel/cCIB` (nota 10) |
  | `Inf. Imóvel - CEP:` | `IBSCBS/imovel/end/CEP` (nota 10) |
  | `Insc. Imob.:` | `serv/obra/inscImobFisc` ou `IBSCBS/imovel/inscImobFisc` (notas 9 e 10) |
  | `Cod. Evt.:` | `serv/atvEvento/idAtvEvt` (nota 11) |
  | `Doc. Tec.:` | `serv/infoCompl/idDocTec` |
  | `Núm. Ped.:` | `serv/infoCompl/xPed` |
  | `Item Ped.:` | `serv/infoCompl/gItemPed/xItemPed` (até 99, em lista) |
  | `Inf. A. T. Mun.:` | `infNFSe/xOutInf` |

  Campo ausente some junto com o rótulo — `Inf. Obra - Cód. Obra: -` numa nota que não é
  de obra gastaria a linha e sugeriria um dado que não existe. Quando o conjunto passa
  de 1997 caracteres, **só o `Inf. Cont.` é abreviado**, com reticências: a nota manda
  exibir os demais por inteiro.
- **"Total das Retenções (ISSQN / Federais)" é um campo só**, como o item 2.1.12 o
  define: `vTotalRet`, que o fisco já soma. Quando a NFS-e o omite (é `minOccurs=0`), o
  SDK refaz a conta que o XSD documenta — Σ(vRetCP + vRetIRRF + vRetCSLL + ISSQN
  retido). O ISSQN retido aparece no bloco municipal e o PIS/COFINS de apuração
  própria, no federal; nenhum dos dois é campo do bloco de totais.
- **PIS/COFINS retidos saem em "Contribuições Sociais - Retidas".** A v1.02 da NT 008,
  de 14/07/2026, mudou o item 2.4.5: com `tpRetPisCofins` = 1, o campo soma `vRetCSLL` +
  `vPis` + `vCofins`, e "PIS" e "COFINS - Débito Apuração Própria" saem `R$ 0,00`. Nos
  demais tipos, cada campo imprime o seu valor. É a única regra da v1.02 que muda o que
  é impresso.
- **Totais aproximados de tributos não têm bloco próprio.** A nota 12 os põe dentro de
  "Informações Complementares", numa linha fixa e obrigatória. Ela vive em
  `DanfseTotaisTributos::linhaNt008()` e é impressa fora da área que trunca, porque a
  nota manda que o corte do texto livre seja "sem prejuízo" dela. Os valores saem de
  `pTotTrib` (percentual) ou, na falta dele, de `vTotTrib` (monetário). Quando a NFS-e
  traz `pTotTribSN`, a linha passa a ser a outra forma que a nota admite:
  `Alíquota no Simples Nacional: 6,00%`.
- **"Valor Líquido da NFS-e + IBS/CBS" repete o valor líquido quando a DPS não traz o
  grupo `IBSCBS`**, como o item 2.4.5 manda. Com o grupo, é o `vTotNF`.
- **"Ajustes da Base de Cálculo" sai sem sinal.** A soma pode ficar negativa por causa de
  `vAjusteBCIBSCBSComExt`, e a nota manda imprimi-la "sem a respectiva indicação do sinal
  algébrico". `vCalcAjusteBCLocImoveis` não entra: a nota só o soma no DANFSe Especial.
- **Descrição do código de tributação é um campo só**: municipal quando existe,
  nacional como alternativa — nunca as duas.
- **O canto direito do cabeçalho traz três campos**, como manda o item 2.4.3: município
  do emitente (`xLocEmi` + UF, 8pt), ambiente gerador e tipo de ambiente (6pt). A
  linha do município some quando o item do código de tributação nacional é 99 — a
  própria NT manda não exibi-la ali.
- **A fonte do conteúdo é a única divergência conhecida.** O item 2.4 pede Arial nos
  rótulos e Microsoft Sans Serif nos conteúdos. A segunda é da Microsoft e não pode ser
  redistribuída, então o SDK a declara e o Dompdf a usa se você a registrar no seu font
  dir; sem isso, cai no Helvetica. O DejaVu Sans que vem com o Dompdf seria o fallback
  óbvio, mas é largo o bastante para levar o pior caso da norma à segunda página —
  trocaria esta divergência pela do item 2.2, que é pior.
- **Marca d'água de cancelamento/substituição vem de fora.** O XML não a carrega; ver
  [NFS-e cancelada ou substituída](#nfs-e-cancelada-ou-substituída).
- **Códigos viram descrições.** `cStat`, `finNFSe`, `tpEmit`, `ambGer`, `tpImunidade`,
  `tpSusp`, `tpBM` e `tpRetPisCofins` são impressos pelo texto do leiaute. Código sem
  correspondência sai como `-`: rótulo inventado em documento fiscal é pior que campo
  vazio.

#### Objetos do DANFSE

`toPdf()` e `toHtml()` montam um `NfseData` a partir do XML. Ele é público — útil para
quem quer os dados já normalizados (códigos traduzidos, valores formatados) sem gerar
o PDF:

```php
use OwnerPro\Nfsen\Adapters\DanfseDataBuilder;

$data = (new DanfseDataBuilder)->build($response->xml);

echo $data->situacao;                    // "NFS-e Gerada"
echo $data->emitidaPor;                  // "Prestador"
echo $data->emitente->nome;              // prestador, de infDPS/prest
echo $data->tribIbsCbs->valorTotalIbs;   // "R$ 108,00"
```

| Propriedade de `NfseData` | Tipo | Descrição |
|---------------------------|------|-----------|
| `chaveAcesso`, `numeroNfse`, `competencia` | `string` | Identificação da NFS-e |
| `emissaoNfse`, `numeroDps`, `serieDps`, `emissaoDps` | `string` | Datas e identificação da DPS |
| `ambiente` | `NfseAmbiente` | Produção ou homologação |
| `situacao` | `string` | Descrição de `cStat` |
| `finalidade` | `string` | Descrição de `finNFSe` |
| `emitidaPor` | `string` | Descrição de `tpEmit` |
| `ambienteGerador` | `string` | Descrição de `ambGer` |
| `municipioEmitente` | `string` | `xLocEmi / UF`; vazio quando a NT manda não exibir |
| `emitente` | `DanfseParticipante` | Prestador |
| `tomador`, `intermediario`, `destinatario` | `?DanfseParticipante` | `null` quando ausentes; o bloco vira a frase de "não identificado" da NT |
| `destinatarioEhTomador` | `bool` | `indDest = 0` |
| `servico` | `DanfseServico` | Códigos e descrições do serviço |
| `tribMun`, `tribFed`, `tribIbsCbs` | DTOs de tributação | ISSQN, federal e IBS/CBS |
| `totais`, `totaisTributos` | `DanfseTotais`, `DanfseTotaisTributos` | Valores e percentuais |
| `informacoesComplementares` | `string` | União dos dez campos, com reticências acima de 1997 caracteres |
| `marcaDagua` | `?MarcaDagua` | "CANCELADA"/"SUBSTITUÍDA"; `null` na nota vigente |

Em `DanfseParticipante`, `municipio`, `codigoIbge` e `cep` cobrem os dois ramos de
endereço do leiaute: `end/endNac` (município da tabela do IBGE e CEP) e `end/endExt`
(cidade, província e código postal do exterior, este último sem máscara, por ser
alfanumérico). No exterior não há código do IBGE e `codigoIbge` sai `-`;
`codigoIbgeCep()` monta o campo único "CÓDIGO IBGE / CEP" do item 2.4.5, com um lado só
quando o participante está fora do país.

Nome e endereço saem com reticências acima de 77 caracteres, como as descrições de
opção do Simples Nacional (37), do regime de apuração pelo SN (77) e do benefício
municipal (37) — os limites da tabela do item 2.4.5.

Enums com `label()`, que devolvem a descrição do leiaute — todos conferidos contra a
`<xs:documentation>` do XSD por teste:

`SituacaoNfse`, `AmbienteGerador`, `TipoBeneficioMunicipal`, `NfseAmbiente`,
`FinNFSe`, `TpEmit`, `TpImunidade`, `TpSusp`, `TpRetPisCofins`, `TpRetISSQN`,
`TribISSQN`, `RegEspTrib`, `OpSimpNac`, `RegApTribSN`, `CNaoNIF`.

```php
use OwnerPro\Nfsen\Enums\SituacaoNfse;

SituacaoNfse::from('102')->label();   // "NFS-e de Decisão Judicial"
SituacaoNfse::labelOf('999');         // "-" — código fora do leiaute
```

#### Página única

O item 2.2 da NT exige que o DANFSe caiba em **uma página**, e ele cabe com os limites
da própria NT — 1297 caracteres de descrição do serviço e 1997 de informações
complementares, ambos com reticências acima disso. Não há corte extra do SDK.

O que sustenta isso são as medidas da norma, não folga improvisada: margens de 0,176 cm
(item 2.2.2 admite de 0,15 a 0,20), rótulos de 6pt e conteúdo de 7pt (item 2.4). Os dois
quadros de texto livre crescem à vontade, como o item 2.3.1 prevê ao mandar "aumentar a
altura do quadro 'Descrição do Serviço' e/ou 'Informações Complementares'".

No pior caso da norma — todos os blocos preenchidos e os dois campos livres no teto, em
caixa alta — sobram cerca de 6pt na página. É pouco, e por isso
`tests/Unit/Danfse/DanfseSinglePageTest.php` renderiza o PDF e conta as páginas a cada
execução, incluindo a verificação de que a linha fixa de totais aproximados continua
impressa.

### Geração automática do DANFSE

**Desligada por padrão.** Ligada, anexa o PDF ao `NfseResponse` em `emitir()`,
`substituir()` e `consultar()->nfse()` — cerca de 300 ms e
15 KB por nota, gastos mesmo que ninguém abra o documento. Sem ela, gere sob demanda
com `$client->danfse()->toPdf($resp->xml)`.

```env
NFSE_AUTO_DANFSE=true
```

A flag é lida com cast para bool. Se a config vier de outra fonte que não `env()` — banco,
YAML, painel —, converta antes: `'false'`, `'off'` e `'no'` são strings verdadeiras em PHP
e ligariam o auto-render.

```php
$resp = NfsenClient::for($pfx, $senha, $ibge)->emitir($dps);
echo $resp->pdf;                 // string com o PDF (ou null se render falhou)
print_r($resp->pdfErrors);       // list<ProcessingMessage> quando render falha
```

**Ligar pontualmente** (mesmo com `NFSE_AUTO_DANFSE=false`):

```php
$client = NfsenClient::for($pfx, $senha, $ibge, danfse: true);
```

**Desligar pontualmente** (mesmo com `NFSE_AUTO_DANFSE=true`):

```php
$client = NfsenClient::for($pfx, $senha, $ibge, danfse: false);
```

A facade `Nfsen::for()` aceita o mesmo parâmetro: `Nfsen::for($pfx, $senha, $ibge, danfse: true)`.

**Quando o PDF falha** (`$resp->sucesso === true` mas `$resp->pdf === null`): a NFS-e
foi emitida com sucesso. Regenere sob demanda com `$client->danfse()->toPdf($resp->xml)`
e inspecione `$resp->pdfErrors`.

### Atribuição

A renderização do DANFSE foi portada da biblioteca [`andrevabo/danfse-nacional`](https://github.com/andrevabo/danfse-nacional) (MIT) e adaptada à arquitetura deste SDK. A tabela de municípios IBGE vem de [`kelvins/municipios-brasileiros`](https://github.com/kelvins/municipios-brasileiros) (MIT).

## Exemplos

Exemplos completos de cada operação estão disponíveis no diretório [`examples/`](examples/).

## Testes

```bash
composer test
```

Para executar todas as verificações de qualidade:

```bash
composer quality
```

## Contribuindo

Veja [CONTRIBUTING.md](CONTRIBUTING.md) para detalhes.

## Créditos

Este pacote teve como base o trabalho do projeto original [nfse-nacional](https://github.com/Rainzart/nfse-nacional) de **Fernando Friedrich**, que por sua vez foi construído sobre o [NFePHP](https://github.com/nfephp-org) de **Roberto L. Machado**.

Agradecimento a todos os contribuidores que ajudaram a evoluir este projeto.

## Licença

MIT. Veja [LICENSE](LICENSE).
