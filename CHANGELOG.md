# Changelog

All notable changes to this project will be documented in this file.

## [3.0.0] - Não lançado

### Fixed

- **O aviso `DanfseResponse::API_SOBRESTADA` dava a data errada da suspensão da API de DANFSe.** A mensagem citava 01/07/2026, que é a data da NT 008 v1.0. As versões 1.01 e 1.02 a adiaram, e a API saiu do ar em 03/08/2026. Mensagem, docblock e README passam a dizer 03/08/2026.

- **O DANFSe imprimia PIS e COFINS retidos como débito de apuração própria.** A NT 008 v1.02, de 14/07/2026, mudou três campos do item 2.4.5 para a NFS-e com `tpRetPisCofins` = 1 ("PIS/COFINS Retido"): "Contribuições Sociais - Retidas" passa a ser `vRetCSLL` + `vPis` + `vCofins`, e "PIS" e "COFINS - Débito Apuração Própria" passam a `0,00`. O SDK seguia a v1.0 e imprimia os três valores como vieram, qualquer que fosse o tipo. Nos demais tipos nada muda. "Total das Retenções" e "Exclusões e Reduções da Base de Cálculo" ficam como estavam: a v1.02 não altera essas linhas.

- **`consultar()->eventos()` exigia um campo que a rota não devolve — nenhuma consulta de evento existente podia ter sucesso.** O método pedia `eventoXmlGZipB64` no topo da resposta, que é o que `EventosPostResponseSucesso` (SefinNacional-swagger.json) declara e o que o próprio swagger aponta como resposta 200 do `GET /nfse/{chave}/eventos/{tipoEvento}/{nSequencial}`. O `SefinNacional_1.6.0` devolve outra coisa: uma lista `eventos[]`, com o XML em `eventos[].arquivoXml` e uma segunda camada de base64 sobre o gzip. Só o caminho da ausência funcionava — evento inexistente responde 404 e vira `EVENT_NOT_FOUND`; evento presente responde 200, não trazia o campo exigido e virava `IndeterminateResultException`. Quanto mais bem-sucedida a operação no SEFIN, pior a leitura do SDK: a reconciliação de um cancelamento registrado concluía "não foi possível confirmar", e uma nota cancelada por análise fiscal seguia autorizada no banco do consumidor. A suíte não via nada porque os fixtures foram construídos a partir do schema do swagger, não de tráfego real. As duas formas passam a ser aceitas — `eventos[]` primeiro, `eventoXmlGZipB64` de topo depois —, porque `storage/prefeituras.json` tem prefeituras com implementação própria que podem cumprir o contrato declarado. `EventsResponse` ganha `eventos`, uma lista de `EventoConsultado` com `chaveAcesso`, `tipoEvento`, `numeroPedidoRegistroEvento`, `dataHoraRecebimento`, `xml` e `parseError`; `xml` continua sendo o XML do primeiro item. Um evento ilegível não derruba a lista: os campos afetados vêm `null` e `parseError` diz o que faltou, como o `DocumentoFiscal` já fazia no lote de distribuição.

- **`IndeterminateResultException` descartava a resposta que a motivou — a recusa era correta e indiagnosticável.** O `statusCode` chegava às fábricas, entrava na mensagem formatada e não virava dado; o corpo se perdia por completo. Do lado do consumidor a exceção rendia duas linhas de log sem nada sobre o que a SEFIN mandou, e diagnosticar o defeito acima exigiu escrever um script, subir no servidor de produção e refazer a chamada com o certificado — por fora do SDK. A exceção passa a carregar `statusCode`, `body` (truncado em 8 KiB) e `raw` (o JSON decodificado, sem truncar), preenchidos com o que cada ponto de falha tem em escopo. `NfseFailed` ganha `throwable`, para que o listener alcance a mesma evidência sem depender do `catch` do chamador — antes ele recebia `$throwable->getMessage()`, a mesma string da exceção.

### Changed

- **O DANFSe passa a ser o v2.1, da NT 008 v1.03.01.** A v1.03, de 02/12/2026, corrigida pela v1.03.01 em 15/12/2026, redefine o DANFSe padrão. O SDK imprimia o v2.0, da v1.02. O que muda no documento:

  - o cabeçalho diz "DANFSe v2.1";
  - "Total Deduções/Reduções" vira "Total de Ajustes (Deduções/Reduções)"; "Exclusões e Reduções da Base de Cálculo" vira "Ajustes da Base de Cálculo"; "Base de Cálculo Após Exclusões e Reduções" vira "Base de Cálculo Após Ajustes";
  - a linha do Simples Nacional do prestador ganha o campo "Reg. Apur. Tributária pelo SN para IBS/CBS", que sai com traço (ver abaixo);
  - **Informações Complementares:** `Cod. Obra:` vira `Inf. Obra - Cód. Obra:`, e entram `Inf. Obra - CIB:`, `Inf. Obra - CEP:`, `Inf. Obra - CEP Ext.:`, `Inf. Imóvel - CIB:` e `Inf. Imóvel - CEP:` (notas 9 e 10); `Insc. Imob.:` passa a ler também a inscrição do grupo de obra. Quando o conjunto passa de 1997 caracteres, só o texto do contribuinte (`Inf. Cont.:`) é abreviado; antes o corte caía no fim, sobre os outros campos;
  - **totais aproximados:** com `pTotTribSN`, a linha fixa passa a ser `Alíquota no Simples Nacional: 6,00%` (nota 12). Antes saía com três traços;
  - **"Valor Líquido da NFS-e + IBS/CBS"** repete o valor líquido quando a DPS não traz o grupo `IBSCBS`. Antes saía com traço;
  - **"Ajustes da Base de Cálculo"** soma `vAjusteBCIBSCBSComExt` e sai sem sinal quando a soma é negativa. `vCalcAjusteBCLocImoveis` deixa de entrar: a nota só o soma no DANFSe Especial.

  `DanfseTotaisTributos` ganha a propriedade `simplesNacional` (`?string`). Os nomes das demais propriedades de `NfseData` não mudam.

  **Fica para quando houver XSD:** os sete campos do Simples Nacional que a nota manda imprimir (`regApIBSCBSSN`, `cAtvSN` e o bloco "Simples Nacional") vêm de tags que nenhum pacote publicado traz. O primeiro sai com o traço da nota 14; a linha de `cAtvSN` e o bloco não são impressos, como a nota 6 permite para linha sem dado. O teste que confere a tabela da nota contra o XSD falha quando um pacote trouxer as tags. O DANFSe Especial (seção 3 da nota, subitens 99.02 a 99.05) não é gerado.

  A referência em `storage/danfse/` e a tabela de `tests/fixtures/nt008/campos-2.4.5.json` passam a ser as da v1.03.01: 101 campos, 7 a mais. `tools/extract-nt008.py` passa a ler só a tabela principal de cada página e a emendar a célula que uma régua interna divide; sem isso a v1.03.01 saía com quatro células erradas. Sobre o PDF da v1.02, o extrator novo reproduz a tabela antiga e completa três células que saíam truncadas.

- **O leiaute da NT 009 passa a ser o `v1.02`, com a SEFIN v2 da Produção.** As Releases 1, 2 e 3 da NT 009 entraram em produção em 08/12/2026 como leiaute **1.02**, num segundo ambiente que funciona em paralelo ao primeiro: `sefin.nfse.gov.br/v2` aceita só documentos 1.02, e os endereços de sempre seguem com o 1.01 "durante o período de transição". O leiaute opcional do SDK seguia o pacote de 24/11/2026, que ainda se declarava 1.01, e apontava para os endereços antigos: deixou de corresponder a qualquer ambiente.

  `Enums\Leiaute::Nt009` vira `Leiaute::V102` (`NFSE_LEIAUTE=v1.02`); o valor `nt009` continua aceito na configuração e equivale a `v1.02`. No leiaute `v1.02`, a DPS e o pedido de cancelamento saem com `versao="1.02"`, validados por `storage/schemes/v1.02/`, que é cópia sem alteração do pacote `esquemas-xsd-v1.02-20261208.zip` (idêntico, byte a byte, ao da Produção Restrita da mesma data), e em produção a emissão, a consulta e o cancelamento usam a SEFIN v2. A distribuição segue em `adn.nfse.gov.br`: o ADN v2 só recebe lotes e não tem rota para o contribuinte. O diretório `storage/schemes/nt009/` saiu. A Produção Restrita tem um endereço só, o mesmo nos dois leiautes, e o município com endereço próprio em `prefeituras.json` o mantém. `PrefeituraResolver` recebe o leiaute no construtor; `CancellationBuilder` também, e o cancelamento passa a ser validado pelo XSD do leiaute escolhido, e não mais sempre pelo `v1.01`. **O leiaute padrão segue `v1.01`, sem mudança em um byte do XML nem no endereço.**

  Do pacote novo em relação ao de 24/11: `TVerNFSe` só aceita `1.02`; os identificadores seguem a chave nova; `emitRepres` na NFS-e e no evento (NT 009 v1.02, item 2.18), que a SEFIN gera e o SDK não lê; `valores/trib` opcional; `gAjusteBCLocImoveis` de 1000 para 10 ocorrências e `xTpDesconto` antes de `vDesconto` em `gDesconto` (item 2.19), em grupos que o SDK não monta. Os campos do Simples Nacional (item 2.4) continuam fora do XSD.

  Os swaggers do segundo ambiente entram em `storage/schemes/`: `SefinNacional-v2-swagger.json`, com as mesmas rotas e respostas do primeiro sob `/v2/` (a mensagem de erro perde o campo `mensagem`), e `ADN-v2-Recepcao-swagger.json`. Um teste confere cada rota que o SDK usa na SEFIN contra os dois swaggers. **Nenhum documento foi enviado à SEFIN no leiaute 1.02.**

- **A chave de acesso com letras no código aleatório era recusada antes de qualquer envio.** No leiaute 1.02 os nove dígitos aleatórios da chave viram a série da DPS (5) e um código alfanumérico de 4 posições (NT 009 v1.02, item 2.17; `TSChaveNFSe` do pacote de 08/12/2026). A validação de `consultar()`, `cancelar()`, `substituir()` e `distribuicao()` exigia dígitos nas 27 posições finais e lançava `InvalidArgumentException` para a chave de uma nota emitida no segundo ambiente, inclusive a de terceiros recebida pela distribuição. Passa a aceitar letras maiúsculas nas posições 46 a 49, em qualquer leiaute. Dentro de um XML, a chave com letras só valida no leiaute `v1.02`.

- **O manual das APIs do ADN embutido passa a ser o v1.2, de 09/12/2026.** Registra os dois ambientes de produção e traz o método `GET /DFe/PrimeiroNSU/{data}`, que o SDK ainda não oferece: o manual não mostra o formato da resposta.

- **A referência do DANFSe passa a ser a NT 008 v1.02, de 14/07/2026.** O PDF em `storage/danfse/` e a tabela de campos de `tests/fixtures/nt008/campos-2.4.5.json` eram os da v1.0. Na v1.02 os 94 campos, as coordenadas e os tamanhos são os mesmos; mudam os três campos de PIS/COFINS retidos, tratados na entrada de "Fixed", e a grafia de dois blocos ("DESTINATÁRIO DA OPERAÇÃO", "IDENTIFICAÇÃO E ASSINATURA") e de um campo ("EXCLUSÕES E REDUÇÕES DA BASE DE CÁLCULO").

  `tools/extract-nt008.py` ganhou três correções, sem as quais a v1.02 não extraía direito: pedaço de célula de várias linhas deixa de abrir bloco (a fixture antiga trazia cinco blocos que não existem, e três campos de CBS atribuídos a um deles); a linha que a quebra de página deixa sem régua superior deixa de se perder; e o "ou" sozinho na linha continua a célula. Com isso duas exceções dos testes de cobertura deixaram de ser necessárias e foram removidas.

- **CNPJ alfanumérico: o SDK recusava um CNPJ com letras antes de qualquer envio.** O formato novo existe desde julho de 2026 e a NT 009 (item 2.1) passou todos os campos CNPJ de numérico para caractere, mas quatro pontos só aceitavam dígitos: `DpsId::generate()` (`/^\d{14}$/`), o XSD embarcado (`TSCNPJ`, `TSIdDPS`, `TSChaveNFSe`, `TSIdPedRegEvt`), `ValidatesChaveAcesso` (`/^\d{50}$/`) e `Formatter::cnpjCpf()`, que apagava as letras e imprimia `12ABC34501DE35` como `123450135` no DANFSe. Agora: `DpsId` aceita `[0-9A-Z]{12}[0-9]{2}` e segue recusando máscara, minúsculas e tamanho errado; a chave de acesso aceita letras maiúsculas apenas na inscrição federal (posições 10 a 23); o DANFSe mantém as letras e escolhe a máscara pelo tamanho do valor. **Para quem chama:** informe o CNPJ sem máscara e em maiúsculas — qualquer outra forma é recusada.

  `storage/schemes/tiposSimples_v1.01.xsd` continua sendo o leiaute de produção (`esquemas-xsd-v1.01-20260209.zip`) e recebeu, do pacote `esquemas-xsd-producao-restrita-20261124.zip`, só as linhas que não dependem do leiaute da NT 009. Além dos padrões de identificador, vieram três ajustes que mudam o que a validação local aceita: **a série da DPS de 90000 a 99999 passa a ser recusada** (`TSSerieDPS` vira `[0-9]{1,4}|[0-8][0-9]{4}`), **`xDescServ` e `xOutInf` só com espaços em branco passam a ser recusados** (`TSDesc2000` ganha o padrão `[\s\S]*[^\s][\s\S]*`; `TSDescInfCompl` e os demais `TSDesc*` recebem a mesma linha, mas já recusavam o valor por derivarem de `TSString`), e `TSDateTimeUTC` teve as classes `0[1,3-9]` e `[\-,\+]` corrigidas para `0[13-9]` e `[-+]` — a vírgula deixa de valer como dígito de mês e como sinal de fuso. Dois pontos divergem do pacote de propósito, marcados no XSD: `TSChaveNFSe` admite letras nas posições 10 a 23 (o pacote admite de 7 a 20, o que recusaria em `chNFSe` e `chSubstda` a chave de um CNPJ com letra na 12ª posição), e `TSIdPedRegEvt`, `TSIdEvento` e `TSIdNumEvento` não exigem tipo de inscrição 1 ou 2 na 9ª posição da chave, para não recusar localmente um cancelamento que hoje é enviado; `TSIdNumEvento` mantém ainda as 59 posições do pacote de produção, que o pacote novo reduz para 56. Nada disso foi exercitado contra a SEFIN com um CNPJ alfanumérico real.

- **`GzipCompressor::decompressB64()` descasca uma segunda camada de base64 quando ela existe.** Condicionado ao magic gzip e limitado a duas camadas: se o primeiro decode não revelar `1f 8b`, tenta mais um e fica com o resultado apenas se ele for gzip. É o formato de `eventos[].arquivoXml` no `SefinNacional_1.6.0`, e cobre o `ArquivoXml` da distribuição caso o ADN faça o mesmo — hipótese ainda não medida.

