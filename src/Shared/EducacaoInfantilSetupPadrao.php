<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Slugs do padrão de Educação Infantil aplicado após {@see ConfiguracaoEscolarSeeder}.
 *
 * - {@see GRUPOS_5_CRECHE_PRE}: 5 grupos (I–III creche + 4–5 pré), 800 h e 200 dias (padrão atual).
 * - {@see BNCC_4_ETAPAS}: Berçário I/II, Maternal, Pré-Escolar (arranjo genérico do ConfiguracaoEscolarSeeder).
 */
final class EducacaoInfantilSetupPadrao
{
    public const GRUPOS_5_CRECHE_PRE = 'grupos-5-creche-pre';

    public const BNCC_4_ETAPAS = 'bncc-4-etapas';

    /** Padrão quando o slug não é informado no comando nem no .env. */
    public const PADRAO = self::GRUPOS_5_CRECHE_PRE;

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return [self::GRUPOS_5_CRECHE_PRE, self::BNCC_4_ETAPAS];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::GRUPOS_5_CRECHE_PRE => '5 grupos (creche I–III + pré 4–5, 800 h / 200 dias)',
            self::BNCC_4_ETAPAS => 'BNCC 4 etapas (Berçário I/II, Maternal, Pré-Escolar)',
        ];
    }

    public static function resolve(?string $slug): string
    {
        $normalizado = strtolower(trim((string) $slug));

        if ($normalizado === '') {
            return self::PADRAO;
        }

        if (in_array($normalizado, self::slugs(), true)) {
            return $normalizado;
        }

        throw new \InvalidArgumentException(
            'Padrão de Educação Infantil inválido: «'.$slug.'». Use: '.implode(', ', self::slugs())
        );
    }

    public static function label(string $padrao): string
    {
        return self::labels()[$padrao] ?? $padrao;
    }
}
