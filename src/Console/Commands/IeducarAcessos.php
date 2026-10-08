<?php

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaSecretariaEscolarUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\CentralBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\FormosaDoRioPretoBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItamariBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItaparicaBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\JaguaripeBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\MilagresBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\MunizFerreiraBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\SaubaraBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\TanquinhoBaSmeApoioUsersSeeder;
use iEducar\Packages\BuritiSetup\IeducarSetupProfiles;
use iEducar\Packages\BuritiSetup\Shared\SetupOnWrongDatabase;
use iEducar\Packages\BuritiSetup\Shared\SetupTenantGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

/**
 * Garante tipos de usuário municipais ({@see PerfisUsuariosMunicipioSeeder}) e, quando existir para o slug,
 * executa os seeders de contas (usuários) do município.
 *
 * Útil para ambientes já em funcionamento (não roda SeederMaster).
 */
final class IeducarAcessos extends Command
{
    protected $signature = 'ieducar:acessos
                            {cidade-uf : Slug cidade-UF (ex.: central-ba, saubara-ba)}
                            {--with-perfis : (legado) Mantido por compatibilidade; os perfis são executados sempre}
                            {--database= : Conexão do município. No multi-tenant precisa ser a do slug}
                            {--force-production : Permite execução em APP_ENV=production (use com extremo cuidado)}';

    protected $description = 'Garante tipos de usuário municipal e cria/atualiza usuários quando o perfil tiver seeders de acessos';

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

        try {
            $connection = SetupTenantGuard::pin($cidadeUf);
        } catch (SetupOnWrongDatabase $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $seeders = $this->accessSeedersForSlug($cidadeUf);

        $this->info("🔐 Garantindo tipos de usuário e acessos para o perfil {$cidadeUf}...");
        Log::channel('daily')->info('Iniciando execução do comando ieducar:acessos', [
            'cidade_uf' => $cidadeUf,
            'with_perfis' => (bool) $this->option('with-perfis'),
        ]);

        try {
            // Tipos de usuário municipais (SME — Relatórios, SME — Apoio, Secretaria, etc.): globais à rede,
            // não dependem do slug; devem existir antes de qualquer seeder de usuários.
            $this->call('db:seed', SetupTenantGuard::seed(PerfisUsuariosMunicipioSeeder::class, $connection));

            if ($seeders === []) {
                $this->warn("Perfil {$cidadeUf}: nenhum seeder de usuários (contas) configurado — apenas os tipos de usuário municipal foram garantidos.");

                return self::SUCCESS;
            }

            foreach ($seeders as $seederClass) {
                $this->call('db:seed', SetupTenantGuard::seed($seederClass, $connection));
            }
        } catch (\Throwable $e) {
            $this->error('❌ Erro ao gerar acessos: ' . $e->getMessage());
            Log::channel('daily')->error('Erro no ieducar:acessos', ['exception' => $e, 'cidade_uf' => $cidadeUf]);

            return self::FAILURE;
        }

        $this->info('✅ Tipos de usuário e acessos gerados/atualizados com sucesso.');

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
            'itaparica-ba' => [
                ItaparicaBaSmeApoioUsersSeeder::class,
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
            'milagres-ba' => [
                MilagresBaSmeApoioUsersSeeder::class,
            ],
            'muniz-ferreira-ba' => [
                MunizFerreiraBaSmeApoioUsersSeeder::class,
            ],
            'amelia-rodrigues-ba' => [
                AmeliaRodriguesBaSmeApoioUsersSeeder::class,
                AmeliaRodriguesBaSecretariaEscolarUsersSeeder::class,
            ],
            default => [],
        };
    }
}
