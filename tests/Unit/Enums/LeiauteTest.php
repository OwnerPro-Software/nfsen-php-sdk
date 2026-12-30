<?php

use OwnerPro\Nfsen\Enums\Leiaute;

covers(Leiaute::class);

it('resolves the layout from configuration', function (string $value, Leiaute $expected) {
    expect(Leiaute::fromConfig($value))->toBe($expected);
})->with([
    ['v1.01', Leiaute::V101],
    ['V1.01', Leiaute::V101],
    ['v1.02', Leiaute::V102],
    [' V1.02 ', Leiaute::V102],
]);

it('keeps accepting nt009, the name the NT 009 layout had before it became version 1.02', function (string $value) {
    expect(Leiaute::fromConfig($value))->toBe(Leiaute::V102);
})->with(['nt009', 'NT009', ' nt009 ']);

it('rejects an unknown layout', function () {
    expect(fn () => Leiaute::fromConfig('v2'))->toThrow(
        InvalidArgumentException::class,
        "Leiaute NFSe inválido: 'v2'. Valores aceitos: 'v1.01', 'v1.02'.",
    );
});

it('points each layout to its schema directory', function () {
    expect(Leiaute::V101->schemasPath('/schemes'))->toBe('/schemes');
    expect(Leiaute::V102->schemasPath('/schemes'))->toBe('/schemes/v1.02');
});

it('names the version each layout declares in the XML', function () {
    expect(Leiaute::V101->versao())->toBe('1.01');
    expect(Leiaute::V102->versao())->toBe('1.02');
});

it('names the schema file of a root element in each layout', function () {
    expect(Leiaute::V101->schemaFile('DPS'))->toBe('DPS_v1.01.xsd');
    expect(Leiaute::V102->schemaFile('pedRegEvento'))->toBe('pedRegEvento_v1.02.xsd');
});
