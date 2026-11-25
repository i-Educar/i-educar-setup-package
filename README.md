# buriti/i-educar-setup-package

Pacote Laravel para o [i-Educar](https://github.com/portabilis/i-educar) que disponibiliza:

- **`php artisan ieducar:setup`** — configuração por **perfil municipal** (slug `cidade-uf`), executando o seed nacional (`SeederMaster` do projeto) e, opcionalmente, seeders específicos do município.
- **`php artisan ieducar:matriculas`** — geração de **matrículas de teste** (com notas e faltas) para laboratório e relatórios.

O setup municipal **não cria turmas** de Educação Infantil nem de outros cursos — apenas **AEE** (via `AeeSeeder` do app). A infantil configura séries, sequência e vínculos escola/série/disciplina.

Compatível com i-Educar **2.10**, **2.11** e **2.12** (PHP **8.3+**, Laravel **11/12/13**).

Desde a **v1.7**, o `ieducar:setup` executa por padrão **auditoria de cursos** (com correção) e define **`tipo_boletim`** nas turmas ao final. Para um perfil genérico sem cidades reais, use o pacote [`buriti/i-educar-setup-municipio-base-package`](../i-educar-setup-municipio-base-package).

Com `APP_MULTI_TENANT=true`, `ieducar:setup` e `ieducar:acessos` só seguem se o slug for o da conexão atual. Detalhe em [`docs/COMANDOS-ARTISAN.md`](docs/COMANDOS-ARTISAN.md).

## Compatibilidade

| Produto | Versão |
| --- | --- |
| **i-Educar** | **2.12.x** (min. 2.12.0) |
| **i-Diário** | Portabilis i-Diário (espelho Laguna) via API/SSO do core |
| Pacote | `1.8.0` |

Declarado em `composer.json` → `extra.ieducar` e `extra.idiario`.

## Licença

Este pacote é distribuído sob os termos da **GNU General Public License v2.0 ou posterior**. Veja o arquivo [`LICENSE`](LICENSE).

## Instalação

Instruções detalhadas em **[`INSTALL.md`](INSTALL.md)**.

Resumo com Composer (repositório VCS):

```json
"repositories": [
    {
        "type": "vcs",
        "url": "https://github.com/JaderGabriel/i-educar-setup-package.git"
    }
],
"require": {
    "buriti/i-educar-setup-package": "^1.0"
}
```

Desenvolvimento local (path):

```json
"repositories": [
    { "type": "path", "url": "packages/buriti/i-educar-setup-package" }
],
"require": {
    "buriti/i-educar-setup-package": "@dev"
}
```

Após `composer update`, execute `php artisan package:discover` (geralmente automático). O provider `BuritiSetupServiceProvider` registra os comandos no console.

## Uso rápido

```bash
# Padrão nacional (sem seed municipal extra)
php artisan ieducar:setup

# Perfil municipal (exemplo)
php artisan ieducar:setup itaparica-ba

# Matrículas de teste (por turma, anos em aberto sem matrícula)
php artisan ieducar:matriculas --por-turma=10
```

## O que o `ieducar:setup` garante (além do `SeederMaster`)

- **Sequência de enturmação (infantil/fundamental)**: após o seed base do app e no pipeline municipal após o AEE (quando aplicável), o pacote garante a sequência de anos/séries em `pmieducar.sequencia_serie` para cursos de **Educação Infantil** e **Ensino Fundamental** disponíveis no ano vigente, usando como referência os cursos presentes nas turmas do ano anterior.

## Educação Infantil (`--infantil`)

Nos perfis municipais com pipeline padrão, o setup reconfigura a infantil após o `ConfiguracaoEscolarSeeder`:

```bash
# Padrão (6 etapas: Berçário + G 1–G 5)
php artisan ieducar:setup saubara-ba

# Arranjo BNCC anterior (4 etapas)
php artisan ieducar:setup saubara-ba --infantil=bncc-4-etapas
```

Slugs: `bercario-g1-g5` (padrão) | `bncc-4-etapas`. Alias legado: `grupos-5-creche-pre`. Variável `.env`: `IEDUCAR_SETUP_INFANTIL_PADRAO`.

Para **trocar o padrão** e **migrar turmas do ano vigente** em ambiente já em uso:

```bash
php artisan ieducar:infantil-padrao --infantil=bercario-g1-g5 --ano=2026
php artisan ieducar:infantil-padrao --dry-run   # simular
```

## Compatibilidade legada (`Portabilis_Model_Report_TipoBoletim`)

O cadastro de turma (`educar_turma_cad.php`) e a API de turmas usam o enum `Portabilis_Model_Report_TipoBoletim` (tipos de boletim). No i-Educar 2.11+ essa classe fica em `src/Legacy/Portabilis/Model/Report/TipoBoletim.php` (classmap do Composer da aplicação). Se o deploy não tiver esse ficheiro ou não rodou `composer dump-autoload` após atualizar o core, ocorre *Class not found*.

O pacote registra um **shim** em `src/Legacy/compat/` (carregado pelo `BuritiSetupServiceProvider` e pelo autoload `files` do pacote). Ele só define a classe se o core ainda não a tiver carregado. Após atualizar o pacote para **1.1.6+**, execute na raiz do i-Educar:

```bash
composer update buriti/i-educar-setup-package
composer dump-autoload -o
php artisan optimize:clear
```

## Documentação

| Documento | Conteúdo |
|-----------|----------|
| [`INSTALL.md`](INSTALL.md) | Requisitos, instalação e verificação |
| [`docs/COMANDOS-ARTISAN.md`](docs/COMANDOS-ARTISAN.md) | Referência completa dos comandos Artisan (slugs, opções, fluxos) |
| [`docs/COMANDOS.md`](docs/COMANDOS.md) | Resumo dos comandos |
| [`docs/PERFIS-MUNICIPAIS.md`](docs/PERFIS-MUNICIPAIS.md) | Slugs, seeders e novos perfis |
| [`docs/INTEGRACAO.md`](docs/INTEGRACAO.md) | Dependências do app e extensão do pacote |

## Requisitos do projeto hospedeiro

- Aplicação i-Educar com migrations aplicadas e seed base quando necessário.
- O comando `ieducar:setup` invoca `Database\Seeders\SeederMaster` do **próprio projeto**; alguns perfis municipais também utilizam `Database\Seeders\PerfisUsuariosMunicipioSeeder` e modelos `App\Models\*`.

## Autores

Buriti — ver [`composer.json`](composer.json).