- **`ExecutesNfseRequests::executeRaw()` aceita campos obrigatórios alternativos**, declarados pela forma que a operação lê: `$requiredStrings` (texto não-vazio) e `$requiredLists` (lista não-vazia). Campo presente é o que veio **na forma exigida** — um `chaveAcesso` que chegue como lista continua sendo resposta fora do contrato, e não um campo presente que estouraria `TypeError` no construtor tipado logo adiante. Porta interna, marcada `@internal`.

- **Rejeição cujo `erro` singular vem como lista chegava ao consumidor sem código nem mensagem.** `ResponseErro` (SefinNacional-swagger.json) declara `erro` como uma `MensagemProcessamento`, mas a SEFIN também o envia como lista de mensagens — confirmado em produção com `SefinNacional_1.6.0`, numa rejeição `E0822` ("O prazo para o cancelamento da NFS-e expirou") de cancelamento. `extractErrors()` embrulhava o valor sem distinguir as duas formas, então a lista virava uma mensagem cuja única chave é o inteiro `0`; `fromArray()` procurava `codigo`/`mensagem`/`descricao`, não achava nada, e o evento `NfseRejected` saía com `UNKNOWN` e `null`. A classificação nunca esteve errada — `hasApiError()` devolvia `true`, a operação foi corretamente tratada como rejeitada —, o que se perdia era justamente o conteúdo que decide o próximo passo do consumidor. Mapa e lista passam pelo mesmo filtro de `onlyMessages()`, então as tolerâncias seguem valendo: `{"erro": "Bad Gateway"}` de proxy continua fora da classificação, e item não-mensagem no meio da lista continua sendo descartado sem levar os erros reais junto.

- **`{"erros":[{}]}` classificava como rejeição sem conteúdo, enquanto `{"erro":{}}` não.** A assimetria vinha de `extractErrors()`: o singular descartava mensagem vazia, o plural só filtrava o que não fosse array. O consumidor recebia uma rejeição definitiva sem código nem texto — indistinguível, para ele, do defeito acima. Item vazio agora sai nos dois caminhos; sem mensagem alguma o status HTTP volta a ser a informação definitiva, e ele chega por `IndeterminateResultException` (POST 5xx) ou `HttpException`, ambas com o corpo íntegro.

- **`CertificateManager` aceitava um certificado que ainda não entrou em vigência.** A única guarda era `isExpired()`, que checa apenas `validTo`; um PFX com `validFrom` no futuro — renovação emitida com antecedência, ou host com relógio adiantado — passava na construção e só falhava depois, no handshake mTLS ou na assinatura, com um erro opaco de transporte em vez de um erro de certificado claro. A construção passa a verificar também `now < validFrom` e lança a nova `CertificateNotYetValidException`. O instante de referência é injetável (`?DateTimeImmutable $now`, default `now`), o que torna a janela de vigência testável sem depender de um fixture com data futura.

- **Um XML autorizado porém corrompido descartava a chave da nota (ou o recibo do evento) e virava falha silenciosa.** `emitir()`, `cancelar()` e `substituir()` despachavam o evento de sucesso e só então descomprimiam o XML como argumento do construtor da resposta. Com `chaveAcesso`/`eventoXmlGZipB64` presente (nota autorizada, evento registrado) mas o gzip corrompido — base64 inválido, gzip inválido ou acima do teto de 50 MB —, `GzipCompressor::decompressB64()` lançava `NfseException` **depois** de `NfseEmitted`/`NfseCancelled`: o caller recebia uma exceção sem a chave de uma nota que a SEFIN já tinha gravado (a mesma perda de reconciliação que o ramo `SEM_CHAVE` existe para evitar), e o stream registrava `NfseEmitted` seguido de `NfseFailed` para a mesma chamada. Agora essas operações preservam o identificador: a mudança de estado já aconteceu, então um XML ilegível vira `xml: null` mais um alerta `XML_ILEGIVEL` cujo `complemento` carrega o motivo técnico (base64 vs. descompressão) — falha explícita, não silenciosa —, e o documento se recupera por `consultar()->nfse()`/`->eventos()`. `consultar()->nfse()` é read-only (o XML é o próprio fruto do pedido, não há identificador a preservar), então segue lançando; a correção ali foi só a ordem — descomprimir antes do evento, para um corpo corrompido disparar `NfseFailed` em vez de um `NfseQueried` falso.

- **Um `erro`/`erros` escalar de proxy/WAF virava rejeição definitiva da SEFIN — e depois `TypeError`.** `extractErrors()` — de onde `hasApiError()` e `fromApiResult()` derivam — aceitava `erro` de qualquer tipo. Um intermediário antes da SEFIN (proxy, WAF, gateway, comuns na infra BR e com JSON próprio) que responde `502 {"erro": "Bad Gateway"}` passava por `hasApiError()`, e `NfseHttpClient::request()` devolvia o corpo como rejeição processada — **antes** do `IndeterminateResultException` que o 5xx em POST dispara. Uma nota possivelmente gravada era classificada como rejeitada em definitivo, convidando a reemissão duplicada — exatamente o que os comentários em volta existem para evitar. E, mesmo antes disso, `fromArray()` recebia a string onde espera array e estourava `TypeError` sob `strict_types`, fora do contrato de exceções tipadas; o `@var array{erros?: list<MessageData>, erro?: MessageData}` da chamada só silenciava o PHPStan, nada validava a forma em runtime. Agora, no mesmo espírito de tolerância do `DistribuicaoResponse`, só array conta como mensagem: `erros` filtra itens não-mensagem (`array_filter(is_array(...))`, preservando os erros reais de uma lista mista) e um `erro` escalar sai da classificação — o 5xx cai em `IndeterminateResultException` e o caller reconcilia por `consultar()->dps()`, como o README já documenta.

- **`emitirDecisaoJudicial()` enviava uma DPS a um endpoint que recebe a NFS-e inteira — nunca funcionou.** O método reusava o corpo de `emitir()`: montava o XML com o `DpsBuilder`, assinava `infDPS`/`DPS` e só trocava a chave do payload (`xmlGZipB64`) e a rota (`decisao-judicial/nfse`). Mas `NFSeBypassPostRequest.xmlGZipB64` (SefinNacional-swagger.json) é "Documento XML da NFSe compactado no padrão GZIP", e em `TCInfNFSe` a `DPS` é apenas o **último filho** — ao lado de `nNFSe`, `nDFSe`, `cStat`, `dhProc`, `verAplic` e dos valores já apurados (`vBC`, `pAliqAplic`, `vISSQN`), com `ds:Signature` no nível `NFSe` e `Id` de 53 posições. O que saía era, portanto, um fragmento do documento contratado. Nem cabe implementar a operação neste SDK: `ambGer` (`TSAmbGeradorNFSe`) admite somente `1-Prefeitura` e `2-Sistema Nacional da NFS-e` — não há valor para contribuinte —, e `tpEmis` 2 descreve "emissão original em leiaute próprio do município com transcrição para o modelo nacional"; os campos obrigatórios do envelope são todos do gerador da nota. A suíte não via nada porque o teste afirmava apenas `isset($req['xmlGZipB64'])`, nunca o conteúdo, e reusava a fixture de sucesso de `emitir()`. O método continua na interface `EmitsNfse` e lança `NfseException` na entrada, antes de qualquer evento ou requisição, com a explicação e as citações do schema na mensagem — falha em milissegundos, em vez de um round-trip terminado em rejeição genérica da SEFIN que nenhum ajuste de DPS resolve.

- **`consultar()->nfse()` aceitava um 200 sem `nfseXmlGZipB64` como sucesso — com o único fruto da consulta em branco.** `NFSeGetResponseSucesso` (SefinNacional-swagger.json) declara `chaveAcesso` e `nfseXmlGZipB64` required no 200, mas o parse só perguntava pelo envelope de erro: um 2xx fora do contrato virava consulta "bem-sucedida" com `xml` e `chave` nulos, `NfseQueried` disparado, e quem encadeia `danfse()->toPdf($response->xml)` recebia null onde o contrato promete string. A correção da 2.x cobriu só o status não-2xx; a mesma régua de `eventos()` e `dps()` agora vale aqui: 2xx sem o campo lança `IndeterminateResultException`, com `NfseFailed` no lugar de `NfseQueried`.

- **`distribuicao()` morria num `TypeError` quando `StatusProcessamento`, `Alertas` ou `Erros` vinham com o tipo errado.** A classe já tinha assumido a postura de tolerância a resposta fora do contrato — o branch `INVALID_RESPONSE` diz literalmente "Campo StatusProcessamento ausente ou inválido", `LoteDFe` filtra item não-array, `VersaoAplicativo`/`DataHoraProcessamento` conferem `is_string` — mas deixou o campo-pivô e as duas listas de mensagens desprotegidos: um `StatusProcessamento` numérico estourava no `tryFrom` sob `strict_types` antes de alcançar o branch escrito para ele, e `Alertas`/`Erros` fora do formato derrubavam o `fromArrayList`. Como no endurecimento do `DocumentoFiscal`, isto é tolerância deliberada, não correção de contrato: o `ADN-Contribuinte-swagger.json` declara o status como enum de string e as listas como arrays — um ADN em conformidade nunca alcança estas guardas. Status de tipo errado agora cai no `INVALID_RESPONSE`; item não-array das listas sai delas, como o `LoteDFe` já fazia.

- **`GzipCompressor::decompressB64()` descomprimia resposta do servidor sem teto (CWE-409).** Gzip alcança razões de expansão da ordem de 1000:1, então uma resposta de poucos MB — de um endpoint comprometido, ou via MITM em homologação com `sslVerify: false` — podia expandir GB em memória e derrubar o processo consumidor. `gzdecode()` agora recebe teto de 50 MB, folga larga para qualquer XML de NFS-e ou documento de distribuição; acima disso retorna `false` e cai no contrato de erro já existente (`Falha ao descomprimir XML.`).

- **`consultar()->dps()` aceitava um 200 sem `chaveAcesso` como sucesso — com chave nula, no exato fluxo que existe para recuperá-la.** `DpsGetResponse` (SefinNacional-swagger.json) declara `chaveAcesso` required no 200, e o mecanismo para exigi-la — o `requiredField` de `executeRaw()`, criado na 2.7.0 — já era usado por `eventos()`, mas `dps()` chamava sem ele. Um 2xx fora do contrato virava `NfseResponse(sucesso: true, chave: null)`, e o exemplo de reconciliação do README manda ler `$lookup->sucesso` como "a nota FOI emitida: salvar chave" — o consumidor encerrava a reconciliação pós-timeout convencido da emissão e sem identificador algum da nota. Agora `dps()` passa `'chaveAcesso'` e o 2xx sem ela vira `IndeterminateResultException`, com `NfseFailed` no lugar de `NfseQueried`; o 404 (`DPS_NOT_FOUND`) segue intacto, porque o pipeline o devolve antes da checagem. Um teste fixava a chave nula como comportamento desejado e foi substituído.

- **`cancelar()` relatava sucesso — e disparava `NfseCancelled` — para respostas que não provam o registro do evento.** O parse só distinguia "tem envelope de erro" de "não tem", e duas rotas reais chegam lá sem prova alguma: um 2xx sem `eventoXmlGZipB64`, que `EventosPostResponseSucesso` (SefinNacional-swagger.json) declara obrigatório; e o 4xx de proxy/WAF com JSON próprio, que `request()` devolve ao POST para servir o resgate `SEM_CHAVE` do emitter — resgate que o cancelamento não tem. O mesmo corpo que na emissão virava `sucesso: false` virava `sucesso: true` no cancelamento, e o chamador seguia acreditando numa nota cancelada que pode nunca ter registrado o evento. A régua já era da casa desde a 2.7.0 em `consultar()->eventos()` — "classificação exige certeza, viés para indeterminado" — mas não valia justamente para o POST, que é quem altera estado. Sem rejeição estruturada e sem o recibo, agora é `IndeterminateResultException`, com `NfseFailed` no lugar de `NfseCancelled`, e o chamador reconcilia por `consultar()->eventos()`, que é o fluxo que o README já documenta.

- **`forStandalone()` nunca conseguiu enviar uma requisição sequer: o adapter HTTP dependia do facade `Http`, que exige um app Laravel bootado.** Toda operação standalone — emitir, cancelar, consultar, distribuir — morria antes de qualquer byte sair, com `RuntimeException("A facade root has not been set.")`; e por não ser falha de transporte, a exceção ainda escapava de `guardTransport()`, furando o contrato tipado de `CommunicationException`. A suíte nunca viu o defeito porque o Testbench boota um app e arma o facade em todo teste. `NfseHttpClient` passa a operar sobre uma `Illuminate\Http\Client\Factory`: injetável pelo construtor (o que também permite fake sem facade), própria quando não há app, e a **mesma instância do facade** sob Laravel — para que o `Http::fake()` dos consumidores continue interceptando, inclusive quando armado depois de o cliente ser construído.

  A mesma condição — framework instalado, app não bootado — derrubava também o despacho de eventos: `event()` e `report()` existem nesse cenário, mas ambos resolvem do container e lançam `BindingResolutionException`; o `report($e)` do resgate ficava desprotegido e a exceção subia pela operação inteira. Evento é best-effort por contrato do próprio trait: agora o resgate também é guardado, e a operação segue.

- **`DpsId::generate()` acomodava entrada de tamanho errado e devolvia um identificador bem formado e errado.** O município e a inscrição entram no ID com largura fixa, então um valor fora da medida não estourava o padrão `DPS[0-9]{42}` — era ajustado: `cLocEmi` de oito dígitos era cortado no sétimo e passava a nomear **outro** município; um CNPJ de cinco dígitos ganhava zeros à esquerda e virava **outra** inscrição, que existe. O método é `@api` e serve à reconciliação pós-timeout, onde isso custa caro: com o ID errado, `consultar()->dps($id)` responde `DPS_NOT_FOUND`, que o contrato de `IndeterminateResultException` manda ler como "é seguro reemitir com o mesmo nDPS" — um engano de digitação viraria emissão em dobro. Os três campos passam a ser conferidos na largura exata do schema (`TSCodMunIBGE` sete dígitos, `TSCNPJ` catorze, `TSCPF` onze, todos sem máscara). Dois testes que documentavam a truncagem como comportamento desejado foram substituídos.

- **Telefone de participante no exterior saía com máscara de DDD brasileiro.** `Formatter::phone()` mascara por contagem de dígitos, e um número estrangeiro de 10 ou 11 dígitos casa com a contagem: `12125551234` virava `(12) 12555-1234`, afirmando um DDD que não existe — e contradizendo o endereço que a mesma linha do bloco imprimia como estrangeiro. A tabela do item 2.4.5 não pede máscara alguma para "TELEFONE" (ao contrário do CEP, que ela exemplifica como `nn.nnn-nnn`), e `TSTelefone` separa os dois casos: "Preencher com o Código DDD + número do telefone. Nas operações com exterior é permitido informar o código do país + código da localidade + número do telefone". A máscara passa a valer só para quem está no país, pelo mesmo sinal que já decidia o município e o CEP, para os três campos do bloco não discordarem entre si. `Formatter::phone()` segue como está — quem a chama direto não muda de comportamento.

