<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaSecretariaEscolarUsersData;
use iEducar\Packages\BuritiSetup\Shared\MunicipalFuncionarioUserProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Usuários do perfil Secretaria Escolar — Operacional em Amélia Rodrigues/BA.
 *
 * Login e senha iniciais: CPF (somente dígitos). Troca de senha obrigatória no primeiro acesso.
 * Vínculo por escola em `pmieducar.escola_usuario` (nível escola).
 *
 * Execução:
 * - `php artisan ieducar:acessos amelia-rodrigues-ba`
 * - ou `php artisan db:seed --class=iEducar\\Packages\\BuritiSetup\\Database\\Seeders\\Setup\\AmeliaRodriguesBaSecretariaEscolarUsersSeeder`
 *
 * Preencher pessoas e unidades em {@see AmeliaRodriguesBaSecretariaEscolarUsersData::USUARIOS}.
 */
final class AmeliaRodriguesBaSecretariaEscolarUsersSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = AmeliaRodriguesBaSecretariaEscolarUsersData::USUARIOS;

        if ($usuarios === []) {
            $this->command?->warn(
                '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Nenhum usuário configurado. '
                . 'Preencha AmeliaRodriguesBaSecretariaEscolarUsersData::USUARIOS e execute novamente.'
            );

            return;
        }

        $provisioner = new MunicipalFuncionarioUserProvisioner;
        $tipoUsuarioId = $provisioner->resolveTipoUsuarioId(AmeliaRodriguesBaSecretariaEscolarUsersData::PERFIL_NOME);

        if ($tipoUsuarioId === null) {
            $this->command?->error(
                '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Perfil "'
                . AmeliaRodriguesBaSecretariaEscolarUsersData::PERFIL_NOME
                . '" não encontrado. Execute PerfisUsuariosMunicipioSeeder antes.'
            );

            return;
        }

        $criados = 0;
        $avisos = 0;

        DB::transaction(function () use ($usuarios, $provisioner, $tipoUsuarioId, &$criados, &$avisos): void {
            foreach ($usuarios as $indice => $u) {
                $escolaIds = $provisioner->resolverEscolaIds($u['escolas'] ?? []);

                if ($escolaIds === []) {
                    $this->command?->warn(sprintf(
                        '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Item %d (%s): nenhuma escola resolvida — usuário ignorado.',
                        $indice,
                        $u['nome'] ?? 'sem nome'
                    ));
                    $avisos++;

                    continue;
                }

                $instituicaoIds = $provisioner->instituicaoIdsDasEscolas($escolaIds);
                if ($instituicaoIds === []) {
                    $this->command?->warn(sprintf(
                        '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Item %d (%s): escolas sem instituição ativa — ignorado.',
                        $indice,
                        $u['nome'] ?? 'sem nome'
                    ));
                    $avisos++;

                    continue;
                }

                $escolaAtual = isset($u['escola_atual']) ? (int) $u['escola_atual'] : null;
                if ($escolaAtual !== null && !in_array($escolaAtual, $escolaIds, true)) {
                    $escolaAtual = $escolaIds[0];
                }

                $provisioner->upsert(
                    dados: $u,
                    tipoUsuarioId: $tipoUsuarioId,
                    instituicaoIds: $instituicaoIds,
                    escolaIds: $escolaIds,
                    escolaAtualId: $escolaAtual,
                );
                $criados++;
            }
        });

        $this->command?->info(sprintf(
            '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] %d usuário(s) garantido(s), %d aviso(s). Login/senha = CPF.',
            $criados,
            $avisos
        ));
    }
}
