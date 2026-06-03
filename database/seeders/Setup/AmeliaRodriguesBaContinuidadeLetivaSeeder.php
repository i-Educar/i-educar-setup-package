<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\ContinuidadeLetivaMunicipalService;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use Illuminate\Database\Seeder;

/**
 * Continuidade letiva Amélia Rodrigues/BA: anos 2024–2026, realinhamento de matrículas de 2024/2025
 * ao padrão de séries do setup e sequência de enturmação para matrícula em 2026.
 *
 * Não importa alunos de 2025 (Educacenso/cadastro manual). Gera turmas 2025/2026 quando faltarem.
 *
 * Execução isolada: `php artisan db:seed --class=iEducar\\Packages\\BuritiSetup\\Database\\Seeders\\Setup\\AmeliaRodriguesBaContinuidadeLetivaSeeder --force`
 */
final class AmeliaRodriguesBaContinuidadeLetivaSeeder extends Seeder
{
    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '')
            ? [(int) $envId]
            : LegacyInstitution::query()->pluck('cod_instituicao')->map(fn ($v) => (int) $v)->all();

        if ($instituicoes === []) {
            $this->command?->warn('[AmeliaRodriguesBaContinuidadeLetiva] Nenhuma instituição.');

            return;
        }

        $resultado = (new ContinuidadeLetivaMunicipalService($this->command, $this))->aplicar(
            instituicaoIds: $instituicoes,
            padraoInfantil: IeducarSetupContext::educacaoInfantilPadrao(),
            anoVigente: AmeliaRodriguesBaMunicipalData::ANO_VIGENTE,
            anosLetivos: AmeliaRodriguesBaMunicipalData::ANOS_LETIVOS_CONTINUIDADE,
            gerarTurmasAnosAnteriores: true,
            dryRun: false,
        );

        foreach ($resultado->avisos as $aviso) {
            $this->command?->warn($aviso);
        }
    }
}