- **`distribuicao()` mandava `cnpjConsulta=` vazio para certificado sem CNPJ.** Com um e-CPF, `CertificateManager::extract()` devolve `cnpj => null` e o cliente guarda string vazia, que ia para a URL do mesmo jeito: `?cnpjConsulta=&lote=true`. O parâmetro não tem `required` no `GET /DFe/{NSU}` do swagger do ADN — é opcional —, então oferecer um valor malformado onde bastava calar só serve para o servidor recusar ou responder algo opaco. Sem CNPJ, o parâmetro sai da query e o ADN aplica o próprio default. Passá-lo explicitamente continua funcionando, com ou sem CNPJ no certificado.

- **Cinco campos de município e localidade iam ao papel sem o teto que a NT lhes dá.** Nome, endereço, descrições e rótulos de enum já eram cortados na medida do item 2.4.5; os campos alimentados por texto livre de localidade ficaram de fora, e o XSD permite a todos eles estourar a própria célula: "MUNICÍPIO / SIGLA UF" dos quatro participantes (37) recebe `xCidade` e `xEstProvReg`, 60 cada, chegando a 123 no ramo do exterior; "MUNICÍPIO" do cabeçalho (37) e "LOCAL DA PRESTAÇÃO" e "MUNICÍPIO DA INCIDÊNCIA" (42) recorrem a `xLocEmi`, `xLocPrestacao` e `xLocIncid`, todos `TSDesc150`; e a linha de incidência do IBS/CBS (56) recorre a `xLocalidadeIncid`, que é `TSDesc600`. Qualquer um deles empurrava o DANFSe contra o item 2.2, que exige uma única página.

  O corte usa a **capacidade cheia** da NT, e não a capacidade menos as reticências como em nome e endereço. A diferença tem razão: a tabela não pede reticências em campo de localidade nenhum, e o maior município do IBGE satura a régua — "Vila Bela da Santíssima Trindade / MT" tem exatamente 37 caracteres. Reservar as três posições truncaria um município legítimo em toda DANFSe dele, para proteger o leiaute de um caso que só o exterior produz.

- **A promessa de não derrubar o lote valia só até o primeiro campo fora do tipo declarado.** `DocumentoFiscal` afirma no próprio docblock que "um item que não pôde ser interpretado por completo **não** interrompe o lote" e que "o `nsu` é preservado em qualquer cenário" — mas só a falha de gzip era capturada, e todo o resto entrava cru em assinaturas `strict_types`. Um `NSU` em texto, uma `ChaveAcesso` que não fosse string, um item do lote que nem objeto fosse: qualquer um virava `TypeError`, que subia pelo `array_map` de `DistribuicaoResponse::fromApiResult()` e levava embora a página toda, com os NSU de que o chamador precisaria para refazer a busca.

  **Isto é tolerância deliberada, não correção de contrato:** `DistribuicaoNSU` no `ADN-Contribuinte-swagger.json` declara `NSU` como `integer/int64`, `ChaveAcesso` e `DataHoraGeracao` como `string`, os dois tipos como enums de string, e fecha o objeto com `additionalProperties: false` — um ADN em conformidade nunca manda outra coisa, e nenhuma destas guardas é alcançável contra ele. O que se corrigiu foi a promessa incondicional do docblock estar apostada na conformidade do servidor. Cada campo passa a ser lido com o tipo conferido, e o que não deu para ler é nomeado em `parseError`. Só o `nsu` é convertido, de texto decimal: é o campo que a classe promete preservar sempre, e dígitos não têm outra leitura. Nos demais, converter inventaria dado — os códigos de tipo são nomes, e a chave tem 50 dígitos que float algum guarda sem truncar. Item que não é objeto sai do lote: não traz nsu nem chave, e não há o que preservar dele.

  O risco fundamentado nesta mesma área — valor de enum desconhecido e campo ausente, que o swagger admite por não declarar `required` — já era coberto pelo `tryFrom` com `parseError`.

- **O identificador da DPS levava a inscrição do prestador mesmo quando não era ele quem emitia.** `TSEmitenteDPS` admite que o tomador (`tpEmit=2`) ou o intermediário (`tpEmit=3`) emitam a DPS, e `TSIdDPS` reúne município + inscrição federal + série + número. Série e número são do **emitente** — cada um controla a própria sequência —, então, com a inscrição do prestador ali, dois tomadores que emitissem para o mesmo prestador usando a própria série 1 nº 1 chegavam ao **mesmo `Id`**, e a chave deixava de ser única. Na importação de serviço era pior: o prestador estrangeiro só tem NIF, então a inscrição saía com 14 zeros e o `Id` ficava idêntico para todo tomador do município na mesma série e número — justamente a chave que `consultar()->dps($id)` usa para reconciliar depois de um timeout, e cujo `DPS_NOT_FOUND` autoriza reemitir. `DpsData::emitterIdentity()` passa a resolver o grupo que `tpEmit` designa. Como `toma` e `interm` são `minOccurs=0`, o XSD não consegue exigir o grupo do emitente: ausente, agora é `InvalidDpsArgument` em vez de identificador zerado.

- **A validação de identidade tinha um ponto cego que a desligava por inteiro.** As duas comparações exigiam os dois lados do **mesmo** campo (`certCnpj` com `prestCnpj`, `certCpf` com `prestCpf`), então um e-CNPJ contra prestador que só declarava CPF — ou o inverso — não caía em nenhuma delas, e a DPS era assinada e enviada sem checagem alguma, que é o oposto do que `validateIdentity: true` promete. Tipos cruzados passam a ser recusados, com a mesma indicação de `validateIdentity: false` para o caso do representante legal. Emitente sem inscrição federal (NIF/cNaoNIF) segue de fora: não há o que comparar, e reprovar ali negaria o único formato que lhe resta.

  A conferência também passa a ser contra o emitente, não contra o prestador. Com `tpEmit` 2 ou 3, cobrar de quem assina o CNPJ do prestador reprovava justamente a emissão legítima — e obrigava a desligar `validateIdentity` para emitir dentro da regra.

- **"TOTAL DEDUÇÕES/REDUÇÕES" saía sem o reembolso e o repasse.** A tabela do item 2.4.5 escreve o campo como `vDR | vCalcDR + vCalcReeRepRes`: a barra separa duas origens — o declarado na DPS e o apurado pelo fisco —, e a segunda é uma soma. O builder resolvia as três tags com `firstOf()`, que devolve a primeira não vazia, então `vCalcReeRepRes` (em `infNFSe/IBSCBS/valores`) nunca era somado a `vCalcDR` (em `infNFSe/valores`): uma NFS-e com 200,00 de dedução apurada e 50,00 de reembolso imprimia `R$ 200,00` no lugar de `R$ 250,00`. O campo irmão da mesma tela, "EXCLUSÕES E REDUÇÕES DA BASE DE CÁLCULO", já somava as cinco origens que a NT lhe dá — a distinção entre barra e sinal de mais é que tinha passado.

- **`consultar()->nfse()` relatava `sucesso: true` para 401, 404 e 500.** O adaptador HTTP encerrava com um resgate que devolvia qualquer corpo JSON não vazio, mesmo sem o envelope `erros`/`erro` da SEFIN, e o status se perdia ali: `SendsHttpRequests::get()` retorna `array`, sem ele. O único consumidor desse retorno, `NfseResponsePipeline::executeAndDecompress()`, só pergunta por `erros`/`erro` — então um gateway ou WAF que respondesse JSON próprio virava consulta bem-sucedida, com `chave` e `xml` nulos e o evento `NfseQueried` disparado. O caso mais provável era o 404 de nota inexistente. O resgate passa a valer só para o POST, que é onde ele serve: `NfseEmitter` reconhece a resposta sem `chaveAcesso` e a devolve como `SEM_CHAVE`. Na consulta, `HttpException` carrega status e corpo íntegro, que é o contrato que o README já descrevia. O teste que fixava o comportamento antigo usava corpo não-JSON e por isso nunca chegou a exercitar o resgate.

- **O NIF do prestador estrangeiro nunca chegava a ser impresso.** A tabela do item 2.4.5 amarra o campo "CNPJ / CPF / NIF" do prestador a `infDPS/prest/`, e só a ele; o builder consultava `infNFSe/emit` no mesmo passo, com o CNPJ do cadastro à frente do NIF declarado na DPS. Como `TCEmitente` abre com um `<xs:choice>` obrigatório de `CNPJ|CPF`, todo XML válido traz um dos dois — então o ramo do NIF era inalcançável, e todo prestador fora do país saía identificado como brasileiro. Os dois testes que cobriam o caso removiam o `emit/CNPJ` do XML para chegar ao NIF, o que o XSD proíbe: documentavam o defeito em vez de pegá-lo. `emit` continua como recurso, mas só quando `prest` não traz nenhuma das quatro identificações — situação que o schema já não admite.

- **Campo de máscara posicional perdia a posição vazia, e os valores restantes escorregavam para a casa da vizinha.** A tabela do item 2.4.5 descreve quatro campos por máscara de posições fixas — `CST / cClassTrib` (`nnn / nnnnnn`), o indicador de operação, `Red. Alíquota IBS / Red. Alíquota CBS` (`% / % / %`) e `Alíquota - IBS UF / IBS Mun` (`% / %`). Com só uma das reduções preenchida, o campo saía `1,00%`, que um leitor atribui à primeira posição da máscara — a redução do IBS estadual — quando o valor era da CBS. As posições ausentes passam a sair com o traço da nota 12, e o campo inteiro continua colapsando para um traço só quando nenhuma posição veio, para a NFS-e anterior à reforma não imprimir `- / - / -`. O município da incidência do ISSQN segue omitindo o país ausente: ali a concatenação é de nomes, não de máscara, e o país é a última posição.

- **O quadro de informações complementares saía em branco quando o XML não preenchia nenhum dos dez campos.** A nota 12 manda traço em campo sem informação, e a área ficava vazia. A linha fixa de totais aproximados da nota 10 continua à parte, em célula própria.

- **Situação e finalidade podiam estourar a coluna que a NT lhes dá.** As duas linhas do item 2.4.5 mandam cortar com reticências acima de 37 caracteres, em campos de 40 — a própria NT exemplifica a situação com "NFS-e de Decisão Judicial ou Administ...". Nenhuma descrição do leiaute chega lá hoje; o corte é guarda para a que chegar.

- **Município e UF vinham separados por hífen, como no portal, e não por barra, como na NT.** As linhas "MUNICÍPIO / SIGLA UF", "LOCAL DA PRESTAÇÃO" e "MUNICÍPIO DA INCIDÊNCIA DO ISSQN" do item 2.4.5 mandam "Concatenar o nome do município com a respectiva UF. Ex.: Município / UF" — `Niterói - RJ` passa a sair `Niterói / RJ`, em todos os blocos de participante, no cabeçalho e nos campos de incidência. O quadro do cabeçalho já usava a barra; os demais, não.

  O "(ext)" do exemplo da mesma tabela ("Ex.: nnnnnnn / nn.nnn-nnn ou nnnnnnn / nnnnnnnnnnn (ext)") fica decidido como **anotação da tabela, não literal a imprimir**: a linha declara 21 como tamanho do campo, e `nnnnnnn / nnnnnnnnnnn` já ocupa exatamente 21 — o sufixo levaria o campo a 27 e estouraria a largura que a própria linha fixa. Registrado em `ParticipanteBuilder::codigoPostal()`.

- **O CEP saía na máscara de uso corrente, não na da NT.** A linha "CÓDIGO IBGE / CEP" do item 2.4.5 exemplifica o campo como `nnnnnnn / nn.nnn-nnn`, com ponto após o segundo dígito — `01310100` saía `01310-100` em vez de `01.310-100`.

- **O código da NBS saía sem máscara.** A tabela do item 2.4.5 dá ao campo o formato `n.nnnn.nn.nn`, e `TSCodNBS` fixa exatamente nove dígitos (`[0-9]{9}`) — `115011000` era impresso cru, em vez de `1.1501.10.00`. CNPJ/CPF, telefone, CEP e código de tributação nacional já passavam pelo `Formatter`; a NBS ficou de fora por descuido, sem teste que cobrisse o formato.

- **O QR Code de uma NFS-e de homologação apontava para endereço fora da norma.** O item 2.4.3 fixa um endereço só — `https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave=` —, e o renderizador o trocava pelo portal de homologação quando `tpAmb = 2`, para que a leitura do código encontrasse a nota. A troca não tem amparo na NT: o DANFSe de homologação é peça de teste, não circula, e o cabeçalho já o marca "NFS-e SEM VALIDADE JURÍDICA". Um QR que não resolve é o comportamento que a norma prescreve; um endereço próprio é divergência de conteúdo impresso.

- **Os blocos reduzidos à frase única saíam mais baixos que o mínimo das notas 2, 3 e 4.** Quando tomador, destinatário, intermediário ou a tributação municipal colapsam para a frase da NT, as notas do item 2.4.5 fixam altura mínima de 0,32 cm e largura mínima de 20,40 cm. A largura já vinha do bloco, que ocupa a linha inteira, mas a altura era a de uma linha de 7 pt — 0,29 cm, medidos no content stream. `Nt008GeometryTest` passa a medir a distância entre as divisórias que cercam o bloco colapsado.

- **O DANFSe descartava o endereço de participante no exterior.** A tabela do item 2.4.5 dá dois caminhos aos campos "MUNICÍPIO / SIGLA UF" e "CÓDIGO IBGE / CEP" de prestador, tomador, destinatário e intermediário: `end/endNac`, com o código do IBGE e o CEP, e `end/endExt`, com cidade, província e código postal do exterior. O builder lia só o primeiro, então um participante fora do país saía com traço nos dois campos, com o dado presente no XML — o SDK já **emitia** `endExt` (`ServicoBuilder`), mas não o lia de volta.

  O código postal do exterior sai sem máscara: `TSCodigoEndPostal` é alfanumérico e o formato de CEP brasileiro descartaria letras. No exterior não há código do IBGE, e o campo passa a ser montado por `DanfseParticipante::codigoIbgeCep()`, que imprime um lado só em vez de pôr um traço ao lado do código postal. Para o prestador, o `endExt` declarado na DPS vence o cadastro do fisco: `emit/enderNac` é obrigatório em `TCEmitente` e traria município e CEP brasileiros para quem a DPS declarou fora do país.

