<?php

/**
 * O que o DANFSe tem de imprimir, e de qual tag do XML, segundo a NT 008.
 *
 * A seção 2.4.5 da nota técnica é a única fonte que amarra cada campo impresso a um
 * caminho do XML. Ela vive num PDF; a suíte não pode lê-lo, então o dado entra como
 * fixture derivada — e fixture derivada é precisamente o que ratificou o defeito
 * 3.0.0. Por isso o primeiro teste aqui confere a fixture contra o XSD a cada
 * execução: uma fixture desatualizada ou adulterada quebra a suíte em vez de virar
 * requisito fantasma.
 *
 * Regerar: veja as instruções em `tools/extract-nt008.py`.
 */
$FIXTURE = __DIR__.'/../../fixtures/nt008/campos-2.4.5.json';

/**
 * Tags da NT que não resolvem para um elemento do XSD, com o motivo.
 *
 * Cada isenção é uma afirmação sobre a nota técnica, não uma desculpa: o segundo
 * teste falha se alguma delas passar a resolver, para que a lista não envelheça.
 */
$TAGS_SEM_ELEMENTO = [
    'id' => 'atributo Id de infNFSe, não elemento — a expansão do XSD só cataloga elementos',
    // Não é ausência: o XSD declara vPis/vCofins sob tribFed/piscofins. A NT escreve
    // as duas em caixa alta, e a comparação aqui é sensível a caixa de propósito —
    // casar ignorando caixa esconderia uma tag de fato errada.
    'vPIS' => 'a NT grafa em caixa alta a tag que o XSD declara como vPis',
    'vCOFINS' => 'idem, para vCofins',
    // Simples Nacional (NT 009, item 2.4): a NT 008 v1.03 já manda imprimir, mas nenhum
    // pacote de XSD publicado traz as tags. Quando trouxer, o teste cobra a leitura.
    'regApIBSCBSSN' => 'Simples Nacional: em nenhum XSD publicado',
    'cAtvSN' => 'idem',
    'vReceitaBrutaSN' => 'idem',
    'pIBSSN' => 'idem',
    'vIBSSN' => 'idem',
    'pCBSSN' => 'idem',
    'vCBSSN' => 'idem',
];

/**
 * Tags que a NT situa no grupo e o XSD declara mais abaixo, com o caminho que falta.
 *
 * As notas 9 e 10 do item 2.4.5 citam o CEP da obra e do imóvel pelo grupo; o XSD os
 * guarda no endereço dele. O teste confere o caminho completo, em vez de isentar a tag.
 */
$TAGS_ABAIXO_DO_GRUPO = [
    'CEP' => 'end/CEP',
    'cEndPost' => 'end/endExt/cEndPost',
];

/** @return list<string> tags atômicas de uma célula "Campo" da NT */
function nt008Tags(string $celula): array
{
    $partes = preg_split('/[|\/,+]/u', $celula) ?: [];

    return array_values(array_filter(
        array_map(fn (string $t): string => trim($t), $partes),
        fn (string $t): bool => $t !== '' && preg_match('/^\w+$/', $t) === 1,
    ));
}

/** @return list<string> caminhos alternativos de uma célula "Caminho no XML" da NT */
function nt008Caminhos(string $celula): array
{
    $partes = preg_split('/[|+]/u', $celula) ?: [];

    return array_values(array_filter(
        array_map(fn (string $c): string => trim(trim($c), '/'), $partes),
        fn (string $c): bool => str_starts_with($c, 'NFSe/'),
    ));
}

