<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Agrupa cursos equivalentes no MEC (mesmo nível/modalidade) para sequência de enturmação unificada.
 */
final class CursoGrupoMec
{
    public const INFANTIL = 'educacao_infantil';

    public const FUNDAMENTAL = 'ensino_fundamental';

    public const MEDIO = 'ensino_medio';

    public const EJA = 'eja';

    /**
     * @return array<string, array{label: string, curso_canonico: string, aliases: list<string>}>
     */
    public static function grupos(): array
    {
        return [
            self::INFANTIL => [
                'label' => 'Educação Infantil',
                'curso_canonico' => EducacaoInfantilDefinicoes::CURSO_NOME,
                'aliases' => [
                    'Educação Infantil',
                    'Educacao Infantil',
                    'Educação infantil',
                ],
            ],
            self::FUNDAMENTAL => [
                'label' => 'Ensino Fundamental',
                'curso_canonico' => CursosBnccMetadados::CURSO_FUNDAMENTAL,
                'aliases' => [
                    'Ensino Fundamental',
                    'Ensino fundamental',
                    'Ensino Fundamental - 9 anos',
                    'Ensino Fundamental 9 anos',
                ],
            ],
            self::MEDIO => [
                'label' => 'Ensino Médio',
                'curso_canonico' => CursosBnccMetadados::CURSO_MEDIO,
                'aliases' => [
                    'Ensino Médio',
                    'Ensino medio',
                    'Ensino Médio - 3 anos',
                ],
            ],
            self::EJA => [
                'label' => 'EJA',
                'curso_canonico' => EjaDefinicoes::CURSO_NOME,
                'aliases' => [
                    EjaDefinicoes::CURSO_NOME,
                    'Educação de Jovens e Adultos',
                    'Educacao de Jovens e Adultos',
                    'EJA',
                    'EJA - Educação de Jovens e Adultos',
                ],
            ],
        ];
    }

    public static function grupoPorNomeCurso(string $nmCurso): ?string
    {
        $normalizado = self::normalizarNome($nmCurso);

        foreach (self::grupos() as $chave => $meta) {
            foreach ($meta['aliases'] as $alias) {
                if (self::normalizarNome($alias) === $normalizado) {
                    return $chave;
                }
            }
        }

        return null;
    }

    public static function normalizarNome(string $nome): string
    {
        $nome = mb_strtolower(trim($nome));
        $nome = str_replace(['–', '—'], '-', $nome);

        return preg_replace('/\s+/u', ' ', $nome) ?? $nome;
    }
}
