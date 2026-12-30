# Notas técnicas da NFS-e na reforma tributária: situação no SDK

**Levantado em 26/11/2026**, sobre a `v3.0.0-rc6` (`135397a`). **Atualizado em
29/12/2026**, sobre a `v3.0.0-rc7` (`90eb6b4`): ver a seção seguinte.

## O que mudou entre 26/11 e 29/12/2026

| Data | O que saiu | Efeito no SDK |
|---|---|---|
| 02/12 | NT 009 **v1.02** (capa de 23/10/2026) e Anexo VI v1.04.02 | Quatro itens novos, 2.17 a 2.20. O resto do texto é o da v1.01 |
| 02/12 e 15/12 | NT 008 **v1.03** e **v1.03.01** | DANFSe padrão redefinido ("DANFSe v2.1") e DANFSe Especial. **DANFSe v2.1 implementado**, salvo os campos do Simples: item D1 de [`adequacoes-pendentes.md`](adequacoes-pendentes.md) |
| 07/12 | Release 3 da NT 009 na Produção Restrita | Pacote `esquemas-xsd-producao-restrita-20261208` |
| 08/12 | Releases 1, 2 e 3 da NT 009 **em produção**, "liberado apenas na API", em endereços novos (v2) | **Implementado**: leiaute `v1.02`, no lugar do `nt009` |
| 08/12 | Pacote `esquemas-xsd-v1.02-20261208`, de produção, idêntico byte a byte ao da Produção Restrita | É o conteúdo de `storage/schemes/v1.02/` |
| 09/12 | Manual das APIs do ADN para contribuintes **v1.2** | Embutido. Método novo `GET /DFe/PrimeiroNSU/{data}`: não implementado, o manual não mostra a resposta |
| 10/12 | Anexo I v1.02-20261210 (leiaute e regras da DPS e da NFS-e de produção) | Não lido. O SDK segue o XSD |
| 18/12 | NT 011 v1.0 e Anexo X: NFS-e Digi, das plataformas digitais | Fora do escopo: outro documento fiscal |
| 23/12 | Emissor Web dos novos fatos geradores (99.02 a 99.05) | Nenhum |
| 24/12 | Cronograma das releases: a Release 4, do **Simples Nacional**, segue "em desenvolvimento" | Nada a fazer: nenhum XSD traz os campos |

Desde 08/12/2026 a Produção tem **dois ambientes em paralelo**: o primeiro aceita o
leiaute 1.01 (NT 004 e NT 007) nos endereços de sempre; o segundo, só o 1.02 (NT 009),
em `sefin.nfse.gov.br/v2` e `adn.nfse.gov.br/v2`. O portal diz que os endereços do
primeiro seguem "durante o período de transição" e que a data de desligamento sairá em
nota técnica própria. Na Produção Restrita a página de endereços lista um ambiente só.

Os swaggers do segundo ambiente, lidos em 29/12/2026, estão em `storage/schemes/`. O da
SEFIN (`SefinNacional-v2-swagger.json`) declara as mesmas rotas e respostas do primeiro
ambiente, sob `/v2/`. O do ADN (`ADN-v2-Recepcao-swagger.json`) só tem `GET /versao` e
`POST /DFe`, a recepção de lotes: não há distribuição ao contribuinte no v2.

Não saiu pacote de XSD depois de 08/12/2026. Conferido em 29/12/2026 pela listagem
completa da biblioteca técnica do portal, ordenada por data de alteração.

A Secretaria-Executiva do Comitê Gestor da NFS-e (SE/CGNFS-e) publicou dez notas
técnicas desde a Emenda Constitucional nº 132/2023. Este documento lista cada uma, com
a data, o ambiente em que está valendo e o que o SDK implementa dela.

## Como ler

- **Data** é a que a própria nota traz na capa. Onde o portal mostra outra, as duas
  aparecem.
- **Implementada** quer dizer: o SDK monta o XML que o XSD publicado aceita, ou lê o
  campo no DANFSe. O SDK segue o XSD, e não o texto da nota. Campo que a nota descreve
  e nenhum XSD traz não foi implementado, porque a validação local o recusaria.
- O SDK não replica as regras de negócio da SEFIN (as rejeições `E....`). Regra nova
  sem campo novo não exige mudança aqui.
- Nada do leiaute `v1.02` (antes `nt009`) foi exercitado contra a SEFIN. A conferência
  é a do XSD e a do swagger da SEFIN v2, lido em 29/12/2026.

