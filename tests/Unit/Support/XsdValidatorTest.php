<?php

use OwnerPro\Nfsen\Enums\XsdViolationKind;
use OwnerPro\Nfsen\Exceptions\NfseException;
use OwnerPro\Nfsen\Exceptions\XsdValidationException;
use OwnerPro\Nfsen\Support\XmlDocumentLoader;
use OwnerPro\Nfsen\Support\XsdValidator;
use OwnerPro\Nfsen\Support\XsdViolation;
use OwnerPro\Nfsen\Support\XsdViolationLocator;

covers(XsdValidator::class, XsdViolationLocator::class, XsdViolation::class, XsdValidationException::class);

function pedidoValido(): string
{
    return '<pedido versao="1.00" xmlns="urn:pedido">'
        .'<tipo>1</tipo><uf>SP</uf><quantidade>2</quantidade>'
        .'<remetente><CNPJ>1</CNPJ><xNome>Ana</xNome></remetente>'
        .'<destinatario><CPF>2</CPF><xNome>Bia</xNome></destinatario>'
        .'<item><codigo>000001</codigo></item>'
        .'</pedido>';
}

function pedidoCom(string $search, string $replace): string
{
    return str_replace($search, $replace, pedidoValido());
}

function validatePedido(string $xml): void
{
    (new XsdValidator(__DIR__.'/../../fixtures/xsd'))->validate($xml, 'pedido.xsd');
}

function rejectPedido(string $xml): XsdValidationException
{
    try {
        validatePedido($xml);
    } catch (XsdValidationException $e) {
        return $e;
    }

    throw new LogicException('O pedido deveria ter sido reprovado pelo XSD.');
}

/** @return list<string> */
function violationPaths(XsdValidationException $e): array
{
    return array_map(fn (XsdViolation $violation): string => $violation->path, $e->violations);
}

it('throws the generic NfseException when scheme file does not exist', function () {
    $validator = new XsdValidator('/nonexistent/path');

    expect(fn () => $validator->validate('<root/>', 'missing.xsd'))
        ->toThrow(function (NfseException $e): void {
            expect($e::class)->toBe(NfseException::class)
                ->and($e->getMessage())->toBe("Schema XSD não encontrado: 'missing.xsd' em '/nonexistent/path'.");
        });
});

it('throws the generic NfseException when XML loading fails', function () {
    $loader = Mockery::mock(XmlDocumentLoader::class);
    $loader->shouldReceive('__invoke')->andReturn(false);

    $validator = new XsdValidator(__DIR__.'/../../../storage/schemes', xmlDocumentLoader: $loader);

    expect(fn () => $validator->validate('<root/>', 'DPS_v1.01.xsd'))
        ->toThrow(function (NfseException $e): void {
            expect($e::class)->toBe(NfseException::class)
                ->and($e->getMessage())->toContain('falha ao carregar documento');
        });
});

it('accepts a document the schema approves', function () {
    expect(fn () => validatePedido(pedidoValido()))->not->toThrow(Throwable::class);
});

it('throws XsdValidationException when the schema rejects the document', function () {
    expect(fn () => validatePedido(pedidoCom('<tipo>1</tipo>', '<tipo>9</tipo>')))
        ->toThrow(XsdValidationException::class);
});

it('keeps the message as the prefix followed by every libxml error', function () {
    $e = rejectPedido(pedidoCom('<tipo>1</tipo><uf>SP</uf>', '<tipo>9</tipo><uf>SPX</uf>'));

    expect($e->getMessage())->toBe(
        "XML inválido: Element '{urn:pedido}tipo': [facet 'enumeration'] The value '9' is not an element of the set {'1', '2'}.; "
        ."Element '{urn:pedido}uf': [facet 'length'] The value has a length of '3'; this differs from the allowed length of '2'."
    );
});

it('describes a value refused by a pattern', function () {
    $e = rejectPedido(pedidoCom('<codigo>000001</codigo>', '<codigo>1712</codigo>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'codigo',
            attribute: null,
            path: 'pedido/item/codigo',
            kind: XsdViolationKind::Pattern,
            constraint: '[0-9]{6}',
            value: '1712',
            message: "Element '{urn:pedido}codigo': [facet 'pattern'] The value '1712' is not accepted by the pattern '[0-9]{6}'.",
        ),
    ]);
});

it('describes a refused attribute by its owner element and the attribute name', function () {
    $e = rejectPedido(pedidoCom('versao="1.00"', 'versao="2"'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'pedido',
            attribute: 'versao',
            path: 'pedido/@versao',
            kind: XsdViolationKind::Pattern,
            constraint: '1\.00',
            value: '2',
            message: "Element '{urn:pedido}pedido', attribute 'versao': [facet 'pattern'] The value '2' is not accepted by the pattern '1\.00'.",
        ),
    ]);
});