- **Cinco campos podiam estourar a largura que a NT lhes reserva.** A tabela do item 2.4.5 manda cortar com reticências acima de 77 caracteres o nome e o endereço dos participantes, e acima de 37 as descrições de opção pelo Simples Nacional e de benefício municipal — 77 para o regime de apuração pelo SN. O corte já existia para imunidade e suspensão do ISSQN, mas não para estes: `xNome` e o endereço concatenado admitem 255 caracteres no leiaute, e as descrições do próprio leiaute chegam a 59 (`OpSimpNac`), 136 (`RegApTribSN`) e 38 (`TipoBeneficioMunicipal`). Texto além da coluna quebra linha e pressiona a página única do item 2.2.

- **O DANFSe divergia do Anexo I em duas disposições e de três notas do item 2.4.5.** Auditoria completa contra a NT 008 v1.0, medindo o PDF gerado — coordenadas, corpos de fonte, cores e traços lidos do content stream — e, para o que depende do desenho, rasterizando as figuras da própria nota a 300 dpi. Ver `docs/auditoria/2026-07-21-conformidade-danfse-nt008.md`.

  Duas eram de **disposição**, que o item 2.2.4 torna obrigatória. Nos quatro blocos de participante, o e-mail subia para a linha do nome e o endereço dividia a sua com município e CEP; o Anexo I e a tabela 2.4.5 põem nome, município e CEP numa linha (`Sup 4,98`) e endereço e e-mail na seguinte (`Sup 5,62`). E dois campos ficavam uma coluna à esquerda do lugar, ambos por um `colspan="2"` que puxa o campo seguinte para o início do par: o "Regime de Apuração Tributária pelo SN", que o Anexo desenha em 5,41 embora a tabela diga 10,51 — conflito interno da NT, resolvido a favor do Anexo, como o bloco do ISSQN já fazia —, e o telefone do destinatário, que o Anexo e a tabela põem em 15,62 de comum acordo. O destinatário não tem inscrição municipal (`TCRTCInfoDest` não declara `IM`), e é a coluna dela que fica vazia.

  Três eram de **conteúdo**. O e-mail era o único campo dos blocos de participante a sair em branco quando o XML não o trazia, contra a nota 12 ("os campos sem informações no XML devem ser preenchidos com um traço"). A linha de PIS, COFINS e descrição das contribuições retidas — a marcada com `***` no Anexo — era impressa sempre, embora a nota 6 a limite a competências até o fim do ano-calendário de 2026; competência ilegível mantém a linha, porque `dCompet` é obrigatório no XSD e omitir tributo declarado por causa de um campo defeituoso perde mais do que uma linha a mais. E o campo de identificação do intermediário era rotulado `CNPJ / CPF`, sem o `NIF` que o leiaute nomeia e que o valor já resolvia.

  Os percentuais passam a usar a vírgula decimal que o resto do documento já usa nos valores monetários. As casas do XML são preservadas: `pAliq` traz duas, as alíquotas de IBS/CBS admitem mais, e reformatar com precisão fixa inventaria ou perderia dígito de um campo fiscal.

  Uma décima suspeita **não** se confirmou e está registrada como retratação na auditoria: a de que faltariam linhas divisórias internas nos blocos. O Anexo I, rasterizado, não tem grade interna alguma — apenas as linhas sólidas entre blocos, que é exatamente o que o template desenha. A afirmação vinha das figuras do item 2.4.5.1 lidas em miniatura, que trazem guias de célula próprias e servem para ilustrar o texto dos blocos colapsados das notas 2, 3 e 4, não o estilo do traçado.

- **A cobertura do bloco IBS/CBS rodava sobre XML que o schema oficial rejeitaria.** O grupo `IBSCBS`, o destinatário e o `indDest` eram exercitados por XML montado dentro dos testes, com o `IBSCBS` de `infNFSe` depois do `DPS` e sem o `finNFSe` obrigatório. O helper do pior caso da página única acumulava ainda um `xInfComp` de 2050 caracteres contra um máximo de 2000, valor terminado em espaço, os opcionais de `tribMun` depois de `tpRetISSQN` em vez de antes, e `nProcesso` e `nBM` fora dos seus padrões de dígitos. `DanfseFixtureSchemaTest` guardava as fixtures em disco, mas XML derivado em código escapava dessa guarda — o mesmo hábito de escrever a fixture para casar com o código, e não com o schema, que deixou passar os defeitos de 2.7.0 e 3.0.0. Não havia bug de produção: o builder é tolerante à ordem e aos campos ausentes. Passa a existir `tests/fixtures/danfse/nfse-ibscbs.xml`, com o grupo dos dois lados e um destinatário distinto do tomador, e o pior caso é derivado dela e submetido ao schema por teste próprio.

- **A DANFSe mutilava o NIF estrangeiro e ignorava o do prestador.** O campo do leiaute é `CNPJ / CPF / NIF`, mas o valor passava por `Formatter::cnpjCpf()`, que descarta todo não-dígito: `ES-B12345678` saía `12345678`, `PT501234567` saía `501234567`, `IE1234567AB` saía `1234567`. `TSNIF` é texto livre de até 40 caracteres — prefixo de país e letras fazem parte do identificador. Um documento fiscal saía com identificação estrangeira incompleta, sem erro nem aviso.

  Além disso, `NIF` e `cNaoNIF` do **prestador** nunca eram lidos. `TCEmitente` abre com `<xs:choice>CNPJ|CPF</xs:choice>` e não tem onde pôr um NIF; quem carrega prestador estrangeiro é `DPS/infDPS/prest` (`TCInfoPrestador`), e o builder lia dali apenas o `regTrib`. O SDK **emite** prestador com NIF desde sempre, mas o PDF que ele gera não conseguia mostrá-lo.

  A escolha do formato passa a vir da **procedência**, não da forma do texto: o XSD já declara o que cada nó carrega, então só `CNPJ`/`CPF` passam pelo formatter e o `NIF` sai como veio. `Formatter::cnpjCpf()` não foi alterado — voltou a receber apenas o que o nome promete. A decisão vive em `Danfse\Identificacao`, unidade própria e testada isoladamente.

  `cNaoNIF` também passa a ser lido, para prestador, tomador e intermediário: em vez de `-` sem explicação, a DANFSe imprime o motivo (`Dispensado do NIF`, `Não exigência do NIF`, `Não informado na nota de origem`), transcrito do `<xs:documentation>` de `TSCodNaoNIF`. `CNaoNIF` ganhou `label()`, com teste que extrai os rótulos do XSD em tempo de execução.

  Nota de nomenclatura: `DanfseParticipante::cnpjCpf` continua com esse nome por compatibilidade, embora possa conter NIF ou o motivo da ausência — é o campo `CNPJ / CPF / NIF` do leiaute.

- **`DanfseDataBuilder` lia `emit->NIF`, que não existe naquele nó.** `TCEmitente` abre com um `<xs:choice>` obrigatório de `CNPJ|CPF`, sem `NIF`. O prestador estrangeiro existe no schema — `TCInfoPrestador` aceita `CNPJ|CPF|NIF|cNaoNIF`, e este SDK emite os quatro —, mas quem o carrega é `DPS/infDPS/prest`, não `infNFSe/emit`. O acesso era o terceiro fallback de `firstNonEmpty()` e nunca produziu valor, então não houve mudança de comportamento; era contrato inexistente sugerido pelo código. (Encontrado pela mesma auditoria, que verifica os 118 acessos SimpleXML do builder contra o modelo de conteúdo do XSD.)

- **As fixtures de resposta carregavam XML que a API nunca emitiria, e agora são validadas contra o XSD.** `cancelar_sucesso.json` trazia `<NFSe/>` dentro de `eventoXmlGZipB64` — raiz de NFS-e num campo que carrega documento de evento —, `consultar_eventos.json` trazia `<Evento/>` quando `evento_v1.01.xsd` declara a raiz `<evento>` em minúsculo, e as duas fixtures de NFS-e traziam um elemento vazio sem `versao` nem `infNFSe`. Nenhuma delas validava. Não havia bug de produção — o XML é repassado opaco, sem inspeção da raiz —, mas nada no repositório verificava o caminho de consumo desses campos contra um documento real. As quatro passam a carregar documentos completos e XSD-válidos, e `tests/Unit/Fixtures/ResponseFixturesXsdTest.php` valida **toda** fixture, atual e futura, contra o schema da sua raiz. O teste também confere quantos campos validou, para um campo renomeado não o fazer passar por vacuidade.

- **Teste do `cNBS` montava XML fora da ordem do XSD.** `DanfseDataBuilderTest` inseria `<cNBS>` antes de `<xDescServ>`, mas `cServ` é uma sequência ordenada (`cTribNac, cTribMun, xDescServ, cNBS, cIntContrib`). O teste afirmava comportamento sobre um documento que a API nunca emite. Sem impacto em produção — SimpleXML é indiferente à ordem —, mas o mesmo hábito de escrever a fixture para casar com o código, e não com o schema, é o que deixou passar os defeitos de 2.7.0 e 3.0.0.

- **Americana/SP (IBGE `3501608`) declarava um endpoint completo onde o resolver espera uma URL base.** `sefin_production`/`sefin_staging` apontavam para `.../api/adn/dps/recepcao`, que é a recepção de DPS, não a raiz da API. Como consequência, **toda** operação do município precisava de um template `""` para o path nacional não ser concatenado ao endpoint de emissão — workaround introduzido em `74defaf` ("prevent malformed URLs from appending default paths to already-complete base URL"). O efeito colateral era a chave sumir da URL; desde a mudança de `resolveOperation()` nesta mesma versão, virava exceção, deixando **cinco das dez operações indisponíveis** para o município. A base passa a ser `.../api/adn` e só `emit_nfse` traz um path (`dps/recepcao`); as demais herdam `DEFAULT_OPERATIONS`. A URL de emissão é idêntica byte a byte à anterior nos dois ambientes — quem só emite não percebe diferença.

  Ressalva: que Americana sirva os caminhos nacionais sob `/api/adn` é inferência a partir do prefixo, não verificação — a prefeitura não publica contrato. Se algum caminho divergir, a operação passa a falhar com 404 em vez de silenciosamente atingir o recurso errado. (Encontrado pela mesma auditoria.)

- **BREAKING — `RegApTribSN::label()` descrevia o regime de apuração errado.** Os rótulos dos casos `2` e `3` diziam "pela NFS-e" onde `TSRegimeApuracaoSimpNac` (`storage/schemes/tiposSimples_v1.01.xsd`, idêntico na v1.00) diz "por fora do SN" — regimes de apuração diferentes. O texto sai impresso na DANFSe, no campo "Regime de Apuração do Simples Nacional": um prestador ME/EPP que ultrapassou sublimite e emite com `regApTribSN=2` recebia um documento fiscal afirmando que o ISSQN é apurado pela NFS-e, quando a declaração é de apuração fora do Simples Nacional. Nada acusava — o teste do enum repetia as strings do próprio enum, então passaria com qualquer rótulo.

  Os três rótulos passam a ser transcrição literal do `<xs:documentation>`, o que também troca "pelo Simples Nacional" por "pelo SN" no caso `1` (mesmo significado, wording do XSD). Quem exibe `label()` fora da DANFSe verá o texto mudar. O teste foi reescrito para extrair os rótulos do XSD em tempo de execução e comparar — agora falha se o código divergir da fonte de verdade. (Encontrado pela auditoria de conformidade código ↔ XSD/swagger; ver `docs/auditoria/2026-07-21-conformidade-xsd-swagger.md`.)

- **O binding do container passa a honrar `detect_not_delivered`.** `NfsenClient::for()` já lia a chave desde a 2.6.0, mas `NfsenServiceProvider::register()` montava o client sem repassá-la, caindo no default `false`. Um app com `NFSE_DETECT_NOT_DELIVERED=true` recebia `RequestNotDeliveredException` ao construir via `::for()` e `IndeterminateResultException` ao resolver `NfsenClient` pelo container — mesma configuração, contratos de exceção diferentes, sem aviso. Quem resolvia pelo container perdia o opt-in em silêncio, exatamente a fragilidade que a flag existe para evitar. Era a única chave de `config/nfsen.php` que o provider deixava de repassar. (Reportado por auditoria de um consumidor do SDK sobre a v2.7.0.)

- **HTTP 204 deixa de ser tratado como resultado indeterminado.** `NfseHttpClient::getResponse()` classificava todo 2xx sem JSON legível como corpo ininterpretável — mas "204 No Content" define corpo vazio, então ali a ausência de JSON é a resposta correta. Na prática, um 204 lançava `IndeterminateResultException`, cujo contrato obriga o chamador a reconciliar antes de qualquer retry, por um simples "não há nada a retornar". Também deixava inalcançável o branch `EMPTY_RESPONSE` de `DistribuicaoResponse::fromHttpResponse()`, escrito justamente para esse caso e coberto apenas por um teste que montava `HttpResponse` à mão. `distribuicao()->documentos()` agora devolve `sucesso: false` com `EMPTY_RESPONSE`. Um 204 com corpo não-JSON contradiz o próprio status e segue indeterminado; num 200, corpo vazio continua indeterminado.

- **`cancelar()` falhava em host cujo fuso tem offset de minuto quebrado.** `dhEvento` usava `date('c')`, mas `TSDateTimeUTC` só aceita offset com minuto zero e na faixa `-11..+12`. Em `Asia/Kolkata` (+05:30), `Asia/Kathmandu` (+05:45), `Pacific/Chatham` (+12:45) ou sob `+13:00`, a validação XSD reprovava e **todo** cancelamento falhava naquele host. Passou a usar `gmdate('c')`, que é sempre válido e representa o mesmo instante. Os exemplos de `dhEmi` no README e em `examples/` tinham o mesmo defeito latente — `dhEmi` é `TSDateTimeUTC` também — e foram corrigidos para `gmdate()`.

- **`validateChaveAcesso()` aceitava chave com quebra de linha no fim.** Em PCRE, `$` casa também antes de um `\n` final, então `/^\d{50}$/` aprovava `"1…1\n"` apesar da mensagem prometer "exatamente 50 dígitos numéricos". A chave seguia interpolada na URL, produzindo requisição malformada em vez de `InvalidArgumentException`. Corrigido com o modificador `/D`.

- **`emitir()` descartava os metadados quando a resposta não trazia `chaveAcesso`.** Dos três branches de resposta, o de `SEM_CHAVE` era o único que jogava fora `idDps`, `tipoAmbiente`, `versaoAplicativo` e `dataHoraProcessamento`, todos presentes no corpo. Sem a chave, o `idDps` é justamente o único identificador que resta para reconciliar via `consultar()->dps()`. Agora são preservados, aceitando as duas grafias (`idDps` e `idDPS`), já que essa resposta não casa com nenhum dos dois envelopes documentados.

- **`HttpException::getResponseBody()` truncava o corpo em 500 bytes**, quebrando `NfseConsulter::parseHttpError()`, que faz `json_decode()` desse valor: um envelope de erro da SEFIN maior que o corte virava JSON inválido, e as mensagens estruturadas eram substituídas por um genérico `HTTP error: N` cuja `descricao` era um fragmento de JSON quebrado. O corpo agora é guardado inteiro — a mensagem da exceção nunca o incluiu, então não há impacto em log.

