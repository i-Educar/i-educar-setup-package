<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyCity;
use App\Models\LegacyEmployee;
use App\Models\LegacyIndividual;
use App\Models\LegacyInstitution;
use App\Models\LegacyMaritalStatus;
use App\Models\LegacyPerson;
use App\Models\LegacyPhone;
use App\Models\LegacyUser;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Garante usuários do tipo "SME — Apoio (operacional)" para Itaparica/BA.
 *
 * Execução no app Laravel:
 *
 * - Comando do pacote (recomendado): `php artisan ieducar:acessos itaparica-ba` (inclui perfis municipais).
 * - FQCN direto: `php artisan db:seed --class='iEducar\Packages\BuritiSetup\Database\Seeders\Setup\ItaparicaBaSmeApoioUsersSeeder' --force`
 *   (rode antes {@see \Database\Seeders\PerfisUsuariosMunicipioSeeder} se necessário).
 * - Atalho no monorepo i-Educar: {@see \Database\Seeders\ItaparicaBaSmeApoioAcessosSeeder} (`db:seed --class=Database\\Seeders\\ItaparicaBaSmeApoioAcessosSeeder`).
 *
 * Regras:
 * - login (matrícula) = CPF (somente dígitos)
 * - senha inicial = CPF (somente dígitos)
 * - força criação de senha pessoal no primeiro acesso (force_reset_password = true)
 *
 * Reexecução: se o funcionário já existir (matrícula = CPF), não altera pessoa, física, funcionário
 * nem senha; apenas garante o vínculo em {@see LegacyUser} com o perfil SME — Apoio.
 * Novos usuários são acrescentados na lista abaixo sem remover entradas anteriores.
 */
final class ItaparicaBaSmeApoioUsersSeeder extends Seeder
{
    private const PERFIL_NOME = 'SME — Apoio (operacional)';

    private const USUARIO_CAD = 1;

    public function run(): void
    {
        $tipoUsuarioId = $this->resolveTipoSmeApoioId();
        if ($tipoUsuarioId === null) {
            $this->command?->error('[ItaparicaBaSmeApoioUsersSeeder] Perfil SME — Apoio (operacional) não encontrado.');

            return;
        }

        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '') ?
            collect([(int) $envId]) :
            LegacyInstitution::query()->pluck('cod_instituicao');

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('[ItaparicaBaSmeApoioUsersSeeder] Nenhuma instituição encontrada. Cadastre a instituição antes.');

