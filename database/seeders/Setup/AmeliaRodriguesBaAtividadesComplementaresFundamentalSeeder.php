<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaAtividadesComplementaresFundamentalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use Illuminate\Database\Seeder;

/**
 * Atividades complementares do Ensino Fundamental — Amélia Rodrigues/BA.
 *
 * Rede (obrigatório em todas as turmas EF): Linguagem (31016) e Matemática (31001).
 * Artes e Esportes: opcionais por escola em {@see AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola()}.
 *
 * Grava INEP nas turmas EF existentes (não cria turmas). A preparação de curso/regra roda antes, em
 * {@see AmeliaRodriguesBaAtividadesComplementaresPreparacaoSeeder}.
 *
 * Execução: `php artisan ieducar:setup amelia-rodrigues-ba` ou `ieducar:atividades-complementares-ef`.
 */
final class AmeliaRodriguesBaAtividadesComplementaresFundamentalSeeder extends Seeder
{
    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '')
            ? [(int) $envId]
            : LegacyInstitution::query()->pluck('cod_instituicao')->map(fn ($v) => (int) $v)->all();

        if ($instituicoes === []) {
            $this->command?->warn('[AmeliaRodriguesBaAtividadesComplementaresFundamentalSeeder] Nenhuma instituição.');

            return;
        }

        $flexiveis = AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola();
        foreach ($flexiveis as $codEscola => $flex) {
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::validarFlexiveisEscola($flex, (int) $codEscola);
        }

        (new AtividadesComplementaresFundamentalService($this->command))->aplicarNasTurmas(
            instituicaoIds: $instituicoes,
            atividadesObrigatorias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesObrigatoriasRede(),
            flexiveisPorEscola: $flexiveis,
            conjuntoFechadoRede: true,
            anosLetivos: AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES_EF,
        );

        $this->command?->line(
            '  Reaplicar em produção corrige códigos legados no banco (ex.: 31002→31016) e remove inválidos das turmas já existentes.'
        );

        $this->command?->line('  Obrigatórias INEP: '.AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_LINGUAGEM
            .' + '.AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_MATEMATICA);
        $this->command?->line(
            '  Artes (flexível, catálogo INEP): '
            .implode(', ', array_map('strval', AmeliaRodriguesBaAtividadesComplementaresFundamentalData::catalogoArtesInep()))
        );
        $this->command?->line(
            '  Esportes (flexível, catálogo INEP): '
            .implode(', ', array_map('strval', AmeliaRodriguesBaAtividadesComplementaresFundamentalData::catalogoEsportesInep()))
        );
    }
}
