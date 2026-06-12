<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Resolve configuração EJA por slug municipal (`ieducar:eja --perfil=…`).
 *
 * Para adicionar um município, registre o slug em {@see self::mapa()} apontando
 * para uma classe de dados com métodos estáticos `cursoNome()`, `series()` e `anosLetivos()`.
 */
final class EjaMunicipalProfileResolver
{
    /**
     * @return array<string, class-string>
     */
    private static function mapa(): array
    {
        return [
            // Ex.: 'amelia-rodrigues-ba' => AmeliaRodriguesBaEjaData::class,
        ];
    }

    public static function resolve(?string $slug): EjaMunicipalConfig
    {
        $slug = $slug !== null && $slug !== '' ? strtolower(trim($slug)) : null;

        if ($slug === null || $slug === 'default' || $slug === 'default-br') {
            return EjaDefinicoes::configPadrao();
        }

        $classe = self::mapa()[$slug] ?? null;
        if ($classe === null) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Perfil «%s» sem dados EJA. Perfis com configuração: %s (ou omita --perfil para o padrão nacional).',
                    $slug,
                    implode(', ', self::slugsComConfiguracao()) ?: '(nenhum — use padrão nacional)'
                )
            );
        }

        if (!method_exists($classe, 'cursoNome') || !method_exists($classe, 'series') || !method_exists($classe, 'anosLetivos')) {
            throw new \RuntimeException(sprintf('Classe %s deve expor cursoNome(), series() e anosLetivos().', $classe));
        }

        return new EjaMunicipalConfig(
            cursoNome: (string) $classe::cursoNome(),
            series: $classe::series(),
            anosLetivos: array_values(array_map('intval', $classe::anosLetivos())),
        );
    }

    /** @return list<string> */
    public static function slugsComConfiguracao(): array
    {
        return array_keys(self::mapa());
    }
}