## Resumo

| NT | Versão | Data | Assunto | Onde vale | Situação no SDK |
|---|---|---|---|---|---|
| 001 | 1.0 | 01/08/2024 | Primeira versão dos grupos de IBS, CBS e Imposto Seletivo | Substituída | Nada a implementar |
| 002 | 1.0 | 28/02/2025 | Segunda versão dos grupos, já sem Imposto Seletivo | Substituída | Nada a implementar |
| 003 | 1.2 | 04/07/2025 | Terceira versão: `gIBSCBS`, `cIndOp`, `imovel`, `gReeRepRes` | Substituída | Nada a implementar |
| 004 | 2.0 | 10/12/2025 (v1.1: 19/08/2025) | Grupo `IBSCBS` da DPS e da NFS-e | Produção desde 05/01/2026 | **Implementada** — é o leiaute padrão (`v1.01`) |
| 005 | 1.1 | 19/11/2025 | Novos fatos geradores, locação de bens móveis, doação, estorno de crédito | Fora de produção; parte chegou à Produção Restrita pela NT 009 | **Não implementada** |
| 006 | — | 22/01/2026 | Leiaute da NFS-e Via (pedágio) | — | Fora do escopo |
| 007 | 1.0 | 07/02/2026 | `indZFMALC`, domínios de PIS/COFINS, esclarecimentos | PIS/COFINS em produção desde 09/02/2026 | **Parcial** — PIS/COFINS sim; `indZFMALC` não está em nenhum XSD |
| 008 | 1.03.01 | 15/12/2026 (v1.0: 05/05/2026; v1.01: 30/06/2026; v1.02: 14/07/2026; v1.03: 02/12/2026) | Especificação do DANFSe | Produção; a API de DANFSe do ADN saiu do ar em 03/08/2026 | **Implementada**: DANFSe v2.1, da v1.03.01. Faltam os campos do Simples Nacional, à espera de XSD, e o DANFSe Especial |
| 009 | 1.02 | 23/10/2026, publicada em 02/12/2026 (v1.01: 11/09/2026) | Reestruturação da DPS, Simples Nacional, notas de ajuste, condomínios, chave com a série da DPS | **Produção desde 08/12/2026**, Releases 1 a 3, no segundo ambiente (endereços v2) | **Parcial** — leiaute opcional `v1.02` |
| 010 | 1.00 | 11/09/2026 | NFS-e Via v1.01 e evento de Manifestação do Adquirente | — | Fora do escopo |
| 011 | 1.0 | 18/12/2026 | NFS-e Digi, das plataformas digitais (preliminar) | — | Fora do escopo |

## O que falta, por ordem de urgência

Este documento é só o levantamento. Na data dele, nenhuma das lacunas abaixo estava
corrigida; a primeira foi corrigida em seguida. O que cada uma
exige do código está em [`adequacoes-pendentes.md`](adequacoes-pendentes.md).

1. ~~**NT 008 v1.02: PIS/COFINS retidos no DANFSe.**~~ Era a única lacuna que atingia a
   produção. Corrigida depois deste levantamento.
2. ~~**NT 008 v1.03.01: DANFSe v2.1.**~~ Feito depois desta atualização, salvo os
   campos do Simples Nacional, que esperam XSD, e o DANFSe Especial. Item D1.
3. **Grupos da NT 009 que o leiaute `v1.02` ainda não monta**: `imovel`, `comExt`,
   `vAjusteBC/documentos`, `vAjusteBCIBSCBSComExt`, `bensMoveis`, `condominios` e
   `atvEvento/cMun`. A NT 009 está em produção desde 08/12/2026, no segundo ambiente;
   passam a ser obrigatórios quando os endereços do primeiro forem desligados, o que não
   tem data.
4. **À espera de XSD**: Simples Nacional (NT 009, item 2.4), notas de crédito e de
   débito (item 2.2), `gPgtoVinc` (item 2.8), `indZFMALC` (NT 007) e o que restou da
   NT 005 (`indDoacao`, `gEstornoCred`).

## Linha do tempo das implantações

Da página "Atualizações e Implantações" do portal, só o que toca o SDK.

