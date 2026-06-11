<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyInstitution;
use iEducar\Packages\BuritiSetup\MilagresBa\MilagresBaSmeApoioUsersData;
use iEducar\Packages\BuritiSetup\Shared\MunicipalFuncionarioUserProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Usuários SME — Apoio (operacional) para Milagres/BA.
 *
 * - Novos: login e senha = CPF; `force_reset_password` no primeiro acesso.
 * - Já existentes: atualiza pessoa/física/vínculos se divergir; não altera senha.
 *
 * Execução:
 * - `php artisan ieducar:acessos milagres-ba --force-production`
 * - `php artisan db:seed --class=iEducar\\Packages\\BuritiSetup\\Database\\Seeders\\Setup\\MilagresBaSmeApoioUsersSeeder --force`
 */
final class MilagresBaSmeApoioUsersSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = MilagresBaSmeApoioUsersData::USUARIOS;

        $provisioner = new MunicipalFuncionarioUserProvisioner;
        $tipoUsuarioId = $provisioner->resolveTipoUsuarioId(MilagresBaSmeApoioUsersData::PERFIL_NOME);

        if ($tipoUsuarioId === null) {
            $this->command?->error(
                '[MilagresBaSmeApoioUsersSeeder] Perfil "'
                . MilagresBaSmeApoioUsersData::PERFIL_NOME
                . '" não encontrado. Execute PerfisUsuariosMunicipioSeeder antes.'
            );

            return;
        }

        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicaoIds = ($envId !== null && $envId !== '') ?
            [(int) $envId] :
            LegacyInstitution::query()->pluck('cod_instituicao')->map(fn ($v) => (int) $v)->all();

        if ($instituicaoIds === []) {
            $this->command?->warn('[MilagresBaSmeApoioUsersSeeder] Nenhuma instituição encontrada.');

            return;
        }

        $criados = 0;
        $sincronizados = 0;

        DB::transaction(function () use ($usuarios, $provisioner, $tipoUsuarioId, $instituicaoIds, &$criados, &$sincronizados): void {
            foreach ($usuarios as $u) {
                $novo = $provisioner->upsert(
                    dados: $u,
                    tipoUsuarioId: $tipoUsuarioId,
                    instituicaoIds: $instituicaoIds,
                );

                if ($novo) {
                    $criados++;
                } else {
                    $sincronizados++;
                }
            }
        });

        $this->command?->info(sprintf(
            '[MilagresBaSmeApoioUsersSeeder] %d novo(s), %d sincronizado(s). Perfil: %s.',
            $criados,
            $sincronizados,
            MilagresBaSmeApoioUsersData::PERFIL_NOME
        ));
    }
}