it('carries a field table that still matches the XSD', function () use ($FIXTURE, $TAGS_SEM_ELEMENTO, $TAGS_ABAIXO_DO_GRUPO) {
    /** @var array{campos: list<array{bloco: string, campo: string, caminho: string, tag: string}>} $fixture */
    $fixture = json_decode((string) file_get_contents($FIXTURE), true);
    $campos = $fixture['campos'];
    $xsd = nfsenXsdPaths();

    // Sem isto, uma fixture vazia ou truncada passaria verificando nada.
    expect(count($campos))->toBeGreaterThanOrEqual(90);

    $orfaos = [];
    $isentasQueResolvem = [];

    foreach ($campos as $campo) {
        $caminhos = nt008Caminhos($campo['caminho']);

        foreach (nt008Tags($campo['tag']) as $tag) {
            $resolve = false;
            foreach ($caminhos as $caminho) {
                if (array_key_exists($caminho.'/'.$tag, $xsd) || array_key_exists($caminho.'/'.($TAGS_ABAIXO_DO_GRUPO[$tag] ?? $tag), $xsd)) {
                    $resolve = true;
                    break;
                }
            }

            if ($resolve && array_key_exists($tag, $TAGS_SEM_ELEMENTO)) {
                $isentasQueResolvem[$tag] = true;
            }

            if (! $resolve && ! array_key_exists($tag, $TAGS_SEM_ELEMENTO)) {
                $orfaos[] = sprintf('%s / %s: <%s> não existe sob %s',
                    $campo['bloco'], $campo['campo'], $tag, implode(' | ', $caminhos) ?: '(sem caminho)');
            }
        }
    }

    expect($orfaos)->toBe([], "\nA fixture divergiu do XSD — regenere com tools/extract-nt008.py:\n".implode("\n", $orfaos));
    expect(array_keys($isentasQueResolvem))->toBe([], 'Isenção obsoleta: estas tags já resolvem no XSD e devem sair de $TAGS_SEM_ELEMENTO.');
});

/**
 * Campos da NT que o `DanfseDataBuilder` ainda não lê, por motivo.
 *
 * Não é uma lista de tarefas decorativa: o teste abaixo exige que ela seja
 * exatamente o complemento do que o builder lê. Implementar um campo sem tirá-lo
 * daqui quebra a suíte, e é assim que o inventário não envelhece sozinho.
 */
$NAO_LIDOS = [
    // Simples Nacional: as tags não existem em XSD algum (ver $TAGS_SEM_ELEMENTO).
    'PRESTADOR / FORNECEDOR :: REG. APUR. TRIBUTÁRIA PELO SN PARA IBS/CBS',
    'SERVIÇO PRESTADO :: CÓDIGO DA ATIVIDADE DO SIMPLES NACIONAL',
    'SIMPLES NACIONAL :: RECEITA BRUTA NO SIMPLES NACIONAL',
    'SIMPLES NACIONAL :: ALÍQ. TOTAL DO IBS NO SIMPLES NACIONAL',
    'SIMPLES NACIONAL :: VALOR APURADO DO IBS NO SIMPLES NACIONAL',
    'SIMPLES NACIONAL :: ALÍQ. DA CBS NO SIMPLES NACIONAL',
    'SIMPLES NACIONAL :: VALOR APURADO DA CBS NO SIMPLES NACIONAL',
];

/**
 * Campos que o builder lê, mas que o extrator estático de caminhos não enxerga.
 *
 * Categoria distinta de `$NAO_LIDOS`: não são lacunas. Misturá-los faria o
 * inventário subnotificar a cobertura e, pior, esconderia uma lacuna de verdade
 * atrás de uma explicação que não é dela — que é como um inventário passa a mentir.
 */
$LIDOS_MAS_INVISIVEIS = [
    'DADOS DA NFS-e :: CHAVE DE ACESSO DA NFS-E' => 'vem do atributo Id (`$inf->attributes()->Id`), e a expansão do XSD só cataloga elementos',
];

it('knows exactly which notice fields the builder still does not read', function () use ($FIXTURE, $NAO_LIDOS, $LIDOS_MAS_INVISIVEIS) {
    /** @var array{campos: list<array{bloco: string, campo: string, caminho: string, tag: string}>} $fixture */
    $fixture = json_decode((string) file_get_contents($FIXTURE), true);
    $campos = $fixture['campos'];
    $lidos = array_flip(nfsenDanfseBuilderPaths()['caminhos']);

    $ausentes = [];
    foreach ($campos as $campo) {
        $caminhos = nt008Caminhos($campo['caminho']);

        $lido = false;
        foreach (nt008Tags($campo['tag']) as $tag) {
            foreach ($caminhos as $caminho) {
                if (isset($lidos[$caminho.'/'.$tag])) {
                    $lido = true;
                    break 2;
                }
            }
        }

        if (! $lido) {
            $ausentes[] = $campo['bloco'].' :: '.$campo['campo'];
        }
    }

    sort($ausentes);
    $esperados = [...$NAO_LIDOS, ...array_keys($LIDOS_MAS_INVISIVEIS)];
    sort($esperados);

    // Igualdade nos dois sentidos, de propósito: um campo implementado tem de sair
    // da lista (senão o inventário mente para baixo), e um campo que pare de ser
    // lido tem de entrar (senão uma regressão passa como "já era pendente").
    expect($ausentes)->toBe($esperados);
});