| Data | Ambiente | O que entrou |
|---|---|---|
| 10/12/2025 | Produção Restrita | Grupo `IBSCBS` (NT 004 v2.0) |
| 05/01/2026 | Produção | Grupo `IBSCBS` (NT 004 v2.0) |
| 09/02/2026 | Produção e Produção Restrita | Domínios de PIS/COFINS (NT 007, item 2.c). É a data do pacote `esquemas-xsd-v1.01-20260209`, ainda o de produção |
| 24/04/2026 | Produção | Códigos de mensagem renumerados (`RNG6110` → `E1235`, `E6151` → `E1634` e outros) e regra `E1000` para erros da calculadora |
| 03/08/2026 | Produção | DANFSe do portal passa a seguir a NT 008; API de DANFSe do ADN v1.0 desativada |
| 10/08/2026 | Produção | CNPJ alfanumérico |
| 20/10/2026 | Produção Restrita | `CST` e `cClassTrib` reposicionados (NT 009, 2.16); códigos 99.02 a 99.04 (2.15); grupo `vAjusteBC` (2.3) |
| 25/11/2026 | Produção Restrita | `verCalcIBSCBS` (2.9); validações de endereço do subitem 17.05 (2.10); `dest` em `infDPS` (2.11); comércio exterior (2.12 e 2.13); eventos (2.14); nota emitida pelo tomador ou intermediário na importação de serviços |
| 07/12/2026 | Produção Restrita | Release 3 da NT 009 v1.02: condomínios (2.15), série da DPS na chave (2.17), `emitRepres` (2.18) |
| 08/12/2026 | Produção, só na API, endereços v2 | Releases 1, 2 e 3 da NT 009, leiaute 1.02 |

## Nota por nota

### NT 001, 002 e 003 — versões preliminares

Três rascunhos sucessivos dos grupos de IBS e CBS. As NT 003 e 004 dizem, na introdução,
que substituem as versões anteriores. Nenhuma delas chegou a ambiente algum na forma em
que foi publicada.

O portal só guarda a última versão de cada uma. As datas das versões 1.0 e 1.1 da NT 003
não foram levantadas.

### NT 004 — grupo `IBSCBS` (implementada)

A v1.1, de 19/08/2025, fixou o leiaute. A v2.0, de 10/12/2025, manteve os campos e
registrou a implantação: Produção Restrita em 10/12/2025 e produção em 05/01/2026.

É o leiaute padrão do SDK. Os XSD em `storage/schemes/` são os do pacote
`esquemas-xsd-v1.01-20260209`, com as divergências de CNPJ alfanumérico descritas no
README. O tipo `TCInfDPS` desse pacote tem 313 caminhos, e os builders montam todos.

Os valores que a SEFIN calcula e devolve na NFS-e (`vDifUF`, `vCredPresIBS`,
`vTribRegCBS`, entre outros) o SDK não monta. O DANFSe imprime os que a NT 008 lista.

### NT 005 — novos fatos geradores (não implementada)

A própria nota avisa que não entraria em produção em janeiro de 2026. O que ela trouxe
teve três destinos:

| Item da NT 005 | Destino | No SDK |
|---|---|---|
| Códigos `cTribNac` 99.02.01, 99.03.01 a 99.03.05 e 99.04.01 | Produção Restrita em 20/10/2026 | Nada a fazer: o XSD aceita qualquer código de seis dígitos |
| `gLocBensMoveis` | Renomeado para `bensMoveis` pela NT 009 (2.7); está no XSD de 24/11/2026 | Não montado |
| `gDedRedIBSCBS` | Renomeado para `gAjusteBCLocImoveis` pela NT 009 (2.6); está no XSD de 24/11/2026 | Não montado |
| `indDoacao`, `gEstornoCred`, `gPagAntecipado` | Em nenhum XSD publicado | Não implementado |

### NT 006 e NT 010 — NFS-e Via (fora do escopo)

A NFS-e Via é outro documento fiscal, de uso restrito às concessionárias de rodovias,
com ambiente nacional, leiaute e APIs próprios. O SDK não a emite nem a lê.

### NT 007 — `indZFMALC` e PIS/COFINS (parcial)

| Item | Situação no SDK |
|---|---|
| 2.a — campo `IBSCBS/indZFMALC` (alíquota zero de CBS, arts. 451 e 466 da LC 214/2025) | **Não implementado.** O campo está no Anexo VI v1.04.01 e não está no XSD de produção (09/02/2026) nem no da Produção Restrita (24/11/2026) |
| 2.b — nova tabela de `cIndOp` (Anexo VII) | Nada a fazer: o SDK não embute a tabela |
| 2.c — `CST` de PIS/COFINS com o domínio de 00 a 99 | Implementado (`Dps\Enums\Valores\CST`) |
| 2.c — `tpRetPisCofins` com os códigos 0 e 3 a 9 | Implementado (`TpRetPisCofins`). Os códigos 1 e 2 seguem aceitos e a nota avisa que sairão do schema quando o grupo `IBSCBS` for obrigatório |
| 2.c — retenções de PIS, COFINS e CSLL somadas em `vRetCSLL`; arredondamento e tolerância de R$ 0,01 | Regra de preenchimento e de validação da SEFIN. O SDK envia o que recebe |
| 3 — esclarecimentos (novos fatos geradores, saltos na numeração da NFS-e, NFS-e Via) | Sem campo novo |