it('describes a value outside the enumeration', function () {
    $e = rejectPedido(pedidoCom('<tipo>1</tipo>', '<tipo>9</tipo>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'tipo',
            attribute: null,
            path: 'pedido/tipo',
            kind: XsdViolationKind::Enumeration,
            constraint: "'1', '2'",
            value: '9',
            message: "Element '{urn:pedido}tipo': [facet 'enumeration'] The value '9' is not an element of the set {'1', '2'}.",
        ),
    ]);
});

it('describes a value of the wrong exact length', function () {
    $e = rejectPedido(pedidoCom('<uf>SP</uf>', '<uf>SPX</uf>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'uf',
            attribute: null,
            path: 'pedido/uf',
            kind: XsdViolationKind::Length,
            constraint: '2',
            value: 'SPX',
            message: "Element '{urn:pedido}uf': [facet 'length'] The value has a length of '3'; this differs from the allowed length of '2'.",
        ),
    ]);
});

it('describes a value shorter than the minimum length', function () {
    $e = rejectPedido(pedidoCom('<xNome>Ana</xNome>', '<xNome></xNome>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'xNome',
            attribute: null,
            path: 'pedido/remetente/xNome',
            kind: XsdViolationKind::MinLength,
            constraint: '1',
            value: '',
            message: "Element '{urn:pedido}xNome': [facet 'minLength'] The value has a length of '0'; this underruns the allowed minimum length of '1'.",
        ),
    ]);
});

it('describes a value longer than the maximum length', function () {
    $e = rejectPedido(pedidoCom('<xNome>Bia</xNome>', '<xNome>Um nome com mais de vinte caracteres</xNome>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'xNome',
            attribute: null,
            path: 'pedido/destinatario/xNome',
            kind: XsdViolationKind::MaxLength,
            constraint: '20',
            value: 'Um nome com mais de vinte caracteres',
            message: "Element '{urn:pedido}xNome': [facet 'maxLength'] The value has a length of '36'; this exceeds the allowed maximum length of '20'.",
        ),
    ]);
});

it('describes a missing required element by its parent and the expected child', function () {
    $e = rejectPedido(pedidoCom('<item><codigo>000001</codigo></item>', ''));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'pedido',
            attribute: null,
            path: 'pedido',
            kind: XsdViolationKind::MissingElement,
            constraint: 'item',
            value: null,
            message: "Element '{urn:pedido}pedido': Missing child element(s). Expected is ( {urn:pedido}item ).",
        ),
    ]);
});

it('describes an unexpected element and every element expected in its place', function () {
    $e = rejectPedido(pedidoCom('<CNPJ>1</CNPJ>', ''));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'xNome',
            attribute: null,
            path: 'pedido/remetente/xNome',
            kind: XsdViolationKind::UnexpectedElement,
            constraint: 'CNPJ, CPF',
            value: null,
            message: "Element '{urn:pedido}xNome': This element is not expected. Expected is one of ( {urn:pedido}CNPJ, {urn:pedido}CPF ).",
        ),
    ]);
});

it('leaves the constraint empty when libxml names no expected element', function () {
    $item = '<item><codigo>000001</codigo></item>';

    $e = rejectPedido(pedidoCom($item, str_repeat($item, 4)));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'item',
            attribute: null,
            path: 'pedido/item[4]',
            kind: XsdViolationKind::UnexpectedElement,
            constraint: null,
            value: null,
            message: "Element '{urn:pedido}item': This element is not expected.",
        ),
    ]);
});

it('classifies as Other a violation it has no kind for', function () {
    $e = rejectPedido(pedidoCom('<quantidade>2</quantidade>', '<quantidade>abc</quantidade>'));

    expect($e->violations)->toEqual([
        new XsdViolation(
            element: 'quantidade',
            attribute: null,
            path: 'pedido/quantidade',
            kind: XsdViolationKind::Other,
            constraint: null,
            value: null,
            message: "Element '{urn:pedido}quantidade': 'abc' is not a valid value of the atomic type 'xs:integer'.",
        ),
    ]);
});

it('reads the constraint past a value that imitates the libxml wording', function () {
    $value = "9' is not accepted by the pattern 'x";

    $e = rejectPedido(pedidoCom('<codigo>000001</codigo>', '<codigo>'.$value.'</codigo>'));

    expect($e->violations[0]->constraint)->toBe('[0-9]{6}')
        ->and($e->violations[0]->value)->toBe($value);
});

