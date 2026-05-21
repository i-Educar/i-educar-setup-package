<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Slugs do padrão de Educação Infantil aplicado após {@see ConfiguracaoEscolarSeeder}.
 *
 * - {@see BERCARIO_G1_G5}: Berçário (6 meses a 1 ano) + G1–G5 (1 a 5 anos), 800 h / 200 dias.
 * - {@see BNCC_4_ETAPAS}: Berçário I/II, Maternal, Pré-Escolar (arranjo genérico do ConfiguracaoEscolarSeeder).
 */
final class EducacaoInfantilSetupPadrao
{
    public const BERCARIO_G1_G5 = 'bercario-g1-g5';

    /** @deprecated Use {@see BERCARIO_G1_G5} — mantido como alias em {@see resolve()}. */
    public const GRUPOS_5_CRECHE_PRE = 'grupos-5-creche-pre';

    public const BNCC_4_ETAPAS = 'bncc-4-etapas';

    /** Padrão quando o slug não é informado no comando nem no .env. */
    public const PADRAO = self::BERCARIO_G1_G5;

    /**
     * @return array<string, string> slug informado => slug canônico
     */
    private static function aliases(): array
    {
        return [
            self::GRUPOS_5_CRECHE_PRE => self::BERCARIO_G1_G5,
        ];
    }

    /**
     * @return list<string>
     */
    public static function slugs(): array
    {
        return [self::BERCARIO_G1_G5, self::BNCC_4_ETAPAS];
    }

    /**
     * @return list<string> Slugs aceitos na CLI (inclui alias legado).
     */
    public static function slugsAceitos(): array
    {
        return array_values(array_unique(array_merge(self::slugs(), array_keys(self::aliases()))));
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::BERCARIO_G1_G5 => '6 etapas: Berçário + G 1–G 5 (números naturais), 800 h / 200 dias',
            self::BNCC_4_ETAPAS => 'BNCC 4 etapas (Berçário I/II, Maternal, Pré-Escolar)',
        ];
    }

    public static function resolve(?string $slug): string
    {
        $normalizado = strtolower(trim((string) $slug));

        if ($normalizado === '') {
            return self::PADRAO;
        }

        if (isset(self::aliases()[$normalizado])) {
            return self::aliases()[$normalizado];
        }

        if (in_array($normalizado, self::slugs(), true)) {
            return $normalizado;
        }

        throw new \InvalidArgumentException(
            'Padrão de Educação Infantil inválido: «'.$slug.'». Use: '.implode(', ', self::slugsAceitos())
        );
    }

    public static function isBercarioG1G5(string $padrao): bool
    {
        return self::resolve($padrao) === self::BERCARIO_G1_G5;
    }

    public static function label(string $padrao): string
    {
        return self::labels()[self::resolve($padrao)] ?? $padrao;
    }
}
