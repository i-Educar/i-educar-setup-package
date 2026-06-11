<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MilagresBa;

/**
 * Equipe SME — Apoio (operacional) — Milagres/BA.
 *
 * Login/senha iniciais: CPF (somente dígitos). Usuário já existente: só completa cadastro e vínculos.
 */
final class MilagresBaSmeApoioUsersData
{
    public const PERFIL_NOME = 'SME — Apoio (operacional)';

    /**
     * @var list<array{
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
     * }>
     */
    public const USUARIOS = [
        [
            'nome' => 'Deniêze Santos de Brito Alves',
            'nascimento' => '19/12/1971',
            'sexo' => 'F',
            'cpf' => '71748709534',
            'mae' => 'Jovita Santos de Brito',
            'pai' => 'Cloves Gomes do Brito',
            'estado_civil' => 'Casada',
            'naturalidade' => 'Milagres-BA',
            'email' => 'denieze.ce2025@gmail.com',
            'celular' => '75 983169042',
        ],
        [
            'nome' => 'Aline Freitas Gonçalves',
            'nascimento' => '20/04/1994',
            'sexo' => 'F',
            'cpf' => '06260472501',
            'mae' => 'Rosivalda Freitas Gonçalves',
            'pai' => 'Aristides Jesus Gonçalves',
            'estado_civil' => 'Casada',
            'naturalidade' => 'Milagres-BA',
            'email' => 'buscaativaescolar@gmail.com',
            'celular' => '75 981134575',
        ],
        [
            'nome' => 'Jaikilane Fernandes de Jesus',
            'nascimento' => '05/06/1985',
            'sexo' => 'F',
            'cpf' => '02184065501',
            'mae' => 'Floraci Fernandes de Jesus',
            'pai' => 'Joselito Santos de Jesus',
            'estado_civil' => 'Divorciada',
            'naturalidade' => 'Nova Itarana-BA',
            'email' => 'jaikfernandes@hotmail.com',
            'celular' => '75 982203752',
        ],
    ];
}