            return;
        }

        $usuarios = [
            [
                'nome' => 'Isabela Leão de Carvalho',
                'nascimento' => '27/04/1993',
                'sexo' => 'F',
                'cpf' => '07524996535',
                'mae' => 'Neuza Ramos Leão de Carvalho',
                'pai' => 'Augusto Bispo de Carvalho',
                'estado_civil' => 'Solteira',
                'naturalidade' => 'Salvador-BA',
                'email' => 'aliceebela09@gmail.com',
            ],
        ];

        DB::transaction(function () use ($usuarios, $instituicoes, $tipoUsuarioId): void {
            foreach ($usuarios as $u) {
                $this->upsertSmeApoioUser($u, $instituicoes->map(fn ($v) => (int) $v)->all(), $tipoUsuarioId);
            }
        });

        $this->command?->info('[ItaparicaBaSmeApoioUsersSeeder] Usuários SME-Apoio de Itaparica/BA garantidos (login/senha=CPF, troca obrigatória).');
    }

    /**
     * @param array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   cpf: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   email?: string,
     *   celular?: string
     * } $u
     * @param list<int> $instituicoes
     */
    private function upsertSmeApoioUser(array $u, array $instituicoes, int $tipoUsuarioId): void
    {
        $cpfDigits = preg_replace('/\D/', '', $u['cpf']);
        if ($cpfDigits === null || $cpfDigits === '') {
            return;
        }

        $matricula = $cpfDigits;
        $cpfInt = (int) $cpfDigits;
        $senhaPlana = $cpfDigits;

        $employee = LegacyEmployee::query()->where('matricula', $matricula)->first();
        if ($employee !== null) {
            $personId = (int) $employee->getKey();
            foreach ($instituicoes as $instituicaoId) {
                LegacyUser::query()->updateOrCreate(
                    ['cod_usuario' => $personId, 'ref_cod_instituicao' => $instituicaoId],
                    [
                        'cod_usuario' => $personId,
                        'ref_cod_instituicao' => $instituicaoId,
                        'ref_funcionario_cad' => self::USUARIO_CAD,
                        'ref_cod_tipo_usuario' => $tipoUsuarioId,
                        'data_cadastro' => now(),
                        'ativo' => 1,
                    ]
                );
            }

            return;
        }

        $person = LegacyPerson::create([
            'nome' => $u['nome'],
            'tipo' => 'F',
            'situacao' => 'A',
            'origem_gravacao' => 'M',
            'operacao' => 'I',
            'email' => $u['email'] ?? null,
        ]);

        $ideciv = $this->resolveEstadoCivilId($u['estado_civil'] ?? null);
        $idmunNascimento = $this->resolveNaturalidadeIdmun($u['naturalidade'] ?? null);

        LegacyIndividual::query()->updateOrCreate(
            ['idpes' => (int) $person->getKey()],
            array_filter([
                'idpes' => (int) $person->getKey(),
                'data_nasc' => $this->parseDate($u['nascimento']),
                'sexo' => strtoupper(substr(trim($u['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                'cpf' => $cpfInt,
                'nome_mae' => $u['mae'] ?? null,
                'nome_pai' => $u['pai'] ?? null,
                'ideciv' => $ideciv,
                'idmun_nascimento' => $idmunNascimento,
                'ativo' => 1,
                'zona_localizacao_censo' => 1,
            ], static fn ($v) => $v !== null)
        );

        $employee = LegacyEmployee::create([
            'ref_cod_pessoa_fj' => $person->getKey(),
            'matricula' => $matricula,
            'senha' => Hash::make($senhaPlana),
            'ativo' => 1,
            'force_reset_password' => true,
            'email' => $u['email'] ?? null,
        ]);

        $personId = (int) $employee->getKey();

        $ideciv = $this->resolveEstadoCivilId($u['estado_civil'] ?? null);
        $idmunNascimento = $this->resolveNaturalidadeIdmun($u['naturalidade'] ?? null);

        LegacyIndividual::query()->updateOrCreate(
            ['idpes' => $personId],
            array_filter([
                'idpes' => $personId,
                'data_nasc' => $this->parseDate($u['nascimento']),
                'sexo' => strtoupper(substr(trim($u['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                'cpf' => $cpfInt,
                'nome_mae' => $u['mae'] ?? null,
                'nome_pai' => $u['pai'] ?? null,
                'ideciv' => $ideciv,
                'idmun_nascimento' => $idmunNascimento,
                'ativo' => 1,
                'zona_localizacao_censo' => 1,
            ], static fn ($v) => $v !== null)
        );

        $cel = $this->parseCelular($u['celular'] ?? null);
        if ($cel !== null) {
            LegacyPhone::query()->updateOrCreate(
                ['idpes' => $personId, 'tipo' => 3],
                [
                    'idpes' => $personId,
                    'tipo' => 3,
                    'ddd' => $cel['ddd'],
                    'fone' => $cel['fone'],
                    'idpes_cad' => self::USUARIO_CAD,
                ]
            );
        }

        foreach ($instituicoes as $instituicaoId) {
            LegacyUser::query()->updateOrCreate(
                ['cod_usuario' => $personId, 'ref_cod_instituicao' => $instituicaoId],
                [
                    'cod_usuario' => $personId,
                    'ref_cod_instituicao' => $instituicaoId,
                    'ref_funcionario_cad' => self::USUARIO_CAD,
                    'ref_cod_tipo_usuario' => $tipoUsuarioId,
                    'data_cadastro' => now(),
                    'ativo' => 1,
                ]
            );
        }
    }

    private function resolveTipoSmeApoioId(): ?int
    {
        $id = DB::table('pmieducar.tipo_usuario')
            ->where('nm_tipo', self::PERFIL_NOME)
            ->where('ativo', 1)
            ->value('cod_tipo_usuario');

        return $id !== null ? (int) $id : null;
    }

    private function parseDate(string $value): Carbon
    {
        $value = str_replace('|', '/', trim($value));

        return Carbon::createFromFormat('d/m/Y', $value)->startOfDay();
    }

    private function resolveEstadoCivilId(?string $descricao): ?int
    {
        $descricao = trim((string) $descricao);
        if ($descricao === '') {
            return null;
        }

        $needle = mb_strtoupper($descricao);
        $id = LegacyMaritalStatus::query()
            ->whereRaw('upper(descricao) like ?', ['%' . $needle . '%'])
            ->value('ideciv');

        if ($id !== null) {
            return (int) $id;
        }

        $map = [
            'SOLTEIR' => '%SOLTEIR%',
            'CASAD' => '%CASAD%',
            'DIVORCI' => '%DIVORCI%',
            'UNIÃO' => '%UNIAO%',
            'UNIAO' => '%UNIAO%',
            'ESTÁVEL' => '%ESTAVEL%',
            'ESTAVEL' => '%ESTAVEL%',
        ];
        foreach ($map as $key => $like) {
            if (str_contains($needle, $key)) {
                $id = LegacyMaritalStatus::query()->whereRaw('upper(descricao) like ?', [$like])->value('ideciv');
                if ($id !== null) {
                    return (int) $id;
                }
            }
        }

        return null;
    }

    private function resolveNaturalidadeIdmun(?string $naturalidade): ?int
    {
        $naturalidade = trim((string) $naturalidade);
        if ($naturalidade === '' || mb_strtoupper($naturalidade) === 'BRASILEIRO') {
            return null;
        }

        $uf = null;
        $nome = $naturalidade;

        if (preg_match('/(.+?)[\\-\\/]\\s*([A-Za-z]{2})\\s*$/u', $naturalidade, $m) === 1) {
            $nome = trim((string) $m[1]);
            $uf = strtoupper((string) $m[2]);
        }

        $q = LegacyCity::query();
        if ($uf) {
            $q->where('sigla_uf', $uf);
        }

        $id = $q->whereRaw(
            "translate(upper(nome),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN') = translate(upper(?),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN')",
            [$nome]
        )->value('idmun');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array{ddd: int, fone: int}|null
     */
    private function parseCelular(?string $celular): ?array
    {
        $digits = preg_replace('/\D/', '', (string) $celular);
        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        $ddd = (int) substr($digits, 0, 2);
        $fone = (int) substr($digits, 2);

        return ['ddd' => $ddd, 'fone' => $fone];
    }
}