- **`DanfseDataBuilder` desreferenciava nós ausentes.** `build()` validava apenas `infNFSe` e `DPS/infDPS`; a partir daí, um XML truncado fazia cada nível seguinte virar `null`, emitindo `Warning: Attempt to read property … on null` e terminando em `TypeError`. `toPdf()` tem `catch (Throwable)` e absorvia isso, mas `toHtml()` não tem catch algum, então o `TypeError` vazava para o chamador. Os grupos que o XSD declara obrigatórios (`infDPS/prest`, `prest/regTrib`, `infDPS/serv`, `serv/cServ`, `infDPS/valores`, `valores/trib`, `trib/tribMun`, `trib/totTrib`, `infNFSe/emit`, `infNFSe/valores`) passam a ser verificados na entrada, lançando `XmlParseException` que nomeia o grupo faltante. Os opcionais (`toma`, `tribFed`) seguem tolerados.

- **BREAKING — template de operação sem placeholder deixa de descartar parâmetros em silêncio.** `PrefeituraResolver::resolveOperation()` fazia `str_replace('{chave}', …)` sobre um template que não continha placeholder algum: a substituição não fazia nada, o guard de placeholder residual passava (não sobrou nenhum) e `buildUrl()` devolvia a URL base pelada. O fallback `??` para os defaults nacionais não cobre isso, porque dispara em `null`, não em `''`.

  Na prática: Americana/SP (IBGE `3501608`) declarava `""` nas **seis** operações em `storage/prefeituras.json`. `consultar()->nfse($chave)` fazia GET na URL de recepção de DPS com a chave descartada, e `cancelar()` fazia **POST** de pedido de cancelamento nesse mesmo endpoint de recepção — ambos sem erro algum. Agora, uma operação que recebe parâmetros e cujo template não tem onde colocá-los lança `InvalidArgumentException` nomeando a operação, o município, o template e o arquivo a corrigir.

  `""` continua válido para operações sem parâmetro, em que a URL base do município já é o path completo — o caso legítimo que a estrutura de dados foi feita para expressar. O dado de Americana que motivava o exemplo acima foi corrigido nesta mesma versão (ver a entrada sobre a base `/api/adn`), então hoje nenhum município do repositório depende desse guard; ele permanece como rede para os que forem adicionados.

- **BREAKING — um documento ilegível deixa de derrubar o lote inteiro de distribuição.** `DocumentoFiscal::fromArray()` usava `TipoDocumentoFiscal::from()` sobre uma chave acessada sem checagem: um item sem `TipoDocumento` lançava `TypeError`, e um valor que esta versão do SDK não conhecesse lançava `ValueError` — que **não** é `NfseException` e escapava dos catches documentados. Um `ArquivoXml` corrompido lançava `NfseException`. Em qualquer um dos três, `distribuicao()->documentos()` perdia os outros 49 documentos do lote junto com o defeituoso. Nenhum campo de `DistribuicaoNSU` é obrigatório no swagger do ADN, e o governo pode passar a emitir tipos novos a qualquer momento.

  Agora o item entra no lote com os campos afetados em `null` e o motivo em `DocumentoFiscal::$parseError`. O `nsu` é preservado em todos os cenários, para que o chamador consiga refazer a busca daquele documento em específico. Alinha o comportamento ao de `DistribuicaoResponse::fromApiResult()`, que já degradava graciosamente diante de um `StatusProcessamento` desconhecido.

  **Migração.** `DocumentoFiscal::$tipoDocumento` passou de `TipoDocumentoFiscal` para `?TipoDocumentoFiscal`: quem faz `$doc->tipoDocumento->value` direto precisa checar `$doc->parseError === null` antes (ou usar `?->`). O construtor ganhou o sétimo parâmetro opcional `$parseError` no fim — chamadas posicionais e nomeadas existentes seguem válidas.

- **BREAKING — 5xx sem rejeição estruturada da SEFIN em operação que altera estado passa a lançar `IndeterminateResultException`** (antes: `HttpException`, ou nenhuma exceção). Afeta `emitir()`, `emitirDecisaoJudicial()`, `cancelar()` e `substituir()`. Duas rotas levavam ao mesmo risco: um 5xx com JSON não-envelope (`{"message": "Internal server error"}` de proxy) era devolvido como resultado normal e virava `sucesso: false` definitivo; um 5xx com corpo ilegível (página HTML de gateway) lançava `HttpException`. Nos dois casos o contrato do SDK classifica como resposta definitiva do servidor, e o README autoriza reenviar com o mesmo `nDPS` — mas um 5xx de proxy não prova que a SEFIN deixou de processar a emissão. Risco de nota duplicada.

  Um 5xx que **traz** `erros`/`erro` preenchido continua sendo rejeição definitiva: o envelope prova que a requisição chegou à SEFIN e foi processada. Consultas seguem lançando `HttpException` em 5xx — `GET` não altera estado, então não há o que reconciliar e o erro definitivo é a informação mais útil.

  **Migração.** Quem captura `HttpException` em torno de `emitir`/`cancelar`/`substituir` para tratar falha de servidor precisa passar a capturar também `IndeterminateResultException` — e, nela, reconciliar antes de qualquer reenvio, conforme a seção de reconciliação do README. `catch (CommunicationException)` cobre o caso novo sem distinguir subtipos.

- **`"erro": []` deixa de ser classificado como rejeição.** `ProcessingMessage::fromApiResult()` descartava a chave `erro` vazia desde a 2.3.1, mas os nove pontos que decidiam entre rejeição e processamento testavam `isset($result['erro'])` por conta própria. Um corpo `{"erro": [], "chaveAcesso": "35..."}` — forma que a API realmente produz — virava `sucesso: false` com `erros: []` (nenhuma mensagem), **descartando a `chaveAcesso` de uma nota autorizada** e disparando `NfseRejected('UNKNOWN', null)`. O caller perdia a chave e ficava sem base para reconciliar. Afetava `emitir()`, `substituir()`, `cancelar()`, `consultar()->nfse()`, `->dps()`, `->eventos()` e `->danfse()`.

- **Faltavam o sombreamento e a espessura de linha do item 2.2.3.** A NT manda fundo cinza claro de 5% de densidade no cabeçalho, nos títulos de cada bloco e nos campos "Emitente da NFS-e" e "Valor Líquido da NFS-e + IBS/CBS", "para contraste", com os demais em branco — o documento saía todo branco. E as linhas divisórias dos blocos, que a NT fixa em meio ponto, estavam em `1px` (0,75pt).

- **O conteúdo dos campos usava a fonte dos rótulos.** O item 2.4 pede Arial nos títulos e labels e Microsoft Sans Serif nos conteúdos; tudo saía em Arial. A segunda fonte é da Microsoft e não pode ser embarcada, então passa a ser declarada: o Dompdf a usa quando o consumidor a registra, e cai no Helvetica quando não. Fica como divergência conhecida, dependente do ambiente — o DejaVu Sans que acompanha o Dompdf seria o fallback óbvio, mas é largo o bastante para levar o pior caso da norma à segunda página, trocando esta divergência pela do item 2.2.

- **O DANFSe não imprimia a marca d'água de NFS-e cancelada ou substituída.** Os itens 2.5.1 e 2.5.2 da NT 008 exigem marca diagonal — "CANCELADA" ou "SUBSTITUÍDA" — no documento auxiliar da nota que saiu de vigência, em Arial de no mínimo 50 pontos e cinza K35. Nada a imprimia. A informação não está no XML: `infNFSe/cStat` só descreve como a nota foi gerada, e cancelamento e substituição chegam depois, como evento separado. Por isso passa a ser escolha de quem renderiza, via `Enums\MarcaDagua` no segundo argumento de `toPdf()`/`toHtml()`.

- **"Informações Complementares" trazia só o `xInfComp`.** O item 2.4.5 define o campo como a união de dez campos espalhados pelo leiaute, cada um com rótulo próprio, na ordem da tabela e separados por ` | `. Substituição (`chSubstda`), documento de referência, obra (`cObra`), inscrição imobiliária, evento (`idAtvEvt`), documento técnico, número e item do pedido e informações da administração municipal (`xOutInf`) nunca chegavam ao papel — dados que o contribuinte declarou e o documento fiscal omitia.

- **Os totais aproximados de tributos ocupavam um bloco que a NT não prevê.** A nota 10 do item 2.4.5 os coloca dentro de "Informações Complementares", numa linha fixa e obrigatória; o template lhes dava quadro próprio, contrariando o item 2.2.4 ("a disposição de campos obrigatoriamente obedecer ao disposto no respectivo anexo"). Os valores também passam a ser lidos de `vTotTrib` quando a NFS-e reporta montantes em vez de percentuais — a mesma nota admite os dois, e só o ramo percentual era tratado.

- **O bloco "VALOR TOTAL DA NFS-e" tinha cinco células numa tabela de quatro colunas.** A quinta transbordava para fora da moldura e arrastava o rodapé do documento junto. O bloco passa a ter o desenho de duas linhas do Anexo I. Na mesma correção, "Total das Retenções (ISSQN / Federais)" volta a ser o campo único que o item 2.1.11 define (`vTotalRet`, que o fisco já soma; recalculado apenas quando ausente, que é `minOccurs=0`) — estava dividido em dois. Saíram do bloco "ISSQN Retido" e "PIS/COFINS - Débito Apuração Própria", que a NT não põe ali: o primeiro está no bloco de tributação municipal e o segundo no federal.

- **O canto direito do cabeçalho não trazia nenhum dos três campos do item 2.4.3.** Município do emitente (`xLocEmi` + UF, 8 pontos), ambiente gerador e tipo de ambiente (6 pontos). O ambiente gerador aparecia no centro, onde não é o lugar dele, e o tipo de ambiente não era impresso. A linha do município é suprimida quando o item do código de tributação nacional é 99, como a própria tabela do item 2.4.5 determina.

- **Uma NFS-e cancelada em homologação saía com duas marcas d'água sobrepostas.** A de "HOMOLOGAÇÃO" não vinha da NT — que sinaliza esse ambiente pela expressão "NFS-e SEM VALIDADE JURÍDICA" no cabeçalho (item 2.4.3) — e ainda esbarrava no item 2.1, que proíbe imprimir o que não consta do arquivo da NFS-e. Removida.

- **O quadro de texto livre cortava no meio de uma linha e a linha de totais era desenhada por cima.** O teto de 44pt não era múltiplo da entrelinha, e a linha fixa de totais aproximados, sendo irmã do texto na mesma célula, era sobreposta pelo que transbordava — exatamente o que a nota 10 quer evitar ao mandar que o corte seja "sem prejuízo" dela. Os dois quadros de texto livre passam a crescer sem teto, como o item 2.3.1 prevê, e a linha de totais ganhou célula própria.

- **`Formatter::limit()` podia devolver só o rótulo no lugar do campo inteiro.** O recuo até o último espaço, que existe para não partir palavra ao meio, não tinha piso: num texto quase sem espaços — uma chave de acesso, um código longo, um rótulo seguido de dado contínuo — o único espaço podia estar no começo, e um campo de 1500 caracteres saía como `Inf. Cont.:...`, 14 caracteres. O recuo agora só vale se preservar 90% do limite.

- **As margens do formulário estavam acima do máximo da NT.** O item 2.2.2 fixa entre 0,15 cm e 0,20 cm em cada lateral, inclusive superior e inferior; estavam em 0,247 cm. Corrigidas para 0,176 cm — e eram justamente esses pontos que faltavam para o pior caso da norma caber na página única do item 2.2.

- **O código da NBS era impresso dentro de "Informações Complementares".** O item 2.4.5 o declara campo do bloco "Serviço Prestado", ao lado do código de tributação. Movido, e na mesma correção o local da prestação passa a concatenar município, UF e país no campo único que a NT prescreve.

### Added

- **`NfsenClient::for()` aceita `timeout:`.** O timeout vinha sempre de `config('nfsen.timeout')`, e quem precisava de um cliente de vida curta com timeout próprio tinha de usar `forStandalone()`, repetindo à mão o que `for()` lê da configuração e perdendo o leiaute configurado, já que `forStandalone()` assume `Leiaute::V101`. Com o leiaute `v1.02` isso punha os dois clientes de uma mesma nota em ambientes diferentes da SEFIN. `for()` ganha `?int $timeout = null` no fim da lista: `null` segue a configuração, como antes; um número vale só para aquele cliente.

- **`XsdValidationException`: a reprovação pelo XSD deixa de ser uma `NfseException` genérica.** `XsdValidator::validate()` lançava `NfseException('XML inválido: …')`, indistinguível de falha de compressão, de certificado sem CNPJ ou de um 4xx sem envelope senão pelo prefixo da mensagem, e o campo recusado só saía do texto em inglês do libxml. A exceção nova estende `NfseException` e mantém a mensagem, então `catch` e logs existentes não mudam. O contrato dela é o que quem a captura repete ao operador: o documento foi montado e recusado localmente, antes de assinar e de qualquer requisição; nada foi enviado; a mesma chamada com os mesmos dados falha igual. Vale para a DPS e para o `pedRegEvento`. "Schema XSD não encontrado" e "falha ao carregar documento" seguem `NfseException`: são defeito do SDK ou do ambiente, não do dado.

  `violations` traz uma `XsdViolation` por recusa, com `element`, `attribute`, `path`, `kind`, `constraint`, `value` e `message`. O `path` é o caminho desde a raiz (`DPS/infDPS/toma/end/xCpl`), porque o nome sozinho é ambíguo — `xCpl`, `xLgr`, `xBairro` e `xNome` existem no prestador, no tomador e no intermediário. Irmãos de mesmo nome levam a posição (`docDedRed[2]`) e atributo vem como `@Id`. `kind` é o enum `XsdViolationKind` (`Pattern`, `Length`, `MinLength`, `MaxLength`, `Enumeration`, `MissingElement`, `UnexpectedElement`, `Other`), tirado do código numérico do erro; do texto do libxml saem só `constraint` e a distinção entre `MissingElement` e `UnexpectedElement`, que dividem o mesmo código. `value` é lido do próprio documento.

  O `LibXMLError` não traz o nó, só a linha — e o XML do SDK sai numa linha só. Quando o schema reprova, o validador revalida uma cópia com um elemento por linha e situa cada erro pela linha. O documento aprovado não passa por isso: a validação dele é a de antes. Acima de 65 534 linhas o libxml para de contar; a recusa que cair ali fica fora de `violations` e segue na mensagem, em vez de apontar o campo errado.

