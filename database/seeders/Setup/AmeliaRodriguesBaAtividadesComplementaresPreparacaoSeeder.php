<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use Illuminate\Database\Seeder;

/**
 * Prepara o Ensino Fundamental para AC INEP (curso, vínculos e regra por série/ano) — sem turmas.
 *
 * Deve rodar **antes** da continuidade letiva / geração de turmas.
 *
 * No setup municipal preferir {@see AmeliaRodriguesBaPreparacaoPedagogicaSeeder}
 * (`ieducar:preparacao-pedagogica-amelia`), que inclui esta etapa + AEE + revisão de cursos.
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

        (new AtividadesComplementaresFundamentalService($this->command))->aplicarPreparacaoCursoInep(
            instituicaoIds: $instituicoes,
            anosLetivos: AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES_EF,
        );

        $this->command?->line(
            '  Política INEP: Linguagem (31016) + Matemática (31001) obrigatórias; Artes/Esporte flexíveis por escola '
            .'(ver AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola()).'
        );
    }
}
