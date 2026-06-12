<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaAtividadesComplementaresFundamentalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use Illuminate\Database\Seeder;

/**
 * Ajusta turmas do curso Atividades Complementares (tipo 4 + INEP) — não cria turmas.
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

        $servico = new AtividadesComplementaresFundamentalService($this->command);
        $anos = AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES;
        $flexiveis = AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola();

        $servico->limparAcDeTurmasEnsinoFundamental($instituicoes, $anos);

        $servico->aplicarNasTurmas(
            instituicaoIds: $instituicoes,
            atividadesObrigatorias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesObrigatoriasRede(),
            flexiveisPorEscola: $flexiveis,
            conjuntoFechadoRede: true,
            anosLetivos: $anos,
        );
    }
}
