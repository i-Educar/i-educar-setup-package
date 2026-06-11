<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaSecretariaEscolarUsersSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Provisiona/atualiza usuários Secretaria Escolar — Operacional (planilha gestores/técnicos).
 */
final class IeducarSecretariaEscolarAmelia extends Command
{
    protected $signature = 'ieducar:secretaria-escolar-amelia
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Cria ou sincroniza usuários Secretaria Escolar de Amélia Rodrigues (CPF = login/senha para novos)';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        $this->info('Secretaria Escolar — Amélia Rodrigues/BA (gestores e técnicos da planilha SME)');

        $this->call('db:seed', ['--class' => PerfisUsuariosMunicipioSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => AmeliaRodriguesBaSecretariaEscolarUsersSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