- **Distribuição em nome de pessoa física: `cpfConsulta`.** `distribuicao()->documentos()` e `documento()` ganham o terceiro parâmetro `$cpfConsulta`, que o manual das APIs do ADN v1.1, de 03/11/2026, descreve para a consulta mediante procuração. Com ele o SDK não envia o CNPJ do certificado. Os dois parâmetros juntos lançam `InvalidArgumentException` antes de qualquer requisição, porque o ADN os rejeita com `E2244`. `DistribuicaoResponse` ganha `$tipoConsulta`, o `TipoConsulta` da resposta como veio (`InscricaoCertificado`, `CnpjBase` ou `Procuracao`, segundo o manual), `null` quando ausente.

  **BREAKING para quem implementa `DistributesNfse`:** as assinaturas de `documentos()` e `documento()` ganharam o parâmetro.

  A fonte é só o manual, agora em `storage/schemes/`. O swagger embutido do ADN não traz o parâmetro nem a propriedade, a documentação viva exige certificado de cliente, e nada foi exercitado contra o ADN.

- **Leiaute da NT 009, escolhido por configuração.** *(Depois renomeado para `v1.02`: ver a primeira entrada de "Changed".)* A NT 009 v1.01 reorganiza a DPS — `finNFSe`, `indDest` e `dest` sobem para `infDPS`, `xDescServ` vai para o fim de `cServ`, `CST` e `cClassTrib` saem de `gIBSCBS`, `vDedRed` vira `vAjusteBC` — e o pacote que a Produção Restrita publica (`esquemas-xsd-producao-restrita-20261124.zip`) recusa a DPS que o SDK monta, assim como a Produção recusa a nova. Os dois leiautes se declaram `1.01`, então a escolha vem de fora: `Enums\Leiaute` (`V101`, padrão, e `Nt009`), lido de `NFSE_LEIAUTE` ou passado em `NfsenClient::for(leiaute:)` e `forStandalone(leiaute:)`. **O padrão não muda um byte do XML enviado** — dois XMLs de referência em `tests/fixtures/dps/` travam isso. A mesma entrada serve aos dois; no leiaute novo, `finNFSe` e `indDest` saem como `0` quando a DPS não traz o grupo `IBSCBS`, `gIBSCBS` é sempre emitido (vazio se só `CST` e `cClassTrib` foram informados) e `vDedRed.pDR`/`vDR` saem como `vAjusteBC/pAjusteBCISSQN`/`vAjusteBCISSQN`. Quatro grupos cuja forma mudou são recusados com `InvalidDpsArgument` antes do envio: `serv/comExt`, `IBSCBS/imovel`, `IBSCBS/valores/gReeRepRes` e `valores/vDedRed/documentos`. O XSD novo fica em `storage/schemes/nt009/`, cópia do pacote salvo as quatro divergências que `tiposSimples_v1.01.xsd` já carrega. Para classificação sem tributação a declarar (`ind_gIBSCBS = 0` na Tabela CST e Classificação Tributária; a NT cita os CST 400, 410 e 820 em particular), o leiaute novo proíbe `cIndOp` e `gIBSCBS` (regras 694 e 782 do Anexo VI v1.04.01): `IBSCBS::$cIndOp` passa a aceitar `null` (chave opcional no array) e, sem ele, o SDK omite os dois no leiaute novo e recusa a DPS no de produção, que o exige. Quem lê `$ibscbs->cIndOp` passa a receber `?string`. Fora desta entrega: Simples Nacional e notas de ajuste, que a NT descreve e o XSD de 24/11 não traz. Quem passa `schemasPath` próprio a `forStandalone()` precisa do subdiretório `nt009/` dentro dele; para que a falta apareça com clareza, a mensagem de `XsdValidator` passa a dizer onde procurou: `Schema XSD não encontrado: 'DPS_v1.01.xsd' em '<diretório>'.` **Nada foi exercitado contra a SEFIN**: a validação é a do XSD.

- **O DANFSe lê a NFS-e do leiaute da NT 009.** Sem configuração: cada valor é procurado na posição nova e, se ausente, na antiga. Duas somas ganham parcelas inferidas da NT 009, porque a NT 008 só nomeia as tags antigas: "Total deduções/reduções" soma `vAjusteBCISSQN + vCalcAjusteBCISSQN` (regra 57 do Anexo VI) e deixa `vCalcAjusteBCIBSCBS` de fora, para não contar duas vezes os documentos que reduzem as duas bases; "Exclusões e reduções da base de cálculo" troca `vCalcReeRepRes` por `vCalcAjusteBCIBSCBS` ou `vCalcAjusteBCLocImoveis` (item 2.3). `Insc. Imob.` de uma NFS-e com o `imovel` novo sai com traço.

- **`solicitarAnaliseFiscalCancelamento()` — o caminho que resta quando o prazo do município expirou.** Passado o prazo de cancelamento direto, a SEFIN rejeita `cancelar()` com `E0822` e a NFS-e só sai de circulação por análise fiscal: o evento `e101103` (`TE101103` em `tiposEventos_v1.01.xsd`), mesmo `POST /nfse/{chave}/eventos` e mesma estrutura do `e101101` — muda o texto de `xDesc`, fixado por enumeração no XSD, e o sufixo do Id do pedido. Era o único fluxo do portal nacional sem equivalente aqui. Sucesso significa **pedido registrado**, não nota cancelada: dispara o novo evento `NfseFiscalAnalysisRequested`, nunca `NfseCancelled`, porque a nota segue válida até o fisco decidir.

- **`consultar()->situacaoCancelamento()` — em que ponto está a análise fiscal, numa chamada.** Enquanto a prefeitura analisa, não há nada na nota que revele isso: `TStat` segue `100` (Gerada) do começo ao fim. O estado existe só nos eventos vinculados à chave — o pedido (101103) e seu desfecho (105104 deferido, 105105 indeferido) —, e obtê-lo exigia do consumidor três consultas à SEFIN, uma por tipo, ou percorrer o lote do ADN à mão. O método lê `GET /NFSe/{ChaveAcesso}/Eventos` do ADN e devolve o novo enum `SituacaoCancelamento` (`SemPedido`, `EmAnalise`, `Deferido`, `Indeferido`). Vence o evento de maior NSU, e não a posição no lote: o ADN não promete ordem, e um pedido novo depois de um indeferimento reabre a análise. Rejeição do ADN lança `NfseException` em vez de virar `SemPedido` — consulta que falhou não é nota sem pendência.

- **`raw` em `NfseResponse`, `EventsResponse` e `DistribuicaoResponse` — o corpo decodificado deixa de ser descartado.** O consumidor não tinha caminho público para ler a resposta que a normalização não interpretou: o corpo só escapava por exceção (`HttpException::getResponseBody()`, `IndeterminateResultException`), e na rejeição morria dentro de `NfseHttpClient::request()`, que devolve apenas o array já decodificado. Diagnosticar uma rejeição fora do contrato exigia reflexão sobre classes `final readonly` em produção — foi o que o time consumidor precisou fazer para descobrir o `E0822` acima. O campo é preenchido em sucesso e em rejeição, e completa o que `FORMATO_DESCONHECIDO` só resolve para a mensagem: se a SEFIN renomear a chave de topo do envelope, `hasApiError()` devolve `false` e `raw` passa a ser a única evidência. `DanfseResponse` fica de fora — o corpo dela é o PDF binário, já exposto em `pdf`.

- `ProcessingMessage::FORMATO_DESCONHECIDO` — mensagem sem nenhuma chave conhecida deixa de chegar inteiramente nula. `codigo` recebe a constante e `complemento` carrega o item original em JSON, que `NfseRejected` expõe em `correcao`. Sem isso, um formato novo da SEFIN é indistinguível de uma resposta sem conteúdo — foi o sintoma que escondeu o `E0822` acima.

- `Enums\EventoCancelamento` — os eventos que `pedRegEvento` aceita para retirar uma NFS-e de circulação (`Cancelamento`, `SolicitacaoAnaliseFiscal`), com a tag do elemento e o `xDesc` que o XSD enumera para cada um.

- `Enums\SituacaoCancelamento` — situação da análise fiscal, deduzida dos eventos da nota.

- `Events\NfseFiscalAnalysisRequested` — pedido de análise fiscal registrado; carrega `chave`.

- `IndeterminateResultException::fromServerError()` — 5xx sem rejeição estruturada da SEFIN. Sem `phase`: nenhuma fase de transporte falhou, a resposta chegou inteira; o que falta é evidência sobre o processamento.
- `ProcessingMessage::hasApiError()` — critério único de "a resposta traz erro da SEFIN". Classificação e extração de mensagens agora derivam da mesma regra interna, o que impede a divergência acima de voltar. Também resolve o caso `{"erros": [], "erro": {...}}`, em que o plural vazio escondia o singular preenchido.

- `Enums\MarcaDagua` — marca d'água dos itens 2.5.1 e 2.5.2 (`Cancelada`, `Substituida`), com `texto()` devolvendo o que vai impresso. Aceita como segundo argumento de `RendersDanfse::toPdf()`/`toHtml()` e de `BuildsDanfseData::build()`; omitir imprime o DANFSe sem marca, como nota vigente.
- `NfseData::$municipioEmitente` — campo "MUNICÍPIO" do quadro de identificação (`xLocEmi` + UF). String vazia quando a NT manda não exibir (item 99 do código de tributação nacional), distinta do `-` que marca campo sem dado.
- `NfseData::$marcaDagua` — a marca escolhida para aquele documento, ou `null`.
- `DanfseTotaisTributos::linhaNt008()` — a linha fixa da nota 10, com o texto e a pontuação transcritos da nota.
- `DanfseTributacaoFederal::$exibePisCofins` — nota 6 do item 2.4.5: a linha de PIS/COFINS só é impressa para competência até o fim do ano-calendário de 2026. Default `true`, para quem monta o DTO à mão.
- `DanfseTributacaoMunicipal::$sujeitaAoIssqn` — `false` reduz o bloco à frase do item 2.3.1, "TRIBUTAÇÃO MUNICIPAL (ISSQN) - OPERAÇÃO NÃO SUJEITA AO ISSQN". Só `tribISSQN = 4` (Não Incidência) chega assim: imunidade e exportação de serviço também não recolhem o imposto, mas a NT reserva campo no bloco para cada uma — "Tipo de Imunidade do ISSQN" para a primeira e o país de `cPaisResult` dentro de "Município / UF / País da Incidência" para a segunda —, e colapsá-las apagaria o dado que as distingue. Default `true`.
- `Formatter::percent()` — percentual com vírgula decimal, preservando as casas que o XML trouxe.

### Changed

- **BREAKING (só para quem implementa as portas) — `CancelsNfse` e `ConsultsNfse` ganharam um método cada:** `solicitarAnaliseFiscalCancelamento()` e `situacaoCancelamento()`. Nenhum uso público muda; quebra apenas implementações próprias das interfaces, que precisam declarar os métodos novos. `NfseConsulter` — marcada `@internal`, construída só pelo `NfsenClient` — passou a receber a porta `DistributesNfse` como sexto parâmetro do construtor, porque a situação da análise fiscal vem do endpoint de eventos do ADN.

- **O pacote dist encolhe pela metade (2,6 MB → 1,2 MB).** Entram no `export-ignore` do `.gitattributes`: o PDF de referência da NT 008 (`storage/danfse/nt-008-se-cgnfse-danfse-20260505.pdf`, ~46% do archive), o script `tools/extract-nt008.py`, o `phpstan-examples.neon` (cujo alvo `examples/` já era excluído) e os XSDs do leiaute v1.00 (~200 KB), que nenhum código do SDK valida — o runtime usa `DPS_v1.01.xsd` e `pedRegEvento_v1.01.xsd`, cujos imports são todos v1.01. Os swaggers e os XSDs v1.01 seguem no pacote: os comentários do código os citam como fonte do contrato, e `XsdValidator` é `@api` sobre eles; os assets do DANFSE (`template.php`, `template.css`, `logo-nfse.png`) também. Tudo segue no repositório como referência.

- **A descrição do Packagist deixa de esconder o modo standalone.** `composer.json` dizia "Pacote Laravel para emissão de NFSe Nacional" enquanto o README vende `forStandalone()` como caminho de primeira classe — quem procurava um SDK framework-free descartava o pacote pela descrição. Agora: "SDK PHP para emissão de NFS-e Nacional — Laravel ou standalone (sem framework)", com `standalone` e `sdk` nas keywords.

- **BREAKING — `NfseData::$tomador` passou de `DanfseParticipante` para `?DanfseParticipante`.** A nota 2 do item 2.4.5 manda reduzir o bloco a uma única frase quando a NFS-e não traz tomador — "TOMADOR/ADQUIRENTE DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e" —, e o DANFSe desenhava o bloco inteiro com oito traços, o que afirma que os campos existem e vieram vazios. `intermediario` e `destinatario` já eram anuláveis e já colapsavam assim; o tomador passa a seguir o mesmo padrão, em vez de ganhar um sinalizador à parte para o mesmo problema.

  **Migração.** Quem lê `$data->tomador->nome` sem checar nulo quebra numa NFS-e sem `infDPS/toma` — use `?->` ou teste `=== null` antes. O bloco colapsado devolve 1,42 cm de altura aos quadros "Descrição do Serviço" e "Informações Complementares", que é o destino que o item 2.3.1 dá ao espaço liberado.

- **BREAKING — `Enums\TipoEvento`: os 18 casos foram renomeados, sem exceção.** Os nomes anteriores foram atribuídos por posição sobre a lista numérica do swagger, sem conferir a documentação de cada elemento `eNNNNNN` em `storage/schemes/tiposEventos_v1.01.xsd`, e ficaram deslocados em relação ao evento real. Como o valor inteiro de cada caso nunca mudou, o defeito era silencioso: `consultar()->eventos()` montava a URL com um código válido, porém de outro evento, e devolvia o documento errado sem erro. Os códigos permanecem idênticos — apenas os nomes mudam.

  | Antes | Código | Agora |
  |---|---|---|
  | `CancelamentoPorIniciativaPrestador` | 101101 | `Cancelamento` |
  | `CancelamentoPorIniciativaFisco` | 101103 | `SolicitacaoCancelamentoAnaliseFiscal` |
  | `CancelamentoPorDecisaoJudicial` | 105102 | `CancelamentoPorSubstituicao` |
  | `CancelamentoPorDecisaoAdministrativa` | 105104 | `CancelamentoDeferidoAnaliseFiscal` |
  | `CancelamentoPorOficio` | 105105 | `CancelamentoIndeferidoAnaliseFiscal` |
  | `AnaliseParaCancelamento` | 202201 | `ConfirmacaoPrestador` |
  | `AnaliseParaCancelamentoDecisaoJudicial` | 202205 | `RejeicaoPrestador` |
  | `SolicitacaoCancelamento` | 203202 | `ConfirmacaoTomador` |
  | `SolicitacaoCancelamentoDecisaoJudicial` | 203206 | `RejeicaoTomador` |
  | `RejeicaoCancelamento` | 204203 | `ConfirmacaoIntermediario` |
  | `RejeicaoCancelamentoDecisaoJudicial` | 204207 | `RejeicaoIntermediario` |
  | `ConclusaoCancelamento` | 205204 | `ConfirmacaoTacita` |
  | `ConclusaoCancelamentoDecisaoJudicial` | 205208 | `AnulacaoRejeicao` |
  | `SubstituicaoPorIniciativaPrestador` | 305101 | `CancelamentoPorOficio` |
  | `SubstituicaoPorIniciativaFisco` | 305102 | `BloqueioPorOficio` |
  | `SubstituicaoPorOficio` | 305103 | `DesbloqueioPorOficio` |
  | `BloqueioNfse` | 467201 | `InclusaoNfseDan` |
  | `TravamentoNfse` | 907201 | `TributosNfseRecolhidos` |

  **Migração.** Não há camada de compatibilidade: `CancelamentoPorOficio` existe nos dois esquemas apontando para códigos diferentes (105105 antes, 305101 agora), então um alias depreciado mudaria o significado desse nome em silêncio — exatamente a falha que a correção elimina. Migre por **código**, não por nome: localize o valor inteiro que seu código usava hoje na coluna do meio e adote o nome da coluna da direita. Quem passava `int` direto (`eventos($chave, 105102)`) não é afetado.

  `Cancelamento` (101101) segue como default de `consultar()->eventos()` — só o nome mudou.