### NT 008 — DANFSe (implementada)

O SDK foi construído e auditado contra a v1.0, de 05/05/2026. Na data deste
levantamento, o PDF em `storage/danfse/` e a tabela de campos de
`tests/fixtures/nt008/campos-2.4.5.json` eram os dessa versão. Os dois foram trocados
pelos da v1.02 em seguida.

O portal publica a v1.02. Comparando o texto das duas versões:

| Mudança | Versão | No SDK |
|---|---|---|
| Data de suspensão da API de DANFSe: de 01/07/2026 para 03/08/2026 | 1.01 e 1.02 | **Corrigido depois deste levantamento.** O README e o aviso `DanfseResponse::API_SOBRESTADA` citavam 01/07/2026 |
| A quantidade de caracteres do item 2.4.5 deixa de ser obrigatória | 1.02 | Sem efeito: o SDK segue os tamanhos sugeridos |
| **Com `tpRetPisCofins` = 1, "Contribuições Sociais - Retidas" passa a ser `vRetCSLL` + `vPis` + `vCofins`, e "PIS" e "COFINS - Débito Apuração Própria" passam a `0,00`** | 1.02 | **Implementado depois deste levantamento.** Na data dele, `DanfseDataBuilder::buildTribFed()` imprimia os três campos como vinham, qualquer que fosse o `tpRetPisCofins` |
| Correções de grafia ("DESTINATÁRIO", "INTERMEDIÁRIO", "BASE DE CÁLCULO", "IDENTIFICAÇÃO") | 1.02 | Sem efeito: o template já trazia a grafia correta nos três primeiros, e o quarto fica no canhoto, que é opcional e o SDK não imprime |

As coordenadas e os tamanhos de campo do item 2.4.5 são os mesmos nas duas versões.

A v1.02 só altera os três campos de `tribFed`. A soma de "Total das Retenções" que o SDK
refaz quando a NFS-e vem sem `vTotalRet` ficou como estava: usa `vRetCSLL` e não soma
`vPis` nem `vCofins`, que é a fórmula da regra E1506 do Anexo VI.

A nota anunciava outra, com o DANFSe dos novos fatos geradores. Ela veio como a própria
NT 008 v1.03, de 02/12/2026, corrigida pela v1.03.01 em 15/12/2026:

- **Seção 2, DANFSe padrão**: o cabeçalho passa a dizer "DANFSe v2.1"; entram o campo
  "Reg. Apur. Tributária pelo SN para IBS/CBS" (`regApIBSCBSSN`), o "Código da Atividade
  do Simples Nacional" (`cAtvSN`) e o bloco "Simples Nacional" (receita bruta, alíquotas
  e valores de IBS e CBS no Simples); "Total Deduções/Reduções" vira "Total de Ajustes
  (Deduções/Reduções)" e "Exclusões e Reduções da Base de Cálculo" vira "Ajustes da Base
  de Cálculo"; os caminhos de tag passam a ser os do leiaute 1.02; e a posição de quase
  todos os campos da tabela 2.4.5 muda, porque as linhas novas empurram as de baixo.
- **Seção 3, DANFSe Especial**: modelo novo, dos subitens 99.02 a 99.05.
- **v1.03.01**: "Total de Ajustes (Deduções/Reduções)" do ISSQN é
  `vAjusteBCISSQN + vCalcAjusteBCISSQN`, a fórmula que o SDK já usava no leiaute novo.

A nota não traz data de vigência. Os campos do Simples Nacional que ela manda imprimir
vêm de tags que nenhum XSD publicado tem. O SDK adotou o DANFSe v2.1 depois desta
atualização, sem esses campos e sem o DANFSe Especial.

### NT 009 — reestruturação da DPS (parcial)

