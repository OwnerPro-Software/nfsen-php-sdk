<?php

declare(strict_types=1);

namespace OwnerPro\Nfsen\Enums;

use InvalidArgumentException;

/**
 * @api
 */
enum Leiaute: string
{
    case V101 = 'v1.01';
    case V102 = 'v1.02';

    private const string LEGACY_V102_ALIAS = 'nt009';

    public static function fromConfig(string $value): self
    {
        $normalized = strtolower(trim($value));

        if ($normalized === self::LEGACY_V102_ALIAS) {
            return self::V102;
        }

        return self::tryFrom($normalized)
            ?? throw new InvalidArgumentException(
                sprintf("Leiaute NFSe inválido: '%s'. Valores aceitos: 'v1.01', 'v1.02'.", $value)
            );
    }

    public function schemasPath(string $basePath): string
    {
        return match ($this) {
            self::V101 => $basePath,
            self::V102 => $basePath.'/v1.02',
        };
    }

    public function versao(): string
    {
        return substr($this->value, 1);
    }

    public function schemaFile(string $root): string
    {
        return sprintf('%s_%s.xsd', $root, $this->value);
    }
}
