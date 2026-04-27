# Integração com o i-Educar

## Visão geral

Este pacote é uma **biblioteca Laravel** carregada pelo aplicativo i-Educar. Ele **não** substitui:

- migrations oficiais;
- `SeederMaster` e demais seeders nacionais no diretório `database/seeders` do projeto;
- modelos Eloquent em `App\Models` nem regras de negócio do legado (`pmieducar`, `cadastro`, etc.).

## Provider

`iEducar\Packages\BuritiSetup\Providers\BuritiSetupServiceProvider`:

- Registra no console os comandos `IeducarSetup` e `IeducarMatriculas`.
- Não publica rotas HTTP nem views.

## Fluxo `ieducar:setup`

```text
BuritiSetupServiceProvider
    → ieducar:setup
        → db:seed SeederMaster (classe do APP)
        → db:seed GerarSequenciaEnturmacaoCursosSeeder (classe do PACOTE)
        → db:seed <cada seeder municipal> (classes do PACOTE)
```

O **primeiro** seed sempre é o `Database\Seeders\SeederMaster` definido no repositório do i-Educar. Alterações nesse seeder são responsabilidade do projeto principal.

## Fluxo `ieducar:matriculas`

O comando resolve `MatriculasTestDataService` do pacote, que opera sobre:

- `LegacySchoolAcademicYear`, `LegacySchool`, `LegacySchoolClass`;
- matrículas, enturmações, notas e faltas nos modelos legados.

Requer dados estruturais (turmas, regras de avaliação, componentes) já existentes.

## Perfis de usuário e menus

Alguns seeders municipais chamam `Database\Seeders\PerfisUsuariosMunicipioSeeder`. Esse seeder deve existir no **app**; não é empacotado aqui para evitar divergência com a política de permissões de cada instalação.

## Versionamento

- Tags Git (`v1.0.0`, …) alinham-se ao campo `version` do `composer.json` quando publicado.
- Campo `extra.ieducar.compatible` indica linhas do i-Educar testadas; revise ao atualizar o core.

## Fork e contribuição

Mudanças em perfis municipais ou novos municípios podem ser propostas via pull request no repositório do pacote, mantendo a licença **GPL-2.0-or-later** e compatibilidade com o modelo de dados oficial do i-Educar.