O SDK traz o leiaute da NT 009 como opção (`NFSE_LEIAUTE=v1.02`), validado pelo pacote
`esquemas-xsd-v1.02-20261208`, em `storage/schemes/v1.02/`, e apontado para a SEFIN v2
em produção. A distribuição segue no ADN de sempre, porque o ADN v2 só recebe lotes. O padrão continua sendo o `v1.01`. O README descreve a opção em "Leiaute
1.02 (NT 009)".

A tabela abaixo é a do levantamento de 26/11/2026, feita sobre o pacote de 24/11. A
DPS do pacote de 08/12/2026 só difere dela em `valores/trib`, que passou a opcional, em
`gAjusteBCLocImoveis` (de 1000 para 10 ocorrências) e na ordem de `gDesconto`, os dois
últimos em grupos que o SDK não monta. Os itens da v1.02 vêm em seguida.

O `TCInfDPS` do pacote de 24/11/2026 tem 319 caminhos. Ao menos 40 deles o SDK não
monta: são os grupos listados abaixo como recusados ou não montados.

| Item | Assunto | No XSD de 24/11/2026 | No leiaute `v1.02` do SDK |
|---|---|---|---|
| 2.1 | CNPJ alfanumérico | Sim | **Implementado**, nos dois leiautes |
| 2.2 | Notas de ajuste: `finNFSe` 1 e 2, `tpNFSeCredito`, `tpNFSeDebito` | Não: `finNFSe` só aceita 0 | Não implementado. O `finNFSe` é emitido na posição nova, em `infDPS`, com valor 0 |
| 2.3 | `vAjusteBC` no lugar de `vDedRed` e `gReeRepRes` | Sim | **Parcial**: `pAjusteBCISSQN` e `vAjusteBCISSQN`. `documentos` e `gReeRepRes` são recusados com erro |
| 2.4 | Simples Nacional: `opSimpNac` 4, `regApIBSCBSSN`, `cAtvSN`, `gTribSN` | Não | Não implementado |
| 2.5 | Campo `indFinal` | Sim | **Implementado** |
| 2.6 | Bens imóveis: `gLocacao`, `gUnidImob`, `gAjusteBCLocImoveis` | Sim | Recusado com erro |
| 2.7 | `bensMoveis` | Sim | Não montado |
| 2.8 | `gPgtoVinc` | Não | Não implementado |
| 2.9 | `verCalcIBSCBS` na NFS-e | Sim | Campo de resposta. O SDK não o lê, e a NT 008 não o imprime |
| 2.10 | Município do endereço de tomador e destinatário conferido com o cadastro CNPJ/CPF, em todas as operações; incidência do ISSQN no subitem 17.05 | Regra, sem campo | Regra da SEFIN, ainda com código `EXXX` (regras 353 e 354 do Anexo VI). O SDK não consulta o cadastro |
| 2.11 | `indDest` e `dest` em `infDPS` | Sim | **Implementado** |
| 2.12 | Comércio exterior: `nDUE`, `nDUIMP`, `nContCambio`, `nFatura`, `vFatura` | Sim | Recusado com erro |
| 2.13 | `vAjusteBCIBSCBSComExt` | Sim | Não montado |
| 2.14 | Eventos: município do evento (`atvEvento/cMun`) | Sim | **Parcial**: o grupo é montado sem o `cMun`, que é opcional |
| 2.15 | Grupo `condominios` e novos códigos de tributação | Sim | Grupo não montado. Os códigos passam |
| 2.16 | `CST` e `cClassTrib` em `trib`; `cIndOp` e `gIBSCBS` opcionais | Sim | **Implementado** |

Itens que a v1.02 acrescentou, conferidos no pacote de 08/12/2026:

| Item | Assunto | No XSD de 08/12/2026 | No SDK |
|---|---|---|---|
| 2.17 | Chave da NFS-e: série da DPS (5) e código aleatório alfanumérico (4) no lugar dos 9 dígitos aleatórios. Continua com 50 posições | Sim: `TSChaveNFSe`, `TSIdNFSe` e os Ids de evento | **Implementado**: a chave é aceita em qualquer leiaute; dentro de um XML, só no `v1.02` |
| 2.18 | Grupo `emitRepres` na NFS-e, gerado pela SEFIN na emissão por representante | Sim, na NFS-e e no evento | Campo de resposta. O SDK não o lê, e a NT 008 não o imprime |
| 2.19 | `xTpDesconto` antes de `vDesconto` em `condominios/gDesconto` | Sim | Grupo não montado |
| 2.20 | `tpOper`: deixa de valer para cessão onerosa e arrendamento de imóvel (25.05 e 15.09); segue para administração (17.12) e intermediação (10.05) de imóveis, entes governamentais e serviço continuado | Regra, sem mudança de campo | Regra da SEFIN. O SDK envia o `tpOper` que recebe |

