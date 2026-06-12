<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaPreparacaoPedagogicaService;
use Illuminate\Database\Seeder;

/**
 * Prepara AEE e Atividades Complementares (EF) em todas as escolas — sem criar turmas.
 *
 * Execução:
 * - `php artisan ieducar:preparacao-pedagogica-amelia --force-production`
 * - incluído no `ieducar:setup amelia-rodrigues-ba` (após ConfiguracaoEscolarSeeder)
 */
final class AmeliaRodriguesBaPreparacaoPedagogicaSeeder extends Seeder
{
    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '')
            ? [(int) $envId]
            : LegacyInstitution::query()->pluck('cod_instituicao')->map(fn ($v) => (int) $v)->all();

        if ($instituicoes === []) {
            $this->command?->warn('[AmeliaRodriguesBaPreparacaoPedagogicaSeeder] Nenhuma instituição.');

            return;
        }

        (new AmeliaRodriguesBaPreparacaoPedagogicaService($this->command))->aplicar(
            instituicaoIds: $instituicoes,
            sincronizarEscolasCsv: false,
            garantirConfiguracaoEscolar: false,
        );
    }
}
