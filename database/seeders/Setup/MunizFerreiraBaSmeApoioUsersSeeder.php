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
 * Garante usuários do tipo "SME — Apoio (operacional)" para Muniz Ferreira/BA.
 *
 * Execução: `php artisan ieducar:acessos muniz-ferreira-ba` ou incluído no fim do
 * {@see MunizFerreiraBaSetupSeeder} (login/senha iniciais = CPF, troca obrigatória).
 *
 * @see ItaparicaBaSmeApoioUsersSeeder (mesma lógica de upsert)
 */
final class MunizFerreiraBaSmeApoioUsersSeeder extends Seeder
{
    private const PERFIL_NOME = 'SME — Apoio (operacional)';

    private const USUARIO_CAD = 1;

    public function run(): void
    {
        $tipoUsuarioId = $this->resolveTipoSmeApoioId();
        if ($tipoUsuarioId === null) {
            $this->command?->error('[MunizFerreiraBaSmeApoioUsersSeeder] Perfil SME — Apoio (operacional) não encontrado.');

            return;
        }

        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '') ?
            collect([(int) $envId]) :
            LegacyInstitution::query()->pluck('cod_instituicao');

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('[MunizFerreiraBaSmeApoioUsersSeeder] Nenhuma instituição encontrada. Cadastre a instituição antes.');

            return;
        }

        $usuarios = [
            [
                'nome' => 'Aline Nery dos Santos',
                'nascimento' => '15/07/1979',
                'sexo' => 'F',
                'cpf' => '99802392553',
                'mae' => 'Antonia Nery dos Santos',
                'pai' => 'Hermínio Ferreira dos Santos',
                'estado_civil' => 'Solteira',
                'naturalidade' => 'Santo Antônio de Jesus-BA',
                'email' => 'linestar02@gmail.com',
            ],
            [
                'nome' => 'Ana Cléia Brito Santo',
                'nascimento' => '28/10/1970',
                'sexo' => 'F',
                'cpf' => '59697032572',
                'mae' => 'Lindaura Souza de Brito',
                'pai' => 'José Pereira de Brito',
                'estado_civil' => 'Casada',
                'naturalidade' => 'Nazaré-BA',
                'email' => 'anne.hair@hotmail.com',
            ],
            [
                'nome' => 'Valdesília Lima Almeida',
                'nascimento' => '05/01/1967',
                'sexo' => 'F',
                'cpf' => '48163341572',
                'mae' => 'Basília Alves dos Santos Lima',
                'pai' => 'Valfrito José Ramos Lima',
                'estado_civil' => 'Casada',
                'naturalidade' => 'Muniz Ferreira-BA',
                'email' => 'valvava2010@hotmail.com',
            ],
            [
                'nome' => 'Aliane Souza Santos de Araujo',
                'nascimento' => '08/11/1981',
                'sexo' => 'F',
                'cpf' => '82902348568',
                'mae' => 'Lindaura Ramos de Souza',
                'pai' => 'Adamy dos Santos',
                'estado_civil' => 'Viúva',
                'naturalidade' => 'Nazaré-BA',
                'email' => 'lioaliane@gmail.com',
            ],
            [
                'nome' => 'Anaildes da Silva Oliveira',
                'nascimento' => '18/05/1976',
                'sexo' => 'F',
                'cpf' => '82945934515',
                'mae' => 'Margarida Nunes da Silva',
                'pai' => 'Antonio Ribeiro de Oliveira',
                'estado_civil' => 'Solteira',
                'naturalidade' => 'Santo Antônio de Jesus-BA',
                'email' => 'anaildes.oliveira@educacao.saj.ba.gov.br',
            ],
        ];

        DB::transaction(function () use ($usuarios, $instituicoes, $tipoUsuarioId): void {
            foreach ($usuarios as $u) {
                $this->upsertSmeApoioUser($u, $instituicoes->map(fn ($v) => (int) $v)->all(), $tipoUsuarioId);
            }
        });

        $this->command?->info('[MunizFerreiraBaSmeApoioUsersSeeder] Usuários SME-Apoio de Muniz Ferreira/BA garantidos (login/senha=CPF, troca obrigatória).');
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
