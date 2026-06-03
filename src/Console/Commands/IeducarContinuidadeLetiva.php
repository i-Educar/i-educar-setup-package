<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\ContinuidadeLetivaMunicipalService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

class IeducarContinuidadeLetiva extends Command
{
    protected $signature = 'ieducar:continuidade-letiva
                            {--ano-vigente=2026 : Ano em andamento para matrícula}
                            {--anos=2024,2025,2026 : Anos letivos separados por vírgula}
                            {--infantil= : Padrão infantil (padrão: contexto/env)}
                            {--sem-turmas : Não executa GerarTurmasSeeder}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em produção}';

    protected $description = 'Encerra anos anteriores, realinha séries de matrículas legadas e revisa sequência de enturmação';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        try {
            $padrao = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: IeducarSetupContext::educacaoInfantilPadrao()
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $anos = array_map('intval', array_filter(explode(',', (string) $this->option('anos'))));
        $anoVigente = (int) $this->option('ano-vigente');

        (new ContinuidadeLetivaMunicipalService($this))->aplicar(
            instituicaoIds: $instituicoes,
            padraoInfantil: $padrao,
            anoVigente: $anoVigente,
            anosLetivos: $anos,
            gerarTurmasAnosAnteriores: !(bool) $this->option('sem-turmas'),
            dryRun: (bool) $this->option('dry-run'),
        );

        return self::SUCCESS;
    }
}