- `TipoEvento` passou a compartilhar o vocabulário de `TipoEventoDistribuicao`: os mesmos eventos, vistos pelos canais de consulta e de distribuição, agora têm o mesmo nome nos dois enums.

- **BREAKING — `detect_not_delivered` deixou de existir; a detecção é sempre feita.** Somem a chave de `config/nfsen.php`, a variável `NFSE_DETECT_NOT_DELIVERED` e o parâmetro `$detectNotDelivered` de `NfsenClient::forStandalone()` e de `NfseHttpClient`. `TransportFailureClassifier::classify()` perdeu o segundo argumento.

  A flag existia para não alterar catches escritos antes da 2.6.0, mas o que ela desligava é a classificação **correta**: com ela em `false`, uma falha de DNS, TCP ou TLS — em que nenhum byte chegou à SEFIN — era relatada como `IndeterminateResultException`, cujo contrato obriga o chamador a reconciliar antes de reenviar. Trabalho e latência a mais para um caso em que o reenvio direto é comprovadamente seguro.

  A classificação segue exigindo evidência inequívoca (errno do cURL 6, 7, 35, 58, 60); qualquer ambiguidade, incluindo todo timeout, permanece indeterminada.

  **Migração.** Remova a chave e a variável. Quem já capturava `CommunicationException` não precisa de nada. Quem só capturava `IndeterminateResultException` passa a ver `RequestNotDeliveredException` escapar em falhas pré-envio — capture-a, ou capture a base `CommunicationException`.

- **BREAKING — a flag do auto-render virou `auto_danfse`, de primeiro nível.** O bloco `danfse` de `config/nfsen.php` some: no lugar de `danfse.enabled`, com `NFSE_DANFSE_AUTO`, fica `auto_danfse`, com `NFSE_AUTO_DANFSE`. O default segue `false`, e a chave ausente — caso de todo config publicado antes desta versão — também.

  `NfsenClient::isDanfseEnabled()` foi removido junto — era um método público cujo corpo virou um cast, e cada caminho o faz por conta própria agora.

  A checagem estrita `=== true` deu lugar a esse cast, o que corta dos dois lados. Ganha-se `1` e `'1'` sendo tratados como ligado, em vez de descartados em silêncio — o caso de quem alimenta a config de banco ou de painel. Perde-se a proteção contra o inverso: vindas de fonte que não tipa bool, as strings `'false'`, `'off'` e `'no'` são **verdadeiras** em PHP e ligam o auto-render. Quem não usa `env()` deve converter antes de escrever na config.

  Vale lembrar o custo de ligar: cerca de 300 ms e 15 KB por nota, em `emitir()`, `emitirDecisaoJudicial()`, `substituir()` e `consultar()->nfse()`. `$client->danfse()->toPdf($xml)` está sempre disponível, com a flag ou sem ela.

  **Migração.** Troque `NFSE_DANFSE_AUTO` por `NFSE_AUTO_DANFSE` e, se publicou o config, o bloco `danfse` pela chave `auto_danfse`.

- **BREAKING — o DANFSe deixou de ser customizável.** Saem `Danfse\DanfseConfig`, `Danfse\MunicipalityBranding`, `Danfse\LogoLoader`, o trait `Danfse\Concerns\ValidatesArrayShape`, o argumento de `NfsenClient::danfse()` e as chaves `logo_path`, `logo_data_uri` e `municipality` da configuração, com as variáveis `NFSE_DANFSE_LOGO_PATH`, `NFSE_DANFSE_LOGO_DATA_URI` e `NFSE_DANFSE_MUN_*`. O bloco `danfse` de `config/nfsen.php` fica só com `enabled`, e o parâmetro `$danfse` de `for()`/`forStandalone()` passa de `array|false|null` para `bool` — ele só liga e desliga o auto-render.

  A NT 008 descreve o documento campo a campo e não deixa nada à escolha do emissor. O item 2.2.4 obriga a seguir o Anexo I; o item 2.1 proíbe imprimir o que não consta do arquivo da NFS-e; os itens 2.3.1 a 2.3.3 listam as únicas alterações permitidas, todas supressões de blocos vazios. Havia dois pontos de entrada para conteúdo arbitrário, ambos no cabeçalho:

  **Identificação da prefeitura** (`MunicipalityBranding`) substituía o quadro que o item 2.4.3 reserva ao município do emitente, ao ambiente gerador e ao tipo de ambiente — os três campos deixavam de ser impressos. A NT não esqueceu o caso: dados adicionais do município têm lugar reservado dentro de "Informações Complementares" (`xOutInf`), que passou a ser impresso nesta mesma versão.

  **Logomarca** (`logo_path`/`logo_data_uri`) trocava por qualquer imagem o quadro que o item 2.4.3 dá à logomarca **da NFS-e**, indicando inclusive o arquivo oficial em gov.br; `logo_path: false` a suprimia por completo. Ela agora vem sempre de `storage/danfse/logo-nfse.png`, embarcado no pacote. A NT não reserva quadro para marca do emitente em lugar nenhum do documento.

  Os dois eram herança do port de `andrevabo/danfse-nacional`, anterior à NT 008 — de quando cada município tinha layout próprio e o DANFSe vinha da API do ADN, sobrestada em 01/07/2026.

  **Migração.** Remova as chaves e as variáveis de ambiente; `danfse(['logo_path' => …])` vira `danfse()`. `for(danfse: [...])` vira `for(danfse: true)`; `for(danfse: false)` e `forStandalone(danfse: false)` seguem funcionando com o mesmo significado.

- **BREAKING — `DanfseTotais`: `$issqnRetido`, `$retencoesFederais` e `$pisCofins` deram lugar a `$totalRetencoes`.** O item 2.1.11 define um campo só para o bloco de totais, e os outros dois valores já têm lugar próprio: o ISSQN retido no bloco de tributação municipal (`tribMun->retencaoIssqn` e `->issqnApurado`) e o PIS/COFINS de apuração própria no federal (`tribFed->pis` e `->cofins`). Nenhuma informação se perdeu do documento.

- **BREAKING — `NfseData` ganhou `$municipioEmitente` entre `$ambienteGerador` e `$emitente`.** Quem constrói o DTO por argumentos posicionais precisa ajustar; por argumentos nomeados, basta acrescentar o campo.

- **`informacoesComplementares` volta ao limite da NT.** Era cortado em 1000 caracteres, escolha do SDK para forçar a página única do item 2.2; passa a usar os 1997 da própria norma, com reticências acima disso, num campo de 2000. Cortar metade do campo era decidir por conta própria o que o contribuinte declarou. A página única passou a ser sustentada pelo layout — margens do item 2.2.2 e entrelinha —, verificada a cada execução por teste que renderiza o PDF e conta as páginas no pior caso da norma.

### Notas

- Os caminhos de Americana/SP (`3501608`) para consulta e cancelamento **não são confirmados pela prefeitura**, que não publica contrato. Após a separação de base e path descrita acima, essas operações passam a herdar os caminhos nacionais sob `/api/adn` — inferência a partir do prefixo, não verificação. Caminho divergente resulta em 404, não em requisição silenciosamente dirigida ao recurso errado. Só a emissão é comprovadamente correta, e a URL dela não mudou.
- 467201 e 907201 não constam em nenhum XSD — existem apenas no swagger da SEFIN Nacional. Seus nomes derivam da correspondência posicional com as duas últimas entradas de `TipoEventoDistribuicao`, cujas 16 primeiras conferem com o XSD elemento a elemento. Os 16 códigos documentados no XSD são verificados por teste.

## [2.7.0] - 2026-07-21

Fecha o ciclo da reconciliação: o cancelamento indeterminado passa a ter os mesmos três desfechos ancorados em evidência que a emissão já tinha desde a 2.5.0 — registrou, comprovadamente não registrou, inconclusivo.

### Added

- `EventsResponse::EVENT_NOT_FOUND` — código de erro dedicado retornado em `erros[0]->codigo` quando `consultar()->eventos()` recebe HTTP 404 da SEFIN (evento comprovadamente inexistente, distinto de erro transitório). Erros originais da SEFIN, se presentes no corpo do 404, são preservados a partir de `erros[1]` — mesma convenção de `NfseResponse::DPS_NOT_FOUND`. Na reconciliação de cancelamento, `EVENT_NOT_FOUND` é a prova de que o cancelamento não registrou e o reenvio é seguro; qualquer outro `sucesso: false` permanece inconclusivo.
- `IndeterminateResultException::fromMissingResponseField()` — 2xx com JSON válido porém sem o campo obrigatório da operação.
- `ExecutesNfseRequests::executeRaw()` ganhou o parâmetro opcional `$requiredField`: um 2xx cujo corpo não traga o campo como string não-vazia lança `IndeterminateResultException` de dentro do pipeline, disparando `NfseFailed` (nunca `NfseQueried`). Porta interna — ver nota de `@internal` abaixo.

### Changed

- **`consultar()->eventos()` com HTTP 404** retorna `sucesso: false` com `EVENT_NOT_FOUND` em `erros[0]` — antes o 404 sem corpo estruturado lançava `HttpException`, e com corpo estruturado virava um `sucesso: false` genérico, indistinguível de erro transitório.
- **`ExecutesNfseRequests` marcado `@internal`** e **`ExecutesNfseRequests::execute()` removido** — `consultar()->eventos()` passou a usar `executeRaw()` (precisa do status para distinguir o 404), único consumidor restante do método. A interface é porta de wiring, construída apenas pelo `NfsenClient`: só afeta quem a implementa por conta própria; nenhum uso público muda.
- **HTTP 404 sem corpo de erro não dispara mais `NfseQueried`** em `consultar()->dps()` e `consultar()->eventos()` — o recurso não existe, então não é consulta bem-sucedida (nem rejeição da SEFIN, que continua disparando `NfseRejected` quando o 404 traz `erros`/`erro`). `NfseRequested` continua sendo disparado. Listeners que contavam consultas bem-sucedidas deixam de contar 404s.
- **`consultar()->eventos()` com 2xx sem `eventoXmlGZipB64`** (ex.: corpo `{}`) agora lança `IndeterminateResultException` — antes retornava `sucesso: true` com `xml: null`. 404 é o sinal canônico de ausência; 200 sem o campo obrigatório é anomalia ininterpretável, e a régua da 2.5.0/2.6.0 é "classificação exige certeza, viés para indeterminado". Quem tratava `xml: null` como "sem evento" deve migrar para o branch `EVENT_NOT_FOUND`. Nesse caminho os listeners observam `NfseRequested` → `NfseFailed`, como já acontece com 2xx de corpo ilegível.

## [2.6.0] - 2026-07-20

Separa "não entregue" de "indeterminado": falhas de DNS, conexão TCP e handshake TLS acontecem antes de qualquer byte HTTP ser enviado — a requisição comprovadamente não chegou à SEFIN, e o retry direto é seguro sem reconciliação. Opt-in para não quebrar catches da 2.5.0.

### Added

