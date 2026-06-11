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
 * Fonte: planilha «REDE AMÉLIA RODRIGUES DADOS DOS GESTORES E TECNICOS.xlsx»
 * ({@see AmeliaRodriguesBaSecretariaEscolarUsersData::USUARIOS}).
 *
 * - Novos: login e senha = CPF; `force_reset_password` no primeiro acesso.
 * - Já existentes: atualiza pessoa/física/vínculos se divergir; não altera senha.
 * - Várias escolas por CPF: acesso a todas as unidades em `pmieducar.escola_usuario`.
 *
 * Execução:
 * - `php artisan ieducar:acessos amelia-rodrigues-ba --force-production` (SME Apoio + Secretaria Escolar)
 * - `php artisan ieducar:secretaria-escolar-amelia --force-production` (somente este seeder)
 * - `php artisan db:seed --class=iEducar\\Packages\\BuritiSetup\\Database\\Seeders\\Setup\\AmeliaRodriguesBaSecretariaEscolarUsersSeeder --force`
 */
final class AmeliaRodriguesBaSecretariaEscolarUsersSeeder extends Seeder
{
    public function run(): void
    {
        $usuarios = AmeliaRodriguesBaSecretariaEscolarUsersData::USUARIOS;

        if ($usuarios === []) {
            $this->command?->warn('[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Nenhum usuário configurado.');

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
        $sincronizados = 0;
        $avisos = 0;

        DB::transaction(function () use ($usuarios, $provisioner, $tipoUsuarioId, &$criados, &$sincronizados, &$avisos): void {
            foreach ($usuarios as $indice => $u) {
                $escolaIds = $provisioner->resolverEscolaIds($u['escolas'] ?? []);

                if ($escolaIds === []) {
                    $this->command?->warn(sprintf(
                        '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] Item %d (%s): nenhuma escola resolvida — ignorado.',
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

                $escolaAtual = $this->resolverEscolaAtual($provisioner, $u, $escolaIds);

                $novo = $provisioner->upsert(
                    dados: $u,
                    tipoUsuarioId: $tipoUsuarioId,
                    instituicaoIds: $instituicaoIds,
                    escolaIds: $escolaIds,
                    escolaAtualId: $escolaAtual,
                );

                if ($novo) {
                    $criados++;
                } else {
                    $sincronizados++;
                }
            }
        });

        $this->command?->info(sprintf(
            '[AmeliaRodriguesBaSecretariaEscolarUsersSeeder] %d novo(s), %d sincronizado(s), %d aviso(s). Perfil: %s.',
            $criados,
            $sincronizados,
            $avisos,
            AmeliaRodriguesBaSecretariaEscolarUsersData::PERFIL_NOME
        ));
    }

    /**
     * @param  array<string, mixed>  $u
     * @param  list<int>  $escolaIds
     */
    private function resolverEscolaAtual(MunicipalFuncionarioUserProvisioner $provisioner, array $u, array $escolaIds): int
    {
        if (isset($u['escola_atual'])) {
            $cod = (int) $u['escola_atual'];
            if (in_array($cod, $escolaIds, true)) {
                return $cod;
            }
        }

        if (!empty($u['escola_atual_inep'])) {
            $cod = $provisioner->resolverUmaEscola(['inep' => $u['escola_atual_inep']]);
            if ($cod !== null && in_array($cod, $escolaIds, true)) {
                return $cod;
            }
        }

        return $escolaIds[0];
    }
}
