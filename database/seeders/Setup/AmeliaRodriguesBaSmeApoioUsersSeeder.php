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
 * Usuários SME — Apoio (operacional) para Amélia Rodrigues/BA (login/senha = CPF, troca obrigatória).
 *
 * Execução: `php artisan ieducar:acessos amelia-rodrigues-ba`
 */
final class AmeliaRodriguesBaSmeApoioUsersSeeder extends Seeder
{
    private const PERFIL_NOME = 'SME — Apoio (operacional)';

    private const USUARIO_CAD = 1;

    public function run(): void
    {
        $tipoUsuarioId = $this->resolveTipoSmeApoioId();
        if ($tipoUsuarioId === null) {
            $this->command?->error('[AmeliaRodriguesBaSmeApoioUsersSeeder] Perfil SME — Apoio (operacional) não encontrado.');

            return;
        }

        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '') ?
            collect([(int) $envId]) :
            LegacyInstitution::query()->pluck('cod_instituicao');

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('[AmeliaRodriguesBaSmeApoioUsersSeeder] Nenhuma instituição encontrada.');

            return;
        }

        $usuarios = [
            [
                'nome' => 'Jackeline Marques Brandão',
                'nascimento' => '25/07/1977',
                'sexo' => 'F',
                'cpf' => '95036857534',
                'mae' => 'Maria Marlene de Santana Marques',
                'pai' => 'Josuel Oliveira Marques',
                'estado_civil' => 'Casada',
                'naturalidade' => 'Feira de Santana-BA',
                'email' => 'jackelinebrandao@gmail.com',
                'celular' => '75 992666587',
            ],
            [
                'nome' => 'Genésio Moreira Coutinho',
                'nascimento' => '20/10/1987',
                'sexo' => 'M',
                'cpf' => '03544732556',
                'mae' => 'Sônia Moreira Coutinho',
                'pai' => 'Adalberto Boaventura',
                'estado_civil' => 'Casado',
                'naturalidade' => 'Brasileira',
                'email' => 'semearameliati@gmail.com',
                'celular' => '75 992471421',
            ],
            [
                'nome' => 'Carlos Eduardo Bacelar de Pinho',
                'nascimento' => '19/05/1984',
                'sexo' => 'M',
                'cpf' => '01923605585',
                'mae' => 'Ana Maria Bacelar de Pinho',
                'estado_civil' => 'Divorciado',
                'naturalidade' => 'Salvador-BA',
                'email' => 'carloseduardobacelarpinho@gmail.com',
                'celular' => '75 981406986',
            ],
            [
                'nome' => 'Flávio Oliveira das Virgens',
                'nascimento' => '03/10/1993',
                'sexo' => 'M',
                'cpf' => '07085571551',
                'mae' => 'Dadica Costa de Oliveira',
                'pai' => 'Francisco Santos das Virgens',
                'estado_civil' => 'Solteiro',
                'naturalidade' => 'Salvador-BA',
                'email' => 'flavio.agropec@hotmail.com',
                'celular' => '75 988363379',
            ],
            [
                'nome' => 'Fernanda Viana de Almeida',
                'nascimento' => '14/12/1979',
                'sexo' => 'F',
                'cpf' => '80368077500',
                'mae' => 'Jaci Silva Queiroz',
                'pai' => 'Luiz Miguel Viana Santos',
                'estado_civil' => 'Casada',
                'naturalidade' => 'Salvador-BA',
                'email' => 'fernandaqvsantos@hotmail.com',
                'celular' => '71 91358359',
            ],
            [
                'nome' => 'Rosana de Lima Vieira Bispo',
                'nascimento' => '15/10/1982',
                'sexo' => 'F',
                'cpf' => '00829626506',
                'mae' => 'Eliana Soares de Lima Vieira',
                'pai' => 'Roselito Jesus Vieira',
                'estado_civil' => 'Casada',
                'naturalidade' => 'Feira de Santana-BA',
                'email' => 'rosanalimavieira23@gmail.com',
                'celular' => '75 983623377',
            ],
        ];

        DB::transaction(function () use ($usuarios, $instituicoes, $tipoUsuarioId): void {
            foreach ($usuarios as $u) {
                $this->upsertSmeApoioUser($u, $instituicoes->map(fn ($v) => (int) $v)->all(), $tipoUsuarioId);
            }
        });

        $this->command?->info('[AmeliaRodriguesBaSmeApoioUsersSeeder] 6 usuários SME-Apoio garantidos (login/senha=CPF, troca obrigatória).');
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
            $personId = (int) $employee->ref_cod_pessoa_fj;
            $this->garantirFisica($personId, $u, $cpfInt);
            $this->vincularUsuarioInstituicoes($personId, $instituicoes, $tipoUsuarioId);

            return;
        }

        $personId = LegacyIndividual::query()->where('cpf', $cpfInt)->value('idpes');
        $personId = $personId !== null ? (int) $personId : $this->resolverIdpesOrfaoPessoa($u);

        if ($personId === null) {
            $person = LegacyPerson::create([
                'nome' => $u['nome'],
                'tipo' => 'F',
                'situacao' => 'A',
                'origem_gravacao' => 'M',
                'operacao' => 'I',
                'email' => $u['email'] ?? null,
            ]);
            $personId = (int) $person->getKey();
        }

        $this->garantirFisica($personId, $u, $cpfInt);

        LegacyEmployee::create([
            'ref_cod_pessoa_fj' => $personId,
            'matricula' => $matricula,
            'senha' => Hash::make($senhaPlana),
            'ativo' => 1,
            'force_reset_password' => true,
            'email' => $u['email'] ?? null,
        ]);

        $this->vincularUsuarioInstituicoes($personId, $instituicoes, $tipoUsuarioId);
    }

    /**
     * Reaproveita idpes de tentativa anterior que criou pessoa sem fisica/funcionario (falha de FK).
     *
     * @param array{email?: string} $u
     */
    private function resolverIdpesOrfaoPessoa(array $u): ?int
    {
        $email = trim((string) ($u['email'] ?? ''));
        if ($email === '') {
            return null;
        }

        $idpes = DB::table('cadastro.pessoa as p')
            ->where('p.email', $email)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('cadastro.fisica as f')
                    ->whereColumn('f.idpes', 'p.idpes');
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('portal.funcionario as fn')
                    ->whereColumn('fn.ref_cod_pessoa_fj', 'p.idpes');
            })
            ->value('p.idpes');

        return $idpes !== null ? (int) $idpes : null;
    }

    /**
     * @param array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   celular?: string
     * } $u
     */
    private function garantirFisica(int $personId, array $u, int $cpfInt): void
    {
        LegacyIndividual::query()->updateOrCreate(
            ['idpes' => $personId],
            array_filter([
                'idpes' => $personId,
                'data_nasc' => $this->parseDate($u['nascimento']),
                'sexo' => strtoupper(substr(trim($u['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                'cpf' => $cpfInt,
                'nome_mae' => $u['mae'] ?? null,
                'nome_pai' => $u['pai'] ?? null,
                'ideciv' => $this->resolveEstadoCivilId($u['estado_civil'] ?? null),
                'idmun_nascimento' => $this->resolveNaturalidadeIdmun($u['naturalidade'] ?? null),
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
    }

    /**
     * @param list<int> $instituicoes
     */
    private function vincularUsuarioInstituicoes(int $personId, array $instituicoes, int $tipoUsuarioId): void
    {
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
            'VIÚV' => '%VIU%',
            'VIUV' => '%VIU%',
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
        if ($naturalidade === '' || in_array(mb_strtoupper($naturalidade), ['BRASILEIRO', 'BRASILEIRA'], true)) {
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