- `Exceptions\CommunicationException` — base abstrata das falhas de comunicação. `IndeterminateResultException` agora a estende (antes estendia `NfseException` diretamente; `instanceof NfseException` continua valendo). `catch (CommunicationException)` cobre os dois subtipos e equivale a tratar tudo como indeterminado — sempre seguro.
- `Exceptions\RequestNotDeliveredException` — a requisição comprovadamente nunca foi entregue (`phase`: `dns`|`connect`|`tls`); a operação não foi processada e o reenvio direto é seguro. Lançada **apenas** com `detectNotDelivered: true`.
- Flag `detectNotDelivered` (default `false`): parâmetro em `NfsenClient::forStandalone()`, chave `detect_not_delivered` / env `NFSE_DETECT_NOT_DELIVERED` no config Laravel. Com `false`, o comportamento é idêntico ao da 2.5.0 (toda falha de comunicação lança `IndeterminateResultException`).
- `Support\TransportFailureClassifier` — a decisão entregue/não-entregue usa apenas o errno do cURL extraído do handler context do Guzzle (nunca texto de mensagem, que varia entre versões do libcurl). Regra: certeza obrigatória, viés para indeterminado — `RequestNotDeliveredException` só com errno 6/7/35/58/60; errno ausente, ambíguo ou desconhecido classifica como indeterminado (mantendo a `phase` informacional do sniffing legado como diagnóstico). cURL 28 (timeout) é **sempre** indeterminado: em conexão keep-alive reutilizada o cURL zera os timers de connect (curl issue #2703), então timeout de connect não é provável.
- `IndeterminateResultException::fromTransportFailureWithPhase()` — variante com fase explícita derivada do errno.

### Notas

- Com `detectNotDelivered: true`, um timeout de connect (cURL 28) reporta `phase: 'read'` (errno não prova a fase de timeouts); com a flag desativada, mantém a fase legada `'connect'` sniffada da mensagem. `phase` é diagnóstico — não a use para decidir retry.
- A classificação vale para todas as operações HTTP do SDK (emissão, cancelamento, substituição, consultas, distribuição).

## [2.5.0] - 2026-07-20

Suporte a reconciliação de resultado indeterminado: permite descobrir o estado real de uma DPS após falha de comunicação antes de qualquer retry, eliminando o risco de dupla emissão.

### Added

- `Support\DpsId::generate()` — builder público do identificador de 45 posições da DPS (`TSIdDPS`), fonte única da regra fiscal de formação do ID. `Xml\DpsBuilder` passou a delegar para ele. Valida o retorno contra o padrão `DPS[0-9]{42}` e lança `InvalidDpsArgument` em entrada inválida — inclusive quando CNPJ e CPF são ambos `null` (inscrição zerada silenciosa seria um ID fiscalmente inválido; o caso legítimo de prestador estrangeiro com NIF/cNaoNIF requer `allowEmptyInscricao: true`).
- `Exceptions\IndeterminateResultException` — lançada quando o SDK não consegue obter uma resposta completa e legível em qualquer caminho HTTP (`post`, `get`, `getBytes`, `getResponse`, `head`). Cobre três situações: falha antes de qualquer resposta (timeout, DNS, conexão recusada, TLS), falha no meio da transferência (conexão resetada, corpo truncado — cURL 18/56/92) e resposta 2xx com corpo ilegível (JSON inválido ou vazio). Propriedade `phase` (`connect`|`dns`|`read`|`tls`|`transfer`|`body`|`null`) indica a fase da falha quando detectável. Contrato: capturá-la significa que a SEFIN pode ou não ter processado a requisição — **nunca faça retry cego**; reconcilie via `DpsId::generate()` + `consultar()->dps($id)` antes; qualquer outra exceção ou resposta é definitiva.
- `NfseResponse::DPS_NOT_FOUND` — código de erro dedicado retornado em `erros[0]->codigo` quando `consultar()->dps($id)` recebe HTTP 404 da SEFIN (DPS comprovadamente inexistente, distinto de erro transitório). Erros originais da SEFIN, se presentes, são preservados a partir de `erros[1]`.
- `ExecutesNfseRequests::executeRaw()` — retorna a resposta HTTP crua (status + JSON + corpo) para consultas que precisam distinguir status; lança `HttpException` para status inesperado (≠ 200/201/404) sem corpo de erro estruturado.
- Dependência explícita de `guzzlehttp/guzzle` (já era transitiva via `illuminate/http`) — o SDK agora captura `TransferException` do Guzzle diretamente para cobrir versões do Laravel que não a envelopam.

### Changed

- **`consultar()->verificarDps()`** retorna `false` **apenas em HTTP 404**. Qualquer outro status ≠ 200 (401, 403, 429, redirect…) agora lança `HttpException` — antes retornava `false`, o que podia ser lido como "DPS não existe" e induzir dupla emissão. O throw acontece dentro do pipeline de eventos, disparando `NfseFailed` (paridade com 5xx). Falha de transporte lança `IndeterminateResultException`.
- **Falhas de conexão** que antes vazavam como `Illuminate\Http\Client\ConnectionException` crua (ou `RequestException`/`TransferException`, conforme a versão do Laravel) agora chegam ao integrador como `IndeterminateResultException` (exceção original em `getPrevious()`). Quem capturava `ConnectionException` diretamente deve migrar o catch.
- **Respostas 2xx com corpo ilegível** (JSON inválido, vazio ou escalar) em `post`/`get`/`getResponse` agora lançam `IndeterminateResultException` — antes viravam array vazio e podiam propagar como falso sucesso (ex.: `consultar()->dps()` reconciliando contra um 200 de load balancer com página HTML retornava `sucesso: true` com `chave: null`). Em `distribuicao()`, o caso 200 com corpo vazio que antes retornava `EMPTY_RESPONSE` agora também lança (corpo `{}` válido continua retornando `EMPTY_RESPONSE`).
- **Respostas de erro sem corpo estruturado** em `post`/`get` agora lançam `HttpException` para qualquer status não-2xx (antes apenas 5xx; um redirect ou 4xx com corpo vazio retornava array vazio silencioso). Redirects continuam não sendo seguidos.
- `consultar()->dps()` com HTTP 5xx/redirect sem corpo de erro estruturado agora lança `HttpException` de forma consistente (antes um redirect com corpo vazio era interpretado como sucesso).

## [2.4.0] - 2026-05-11

### Added

- Campos `mensagemErro` e `correcao` no evento `NfseRejected` para facilitar debug e logs operacionais sem precisar inspecionar o payload da resposta. `mensagemErro` é preenchido com `ProcessingMessage::descricao` (fallback `mensagem`); `correcao` espelha `ProcessingMessage::complemento`. Ambos são `?string` com default `null` — retrocompatível com listeners que só leem `operacao`/`codigoErro`.

## [2.3.1] - 2026-04-16

### Added

- Campo `codigoNbs` em `DanfseServico` — código NBS (Nomenclatura Brasileira de Serviços) extraído de `cServ/cNBS`.
- Renderização de **NBS:** (label em negrito) no bloco INFORMAÇÕES COMPLEMENTARES do DANFSE quando `cNBS` presente na NFS-e.
- Resolução de município via tabela IBGE para Local da Prestação (`cLocPrestacao`) e Município de Incidência (`cLocIncid`), produzindo "Cidade - UF" em paridade com o portal nacional.

### Fixed

- `DanfseDataBuilder`: crash ao processar XMLs sem blocos opcionais (`tribFed`, `piscofins`, `pTotTrib`, `end` do tomador/intermediário). Método `str()` agora aceita `?SimpleXMLElement`; acessos a filhos opcionais usam `?->`.
- `DanfseDataBuilder`: Código de Tributação Municipal exibia "- -" quando `cTribMun` e `xTribMun` ausentes. Agora exibe "-".
- `DanfseDataBuilder`: `descTribNacional`/`descTribMunicipal` retornavam string vazia (em vez de "-") quando `xTribNac`/`xTribMun` ausentes, causando concatenação espúria no template.
- `DanfseDataBuilder`: email de emitente/tomador/intermediário era forçado a minúsculas via `strtolower()`. Portal nacional preserva o case do XML; SDK agora também preserva.
- `Formatter::limit()`: truncava no meio de palavra (ex.: "programas de co..."). Agora retrocede ao último espaço antes do limite (ex.: "programas de...").

### Changed

- DANFSE CSS compactado para maior paridade visual com o portal nacional: fontes reduzidas (body 7pt→6.5pt, labels 7pt→6.5pt, values 8pt→7pt), padding reduzido, QR Code 70px→60px. Adicionado `@page { size: A4 }`, `max-height` e `overflow: hidden` para garantir renderização em página única.

## [2.3.0] - 2026-04-15

### Added

- `NfsenClient::for()` e `NfsenClient::forStandalone()` ganham parâmetro `array|false|null $danfse`
  que ativa auto-geração de DANFSE PDF em `emitir()`, `emitirDecisaoJudicial()`, `substituir()`
  e `consultar()->nfse()`. Sentinel `false` força desligar quando config global está ativa.
- Campos `pdf: ?string` e `pdfErrors: list<ProcessingMessage>` em `NfseResponse`.
- `DanfseConfig::fromArray()` e `MunicipalityBranding::fromArray()` com validação schema-like
  (whitelist de chaves + tipos + regras de negócio; `InvalidArgumentException` no boot).
- Bloco `danfse` em `config/nfsen.php` com `enabled` gate e envs `NFSE_DANFSE_*`.
- `NfsenClient::danfse()` — gera DANFSE (PDF e HTML) a partir do XML da NFS-e autorizada. Aceita `DanfseConfig|array|null`.
- Customização via `DanfseConfig` (logo de empresa) e `MunicipalityBranding` (identificação do município emissor).
- Métodos `label()` e `labelOf(?string)` nos enums `OpSimpNac`, `RegApTribSN`, `RegEspTrib`, `TpRetISSQN`, `TribISSQN` e `NfseAmbiente`.
- Exceção `XmlParseException`.

### Changed

- `DanfseDataBuilder`: fallback de `tpAmb` inválido (fora de `{1,2}`) mudou de `PRODUCAO` para `HOMOLOGACAO`. Fail-safe visual — XML suspeito renderiza com watermark "SEM VALIDADE JURÍDICA". Não afeta NFS-e autorizadas reais; SEFIN sempre emite `tpAmb` válido.
- `config/nfsen.php`: envs vazias (`NFSE_DANFSE_LOGO_PATH=`, `NFSE_DANFSE_LOGO_DATA_URI=`, `NFSE_DANFSE_MUN_LOGO_PATH=`, `NFSE_DANFSE_MUN_LOGO_DATA_URI=`) agora viram `null` em vez de string vazia — evita `InvalidArgumentException` no boot ao tentar carregar arquivo com path `''`.

## [2.2.1] - 2026-04-08

### Fixed
- `ProcessingMessage::fromArray()` agora converte valores não-string (arrays/objetos retornados pela API) para JSON em vez de falhar com type error. Corrige crash quando campo `Mensagem` vem como objeto Enum do Swagger do ADN.

## [2.2.0] - 2026-04-08

### Added
- `HttpResponse` DTO com `statusCode`, `json` e `body` para respostas HTTP completas.
- Interface `SendsRawHttpRequests` com método `getResponse()` para acesso a respostas HTTP sem perda de informação.
- `DistribuicaoResponse::fromHttpResponse()` — novo factory method que preserva HTTP status code e body raw em cenários de erro.
- `NfseHttpClient` agora implementa `SendsRawHttpRequests` além de `SendsHttpRequests`.

### Changed
- `NfseDistributor` usa `SendsRawHttpRequests::getResponse()` em vez de `SendsHttpRequests::get()`, preservando HTTP status code e body raw em todas as respostas de erro.

### Fixed
- Respostas HTTP 4xx com body vazio (ex: 429 rate limiting), redirects (3xx) e respostas 2xx com corpo vazio agora são diagnosticáveis — o `DistribuicaoResponse` inclui o status code no `codigo` do erro e o body raw no `complemento`.
- `ProcessingMessage::fromArray()` agora converte valores não-string (arrays/objetos retornados pela API) para JSON em vez de falhar com type error. Corrige crash quando campo `Mensagem` vem como objeto Enum do Swagger do ADN.

## [2.1.1] - 2026-04-08

### Fixed
- `DistribuicaoResponse::fromApiResult()` agora inclui o JSON completo da API no campo `complemento` e as chaves presentes no `descricao` quando `StatusProcessamento` é ausente ou inválido, facilitando o diagnóstico de respostas inesperadas.

## [2.1.0] - 2026-04-08

### Added
- Distribuição de documentos fiscais via ADN Contribuinte (`$client->distribuicao()`)
  - `documentos(int $nsu)` — consulta em lote por NSU
  - `documento(int $nsu)` — consulta unitária por NSU
  - `eventos(string $chave)` — consulta todos os eventos de uma NFS-e
- Novos DTOs: `DistribuicaoResponse`, `DocumentoFiscal`
- Novos enums: `StatusDistribuicao`, `TipoDocumentoFiscal`, `TipoEventoDistribuicao`
- Campo `parametros` adicionado ao `ProcessingMessage`

## [2.0.0] - 2026-04-03

### Added
- Suporte a Laravel 13 (`illuminate/http`, `illuminate/support`, `illuminate/contracts` `^13.0`)
- Suporte a `orchestra/testbench` `^11.0` (testbench v11 = Laravel 13)
- Typed constants (`const array`, `const string`) via PHP 8.3
- Atributo `#[Override]` em métodos sobrescritos
- CI com matrix PHP 8.3/8.4 × Laravel 11/12/13

### Changed
- Requisito mínimo de PHP alterado de **8.2** para **8.3**
- Pest 3 → Pest 4, pest-plugin-laravel 3 → 4.1, pest-plugin-type-coverage 3 → 4

### Breaking Changes
- **PHP 8.2 não é mais suportado** — requisito mínimo agora é PHP 8.3

## [1.0.1] - 2026-03-26

### Security
- Validação HTTPS obrigatória nas URLs de prefeitura em ambiente de produção
- Cross-check de identidade: CNPJ do certificado digital é verificado contra o CNPJ do prestador na DPS antes do envio
- Remoção de exposição de chave privada em mensagens de erro do `CertificateManager`

## [1.0.0] - 2026-03-24

Primeira versão estável sob o namespace `OwnerPro\Nfsen` e pacote `ownerpro/nfsen-php-sdk`.

Reescrita completa do projeto original, com arquitetura hexagonal, 100% de cobertura
de testes, tipos e mutações, e suporte a PHP 8.2+ com Laravel 11/12.

### Added
- `NfsenClient::for()` — instância configurada por tenant via container Laravel
- `NfsenClient::forStandalone()` — instância standalone sem dependência do container
- Emissão de NFSe (`emitir`) e emissão por decisão judicial (`emitirDecisaoJudicial`)
- Cancelamento de NFSe (`cancelar`)
- Substituição de NFSe (`substituir`) — emissão da substituta + cancelamento da original em uma única requisição
- Consultas fluentes: `consultar()->nfse/dps/danfse/eventos($chave)`
- Verificação de DPS: `consultar()->verificarDps($idDps)`
- DTOs tipados para toda a estrutura DPS conforme XSD v1.01
- Responses tipados: `NfseResponse`, `DanfseResponse`, `EventsResponse`, `ProcessingMessage`
- Eventos Laravel: `NfseEmitted`, `NfseCancelled`, `NfseSubstituted`, `NfseQueried`, `NfseRequested`, `NfseRejected`, `NfseFailed`
- Assinatura digital XML com certificado A1 (PFX/P12)
- Validação XSD dos documentos antes do envio
- mTLS via `tmpfile()` — sem escrita nomeada em disco, sem CNPJ no path
- SSL habilitado corretamente (`verify: true`)
- Facade `Nfsen` para uso simplificado com Laravel
- Override de ambiente em runtime via `NfsenClient::for(..., ambiente: NfseAmbiente::PRODUCAO)`
- Identificação de prefeituras exclusivamente por código IBGE (7 dígitos)
- Suporte a PHP 8.2, 8.3 e 8.4
- Suporte a Laravel 11 e 12

### Arquitetura
- Arquitetura hexagonal com ports & adapters
- Contratos (interfaces) separados em Driving (entrada) e Driven (infraestrutura)
- Pipeline de requisição/resposta com concerns reutilizáveis
- DTOs imutáveis com validação exclusiva de campos mutuamente exclusivos
- Enums tipados seguindo nomenclatura do XSD oficial
- Testes de arquitetura (arch tests) garantindo fronteiras hexagonais
- 100% de cobertura de testes, tipos e mutações (1129 mutações)
- CI com matrix PHP 8.2/8.3/8.4 × Laravel 11/12
- Quality gates: PHPStan, Psalm (taint analysis), Rector, Pint

### Breaking Changes (em relação ao projeto original)
- Namespace: `Hadder\NfseNacional` → `OwnerPro\Nfsen`
- Pacote: `ownerpro/nfsen-php-sdk` (antes não publicado no Packagist)
- Requisito mínimo de PHP alterado de 8.1 para **8.2**
- API pública completamente nova: `NfsenClient::for($pfx, $senha, $ibge)->emitir($dpsData)`
- Identificação de prefeituras exclusivamente por código IBGE; suporte a nome legado removido
- Removido `Helpers.php` com `now()` global
- Removidas dependências `symfony/var-dumper` e `tecnickcom/tcpdf`

### Créditos
Este pacote teve como base o trabalho do projeto original
[nfse-nacional](https://github.com/Rainzart/nfse-nacional) de **Fernando Friedrich**,
construído sobre o [NFePHP](https://github.com/nfephp-org) de **Roberto L. Machado**.
Agradecimento a todos os contribuidores do projeto original.