it('names prefixed elements by their local name', function () {
    $xml = '<p:pedido versao="1.00" xmlns:p="urn:pedido">'
        .'<p:tipo>9</p:tipo><p:uf>SP</p:uf><p:quantidade>2</p:quantidade>'
        .'<p:remetente><p:CNPJ>1</p:CNPJ><p:xNome>Ana</p:xNome></p:remetente>'
        .'<p:destinatario><p:CPF>2</p:CPF><p:xNome>Bia</p:xNome></p:destinatario>'
        .'<p:item><p:codigo>000001</p:codigo></p:item>'
        .'</p:pedido>';

    $violation = rejectPedido($xml)->violations[0];

    expect($violation->element)->toBe('tipo')
        ->and($violation->path)->toBe('pedido/tipo');
});

it('tells apart elements of the same name in different groups', function () {
    $e = rejectPedido(pedidoCom(
        '<xNome>Ana</xNome></remetente><destinatario><CPF>2</CPF><xNome>Bia</xNome>',
        '<xNome></xNome></remetente><destinatario><CPF>2</CPF><xNome></xNome>',
    ));

    expect(violationPaths($e))->toBe(['pedido/remetente/xNome', 'pedido/destinatario/xNome']);
});

it('numbers the elements that repeat under the same parent', function () {
    $e = rejectPedido(pedidoCom(
        '<item><codigo>000001</codigo></item>',
        '<item><codigo>1</codigo></item><item><codigo>000002</codigo></item><item><codigo>3</codigo></item>',
    ));

    expect(violationPaths($e))->toBe(['pedido/item[1]/codigo', 'pedido/item[3]/codigo']);
});

it('reports a multi-line value untouched and still locates the elements after it', function () {
    $name = "Ana\nMaria\nde Souza e Silva";

    $e = rejectPedido(pedidoCom(
        '<xNome>Ana</xNome></remetente><destinatario><CPF>2</CPF><xNome>Bia</xNome>',
        '<xNome>'.$name.'</xNome></remetente><destinatario><CPF>2</CPF><xNome></xNome>',
    ));

    expect(violationPaths($e))->toBe(['pedido/remetente/xNome', 'pedido/destinatario/xNome'])
        ->and($e->violations[0]->value)->toBe($name);
});

it('leaves out of the violations what it cannot locate once libxml stops counting lines', function () {
    $e = rejectPedido(pedidoCom(
        '<xNome>Ana</xNome></remetente><destinatario><CPF>2</CPF><xNome>Bia</xNome>',
        '<xNome>'.str_repeat("\n", 70000).'</xNome></remetente><destinatario><CPF>2</CPF><xNome></xNome>',
    ));

    expect(violationPaths($e))->toBe(['pedido/remetente/xNome'])
        ->and($e->getMessage())->toContain("[facet 'minLength']");
});

it('throws NfseException on XSD validation failure', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    expect(fn () => $validator->validate($invalidXml, 'DPS_v1.01.xsd'))
        ->toThrow(NfseException::class, 'XML inválido');
});

it('includes specific libxml error details in exception message', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    expect(fn () => $validator->validate($invalidXml, 'DPS_v1.01.xsd'))
        ->toThrow(NfseException::class, 'This element is not expected. Expected is ( {http://www.sped.fazenda.gov.br/nfse}infDPS ).');
});

it('prefixes error message with XML invalido', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    try {
        $validator->validate($invalidXml, 'DPS_v1.01.xsd');
    } catch (NfseException $e) {
        expect($e->getMessage())->toStartWith('XML inválido: ');

        return;
    }

    test()->fail('Expected NfseException was not thrown.');
});

it('trims whitespace from libxml error messages', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    try {
        $validator->validate($invalidXml, 'DPS_v1.01.xsd');
    } catch (NfseException $e) {
        // libxml error messages end with \n — trim removes it
        expect($e->getMessage())->not->toMatch('/\n/');

        return;
    }

    test()->fail('Expected NfseException was not thrown.');
});

it('restores libxml error handling after validation', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    $prevState = libxml_use_internal_errors(false);

    try {
        $validator->validate($invalidXml, 'DPS_v1.01.xsd');
    } catch (NfseException) {
        // expected
    }

    $restoredState = libxml_use_internal_errors($prevState);

    // Must be restored to false (the value we set before calling validate)
    expect($restoredState)->toBeFalse();
});

it('clears libxml errors after validation', function () {
    $validator = makeXsdValidator();

    $invalidXml = '<DPS versao="1.01" xmlns="http://www.sped.fazenda.gov.br/nfse"><invalid/></DPS>';

    libxml_use_internal_errors(true);

    try {
        $validator->validate($invalidXml, 'DPS_v1.01.xsd');
    } catch (NfseException) {
        // expected
    }

    $errors = libxml_get_errors();
    libxml_use_internal_errors(false);

    expect($errors)->toBeEmpty();
});