O DANFSe lê a NFS-e dos dois leiautes sem configuração.

**Obrigatoriedade do tomador: em aberto.** No XSD, `infDPS/toma` é 0-1 nos dois
leiautes. Na aba de regras de negócio da DPS do Anexo VI v1.04.01, as regras 321 a 323
vêm sem caminho de campo, logo antes da linha de `toma`, com código `EXXX`: "este grupo"
não deve ser informado nas notas de débito 01, 02, 03 e 05 nem na de crédito 05, e deve
ser informado (1-1) quando `finNFSe = 0`. Se o grupo for `toma`, toda nota regular passa
a exigir tomador. A leitura adotada é que não é: a aba de ajuste de leiaute do mesmo
anexo mantém `toma` como 0-1 e só o veda na nota de débito 02, padrão que não bate com o
das três regras. Reler quando o anexo trouxer o código definitivo ou o caminho do campo.

Mesmo com essa leitura, as regras 350 e 351 (E0239 e E0243) já exigem tomador com CNPJ
ou CPF e endereço nacional quando o `cClassTrib` indica tributação de IBS/CBS e o
`cIndOp` põe a incidência no endereço do tomador, o que inclui o código residual de
serviços, `100301` (Anexo VII v1.03.00). O README lista os casos em "Tomador sem
endereço ou sem identificação".

## Fontes

Portal da NFS-e, lido em 26/11/2026 e de novo em 29/12/2026:

- [Documentação técnica](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica),
  seções "RTC", "Documentação Atual (Produção)" e "Documentação Técnica
  (Homologação/testes)".
- [Atualizações e Implantações](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/atualizacoes-e-implantacoes):
  é a página que mostra, por ambiente, quando cada entrega entrou.
- [NFS-e Via](https://www.gov.br/nfse/pt-br/nfs-e-via/documentacao-tecnica), para as
  NT 006 e 010.

- [APIs - Produção e Produção Restrita](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/apis-prod-restrita-e-producao):
  os endereços de cada ambiente, com o leiaute que cada um aceita.
- [Releases 1, 2 e 3 em Produção](https://www.gov.br/nfse/pt-br/noticias/releases-1-2-e-3-em-producao),
  notícia de 08/12/2026, e o
  [cronograma das releases](https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/atualizacoes-e-implantacoes/cronograma-das-releases-da-nota-tecnica-009).

As tabelas de arquivos do portal são montadas por JavaScript. A listagem completa, com a
data de alteração de cada arquivo, sai da API de conteúdo do próprio portal:
`https://www.gov.br/nfse/++api++/pt-br/biblioteca/documentacao-tecnica/@search?sort_on=modified&sort_order=descending&b_size=400&metadata_fields=modified`.

Em 26/11/2026 os links do portal para a NT 004 v2.0, para o Anexo VI v1.01.03 e para o
pacote de XSD de 10/12/2025 levavam à tela de login. A NT 004 v2.0 foi lida da cópia do
Wayback Machine de 18/02/2026. A v1.1 segue pública em
`.../documentacao-tecnica/rtc/nt-004-se-cgnfse-novo-layout-rtc.pdf`.

Em 29/12/2026 os pacotes de XSD publicados eram três: `esquemas-xsd-v1.01-20260209`
(primeiro ambiente de produção), `esquemas-xsd-v1.02-20261208` (segundo) e
`esquemas-xsd-producao-restrita-20261208`, idêntico ao anterior
(sha256 `16747529…4529e3`).

## Como foi conferido

- Datas e versões: capa de cada PDF.
- Campos: cada nome de campo citado numa nota foi procurado nos XSD de
  `storage/schemes/`, nos do leiaute novo (hoje `storage/schemes/v1.02/`) e em `src/`.
- Cobertura da DPS: percurso do tipo `TCInfDPS` em cada pacote de XSD, conferindo se
  cada elemento tem builder em `src/Xml/`. A conferência é por nome de elemento, então
  a contagem do que falta no leiaute novo é um piso.
- NT 008: comparação do texto da v1.0 com o da v1.02.

## Quando refazer

Ao sair nota técnica nova, versão nova de uma existente, pacote de XSD novo ou entrada
nova em "Atualizações e Implantações" na coluna de produção.
