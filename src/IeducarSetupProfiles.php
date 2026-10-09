<?php

namespace iEducar\Packages\BuritiSetup;

use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\BelemPaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\CentralBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\FormosaDoRioPretoBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\FortalezaCeSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItamariBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItaparicaBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\JaguaripeBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\MilagresBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\MunizFerreiraBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\PortoAlegreRsSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\SaubaraBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\TaperoaBaSetupSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\TanquinhoBaSetupSeeder;

/**
 * Perfis cidade-UF para o comando `ieducar:setup`.
 * Chave = slug do argumento CLI (minúsculas, hífen).
 *
 * @phpstan-type Profile array{label: string, description: string, extra_seeders: list<class-string>}
 */
final class IeducarSetupProfiles
{
    private static ?string $activeSlug = null;

    public static function setActiveSlug(?string $slug): void
    {
        self::$activeSlug = $slug;
    }

    public static function activeSlug(): ?string
    {
        return self::$activeSlug;
    }

    /** @return array<string, Profile> */
    public static function all(): array
    {
        return [
            'default-br' => [
                'label' => 'Padrão Brasil (genérico)',
                'description' => 'Cidade modelo Modelópolis, logomarca própria e cadastros nacionais BNCC.',
                'extra_seeders' => [],
            ],
            'belem-pa' => [
                'label' => 'Belém (PA)',
                'description' => 'Ajustes e complementos específicos para a rede de Belém/PA.',
                'extra_seeders' => [
                    BelemPaSetupSeeder::class,
                ],
            ],
            'fortaleza-ce' => [
                'label' => 'Fortaleza (CE)',
                'description' => 'Ajustes e complementos específicos para a rede de Fortaleza/CE.',
                'extra_seeders' => [
                    FortalezaCeSetupSeeder::class,
                ],
            ],
            'porto-alegre-rs' => [
                'label' => 'Porto Alegre (RS)',
                'description' => 'Ajustes e complementos específicos para a rede de Porto Alegre/RS.',
                'extra_seeders' => [
                    PortoAlegreRsSetupSeeder::class,
                ],
            ],
            'itamari-ba' => [
                'label' => 'Itamari (BA)',
                'description' => 'Ajustes e complementos específicos para a rede de Itamari/BA.',
                'extra_seeders' => [
                    ItamariBaSetupSeeder::class,
                ],
            ],
            'itaparica-ba' => [
                'label' => 'Itaparica (BA)',
                'description' => 'Ajustes e complementos específicos para a rede de Itaparica/BA.',
                'extra_seeders' => [
                    ItaparicaBaSetupSeeder::class,
                ],
            ],
            'formosa-do-rio-preto-ba' => [
                'label' => 'Formosa do Rio Preto (BA)',
                'description' => 'Ajustes e complementos específicos para a rede de Formosa do Rio Preto/BA.',
                'extra_seeders' => [
                    FormosaDoRioPretoBaSetupSeeder::class,
                ],
            ],
            'saubara-ba' => [
                'label' => 'Saubara (BA)',
                'description' => 'Infantil 6 etapas (Berçário + G1–G5, 800 h), sequência/turmas, regra S/A/T/I, trimestres, CSV e AEE.',
                'extra_seeders' => [
                    SaubaraBaSetupSeeder::class,
                ],
            ],
            'central-ba' => [
                'label' => 'Central (BA)',
                'description' => 'Regra quantitativa (média e presença), trimestres, escolas por CSV, perfis e AEE geral.',
                'extra_seeders' => [
                    CentralBaSetupSeeder::class,
                ],
            ],
            'tanquinho-ba' => [
                'label' => 'Tanquinho (BA)',
                'description' => 'Regra quantitativa/mista (média 5,0), 3 trimestres 2026, escolas por CSV, perfis e AEE.',
                'extra_seeders' => [
                    TanquinhoBaSetupSeeder::class,
                ],
            ],
            'taperoa-ba' => [
                'label' => 'Taperoá (BA)',
                'description' => 'SME: regra mista (conceitos + média 5,0), 3 unidades letivas, infantil Berçário+G1–G5, CSV taperoa-ba.csv e AEE.',
                'extra_seeders' => [
                    TaperoaBaSetupSeeder::class,
                ],
            ],
            'jaguaripe-ba' => [
                'label' => 'Jaguaripe (BA)',
                'description' => 'Regra mista (numérica 5,0 + conceitual IC/EC/C), 3 trimestres, recuperação paralela/final, perfis e AEE.',
                'extra_seeders' => [
                    JaguaripeBaSetupSeeder::class,
                ],
            ],
            'amelia-rodrigues-ba' => [
                'label' => 'Amélia Rodrigues (BA)',
                'description' => 'Regra quantitativa (média 5,0), 3 unidades letivas 2026, escolas por CSV, rodapé com normas pedagógicas e AEE.',
                'extra_seeders' => [
                    AmeliaRodriguesBaSetupSeeder::class,
                ],
            ],
            'milagres-ba' => [
                'label' => 'Milagres (BA)',
                'description' => 'SMEC: regra mista (5,0 + IC/EC/C), parecer descritivo por trimestre, recuperação no fim do ano, 3 trimestres, CSV e AEE.',
                'extra_seeders' => [
                    MilagresBaSetupSeeder::class,
                ],
            ],
            'muniz-ferreira-ba' => [
                'label' => 'Muniz Ferreira (BA)',
                'description' => 'SMEC: qualitativa/quantitativa (6,0, progressão continuada), 3 trimestres, recuperação no fim do ano, CSV munizferreira-BA.csv, SME Apoio e AEE.',
                'extra_seeders' => [
                    MunizFerreiraBaSetupSeeder::class,
                ],
            ],
        ];
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }
}
