<?php

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\CentralBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\FormosaDoRioPretoBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItamariBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\JaguaripeBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\SaubaraBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\TanquinhoBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\IeducarSetupProfiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

/**
 * Gera somente acessos (usuários) por perfil municipal.
 *
 * Útil para ambientes já em funcionamento (não roda SeederMaster).
 */
final class IeducarAcessos extends Command
{
    protected $signature = 'ieducar:acessos
                            {cidade-uf : Slug cidade-UF (ex.: central-ba, saubara-ba)}
                            {--with-perfis : (legado) Mantido por compatibilidade; os perfis são executados sempre}
                            {--force-production : Permite execução em APP_ENV=production (use com extremo cuidado)}';

    protected $description = 'Cria/atualiza acessos (usuários) por perfil municipal, sem rodar o setup completo';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use homologação ou (se necessário) --force-production.');

            return self::FAILURE;
        }

        $cidadeUf = strtolower(trim((string) $this->argument('cidade-uf')));
        $profiles = IeducarSetupProfiles::all();

        if (!isset($profiles[$cidadeUf])) {
            $this->error("❌ Perfil desconhecido: {$cidadeUf}");
            $this->line('Perfis disponíveis: ' . implode(', ', IeducarSetupProfiles::slugs()));

            return self::FAILURE;
        }

        IeducarSetupProfiles::setActiveSlug($cidadeUf);

        $seeders = $this->accessSeedersForSlug($cidadeUf);
        if ($seeders === []) {
            $this->warn("Perfil {$cidadeUf} não possui seeders de acessos configurados.");

            return self::SUCCESS;
        }

        $this->info("🔐 Gerando acessos para o perfil {$cidadeUf}...");
        Log::channel('daily')->info('Iniciando execução do comando ieducar:acessos', [
            'cidade_uf' => $cidadeUf,
            'with_perfis' => (bool) $this->option('with-perfis'),
        ]);

        try {
            // Perfis (tipos de usuário) devem existir antes de criar acessos.
            $this->call('db:seed', ['--class' => PerfisUsuariosMunicipioSeeder::class, '--force' => true]);

            foreach ($seeders as $seederClass) {
                $this->call('db:seed', ['--class' => $seederClass, '--force' => true]);
            }
        } catch (\Throwable $e) {
            $this->error('❌ Erro ao gerar acessos: ' . $e->getMessage());
            Log::channel('daily')->error('Erro no ieducar:acessos', ['exception' => $e, 'cidade_uf' => $cidadeUf]);

            return self::FAILURE;
        }

        $this->info('✅ Acessos gerados/atualizados com sucesso.');

        return self::SUCCESS;
    }

    /**
     * @return list<class-string>
     */
    private function accessSeedersForSlug(string $slug): array
    {
        return match ($slug) {
            'itamari-ba' => [
                ItamariBaSmeApoioUsersSeeder::class,
            ],
            'tanquinho-ba' => [
                TanquinhoBaSmeApoioUsersSeeder::class,
            ],
            'central-ba' => [
                CentralBaSmeApoioUsersSeeder::class,
            ],
            'saubara-ba' => [
                SaubaraBaSmeApoioUsersSeeder::class,
            ],
            'jaguaripe-ba' => [
                JaguaripeBaSmeApoioUsersSeeder::class,
            ],
            'formosa-do-rio-preto-ba' => [
                FormosaDoRioPretoBaSmeApoioUsersSeeder::class,
            ],
            default => [],
        };
    }
}
