<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaAtividadesComplementaresFundamentalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use Illuminate\Database\Seeder;

/**
 * Prepara o curso Atividades Complementares (faixas etárias, vínculos) — sem turmas.
 */
final class AmeliaRodriguesBaAtividadesComplementaresPreparacaoSeeder extends Seeder
{
    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '')
            ? [(int) $envId]
            : LegacyInstitution::query()->pluck('cod_instituicao')->map(fn ($v) => (int) $v)->all();

        if ($instituicoes === []) {
            $this->command?->warn('[AmeliaRodriguesBaAtividadesComplementaresPreparacaoSeeder] Nenhuma instituição.');

            return;
        }

        $servico = new AtividadesComplementaresFundamentalService($this->command);
        $anos = AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES;

        $servico->aplicarPreparacaoCursoInep(
            instituicaoIds: $instituicoes,
            anosLetivos: $anos,
            faixasEtarias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::faixasEtarias(),
            nomeCursoAc: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::CURSO_NOME,
        );

        $servico->limparAcDeTurmasEnsinoFundamental($instituicoes, $anos);

        $this->command?->line(
            '  Curso AC multisseriado; turmas com tipo 4 apenas. INEP: 31016 + 31001 + Artes/Esportes no cadastro.'
        );
    }
}
